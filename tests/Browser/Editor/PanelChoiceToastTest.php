<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Teme\Contracts\Admin\FieldChoice;
use Teme\Contracts\Editor\PanelView;
use Tests\Fixtures\Plugins\Linkfinder\Linkfinder;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/../../Feature/Plugins/Editor/Linkfinder.php';

uses(RefreshDatabase::class);

// A choice list that can't be reached says so and is listed again on Try again, naming the plugin when it comes back.

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    Queue::fake();
    linkfinderEnabled();

    $this->editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    $this->post = docSave(lifecycleDraft($this->editor, 'Pruning roses'), $this->editor, docWith(docText('Prune in winter, then think about feeding.')));
    $this->edit = "/admin/content/{$this->post->id}/edit";

    Linkfinder::$view = fn (): PanelView => new PanelView(status: '2 links found', tone: 'ok');

    $this->panel = '[data-test="plugin-panel"]';

    // Warm the screen before the browser's first visit (issue 638).
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

afterEach(function (): void {
    Linkfinder::reset();
    PluginFixtures::forget();
});

it('says the choices couldn’t be listed, and names the field and the plugin once they are listed on Try again', function (): void {
    $broken = true;
    Linkfinder::$choices = function () use (&$broken): array {
        if ($broken) {
            throw new RuntimeException('The list is down.');
        }

        return [new FieldChoice('a', 'Alpha'), new FieldChoice('b', 'Beta')];
    };

    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-panel\"]')?.innerText.includes('2 links found') === true");

    $page->assertSeeIn('[data-test="panel-action-pick"]', 'The choices couldn’t be listed this time.');

    $broken = false;
    $page->click('[data-test="panel-action-pick"] button:text-is("Try again")');
    cmWaitUntil($page, "document.body.innerText.includes('Which link listed by Link Finder.') === true");

    cmNoJavaScriptErrors($page);
});
