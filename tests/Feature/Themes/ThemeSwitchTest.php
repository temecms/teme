<?php

/**
 * What a switch to another theme brings along, and the question that says so
 * before it (issues 1750 and 1757).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Design\Operations\Input\SaveDesignDraftInput;
use App\Domain\Design\Operations\SaveDesignDraft;
use App\Domain\Fields\BuiltInFields;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good'), base_path('tests/Fixtures/themes/quiet')]]);
    themeActivate('good');
    // As on a site that chose its theme on the screen, not themeActivate()'s 0, which a cleared draft deletes.
    DB::table('settings')->where('group_key', 'design')->update(['version' => 1]);
    $this->admin = User::factory()->create()->assignRole('administrator');

    /** Fills a region of a theme and publishes it. */
    $this->place = function (array $nodes, string $theme = 'good', string $region = 'after-content'): Content {
        $content = regionCreate($this->admin, $theme, $region);
        regionSave($content, $this->admin, $nodes);
        $content->refresh();
        app(PublishRevision::class)->execute(new PublishRevisionInput((string) $content->id, (string) $content->working_revision_id, (string) $this->admin->id));

        return $content->refresh();
    };
    $this->activate = fn (string $code, array $sent = []) => $this->actingAs($this->admin)->post("/admin/themes/{$code}/activate", $sent);
    $this->live = fn (): ?string => json_decode((string) DB::table('settings')->where('group_key', 'design')->value('overrides'), true)['theme'] ?? 'default';
    $this->region = fn (string $slug): ?Content => Content::query()->where('type', 'region')->where('slug', $slug)->first();
});

it('says before a switch which menus each place will show, what can be copied and what waits', function (): void {
    ($this->place)([regionCardNode('callout')]);
    app(SaveDesignDraft::class)->execute(new SaveDesignDraftInput(['theme.good' => ['show_related' => false]], (string) $this->admin->id));

    $this->actingAs($this->admin)->get('/admin/themes')->assertInertia(fn (Assert $page) => $page
        ->where('switches.default.menus', [
            ['key' => 'nav_primary', 'label' => 'Header', 'menu' => null],
            ['key' => 'nav_footer', 'label' => 'Footer', 'menu' => null],
        ])
        ->where('switches.default.copy', [['key' => 'after-content', 'label' => 'After the article', 'whole' => true]])
        ->where('switches.default.kept', [])
        ->where('switches.default.waiting', 1)
        // A theme with no regions and no menu places keeps what is there for the old one.
        ->where('switches.quiet.menus', [])
        ->where('switches.quiet.copy', [])
        ->where('switches.quiet.kept', ['After the article'])
        ->missing('switches.good'));
});

it('copies what was placed, published, and leaves the old theme’s as it was', function (): void {
    $old = ($this->place)([regionCardNode('callout')]);

    ($this->activate)('default', ['regions' => ['after-content']])->assertRedirect('/admin/themes');

    $new = ($this->region)('default--after-content');

    expect(($this->live)())->toBe('default')
        ->and($new?->status)->toBe('published')
        ->and($new->publishedRevision->document['content'][0]['type'])->toBe('callout')
        ->and($old->refresh()->published_revision_id)->not->toBeNull();
});

it('keeps a hidden card hidden in the copy', function (): void {
    $callout = regionCardNode('callout');
    $content = regionCreate($this->admin, 'good', 'after-content');
    docSave($content, $this->admin, docWith($callout, docText('Shown')), [BuiltInFields::HIDDEN_CARDS => [$callout['attrs']['id']]]);
    listsPublish($content, $this->admin);

    ($this->activate)('default', ['regions' => ['after-content']])->assertRedirect('/admin/themes');

    $copy = ($this->region)('default--after-content')->publishedRevision;
    expect($copy->fields)->toBe([BuiltInFields::HIDDEN_CARDS => [$callout['attrs']['id']]])
        ->and($copy->document['content'][0]['attrs']['id'])->toBe($callout['attrs']['id']);
});

it('copies nothing that wasn’t asked for, nor into a region that ever held something', function (): void {
    ($this->place)([regionCardNode('callout')]);
    ($this->activate)('default')->assertRedirect('/admin/themes');
    expect(($this->region)('default--after-content'))->toBeNull();

    themeActivate('good');
    regionCreate($this->admin, 'default', 'after-content')->delete();
    ($this->activate)('default', ['regions' => ['after-content']]);
    expect(($this->region)('default--after-content'))->toBeNull();
});

it('leaves out the cards the new region doesn’t take, and says some can’t come along', function (): void {
    themeActivate('default');
    ($this->place)([regionCardNode('callout'), regionCardNode('image')], 'default');

    $this->actingAs($this->admin)->get('/admin/themes')->assertInertia(fn (Assert $page) => $page
        ->where('switches.good.copy.0.whole', false));

    ($this->activate)('good', ['regions' => ['after-content']]);

    expect(array_column(($this->region)('good--after-content')->publishedRevision->document['content'], 'type'))->toBe(['callout']);
});

it('puts the menus chosen in the question in their places, and leaves the others never chosen', function (): void {
    $menu = navCreate($this->admin);

    ($this->activate)('default', ['menus' => ['nav_primary' => $menu->id, 'nav_footer' => '']])->assertRedirect('/admin/themes');

    expect(json_decode((string) DB::table('settings')->where('group_key', 'theme.default')->value('overrides'), true))->toBe(['nav_primary' => $menu->id]);
});

it('takes only menu places in the question, and changes nothing when it refuses', function (): void {
    ($this->activate)('default', ['menus' => ['show_related' => '1']])->assertSessionHasErrors('theme');

    expect(($this->live)())->toBe('good');
});

it('opens a previewed theme’s own settings beside the site', function (): void {
    $this->actingAs($this->admin)->post('/admin/themes/default/preview')->assertRedirect('/admin/themes/default/settings');
    $this->actingAs($this->admin)->get('/admin/themes/default/settings')->assertInertia(fn (Assert $page) => $page
        ->where('preview.code', 'default')->has('switches.default')->has('previewPages', 3));
});
