<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Fields\Field;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Fields\Types\NumberField;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (TwoEditorsTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');

    // Written before the plugin listens, so it has no rating.
    $this->draft = lifecycleDraft($this->editor, 'Harbour walk');

    PluginFixtures::use(PluginFixtures::copy('reviews'));
    $manifest = PluginFixtures::manifest('reviews');
    app(FieldRegistry::class)->register(new Field('01K6A0P1CE000000000000BC03', 'rating', 'Rating', 'Out of five.', new NumberField, ['post'], '0.2.0'));
    app()->instance(Elevation::class, new OperatorElevation);
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/reviews', $manifest['version'], $manifest['capabilities'], [], $manifest['hooks'], null));
    app()->forgetInstance(Elevation::class);
    app(PluginLoader::class)->load();

    // Warm the list before the browser's first visit (I-638).
    $this->actingAs($this->editor)->get('/admin/posts')->assertOk();

    $this->textShown = fn (mixed $page, string $text, string $within = 'body'): mixed => cmWaitUntil($page, '(document.querySelector('.json_encode($within, JSON_THROW_ON_ERROR).")?.innerText ?? '').includes(".json_encode($text, JSON_THROW_ON_ERROR).')');

    // Waits until a dialog is open and its animations are over, then until it is gone.
    $this->arrived = "(() => { const parts = [...document.querySelectorAll('[data-slot=\"dialog-content\"], [data-slot=\"dialog-overlay\"]')]; return parts.length === 0 ? -1 : parts.flatMap((element) => element.getAnimations()).filter((animation) => animation.playState === 'running').length; })()";
});

afterEach(fn () => PluginFixtures::forget());

it('shows a plugin’s refusal beside its own field, and says what a plugin changed after a save', function (): void {
    // A refusal aimed at Rating is shown beside Rating, not under Title.
    $page = cmEditorSettled(cmSignIn($this->editor)->navigate("/admin/content/{$this->draft->id}/edit"))
        ->click('[aria-label="Post settings"] button:text-is("Publish")');

    ($this->textShown)($page, 'Publish this post?');
    cmWaitUntil($page, "{$this->arrived} === 0");
    $page->click('[role="dialog"] button:text-is("Publish")');

    cmWaitUntil($page, "document.querySelector('[role=\"dialog\"]') === null");
    cmWaitUntil($page, "(document.getElementById('editor-field-rating-error')?.innerText ?? '').includes('Give the review a rating.')");

    expect(Content::query()->findOrFail($this->draft->id)->status)->toBe('draft');

    // A new post is given its rating before the save, and the toast says so.
    $page->navigate('/admin/posts');
    cmWaitUntil($page, "document.querySelector('[data-test=\"add-new\"]')?.tagName === 'BUTTON'");
    $page->click('[data-test="add-new"]');
    cmWaitUntil($page, "location.pathname.endsWith('/edit') && !location.pathname.includes('{$this->draft->id}')");
    ($this->textShown)($page, 'Acme Reviews changed: Rating.');

    $created = Content::query()->whereKeyNot($this->draft->id)->sole();

    expect((array) ContentRevision::query()->whereKey($created->working_revision_id)->value('fields'))->toHaveKey('01K6A0P1CE000000000000BC03', 3);
});
