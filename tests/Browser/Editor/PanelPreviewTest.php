<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\PanelPreview;
use Teme\Contracts\Editor\PanelView;
use Tests\Fixtures\Plugins\Linkfinder\Linkfinder;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/../../Feature/Plugins/Editor/Linkfinder.php';

uses(RefreshDatabase::class);

// A panel's link-card preview: its heading, its figure's label, and its picture's own alt text.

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

    // With the queue faked no variants are made, so lkImage() writes the sizes the card needs.
    $picture = lkImage($this->editor, 'harbour.jpg');
    $picture->update(['alt' => 'A harbour at dusk']);

    // The browser's server answers on another host than APP_URL, where copies are not worked out: record the sizes.
    $sizes = [];

    foreach (['thumb' => 300, 'w640' => 640, 'w1280' => 1280] as $key => $width) {
        $sizes[$key] = ['path' => "{$picture->id}/v1/harbour-{$key}.webp", 'width' => $width, 'height' => intdiv($width * 5, 8), 'bytes' => 1000];
    }

    DB::table('media')->where('id', $picture->id)->update(['variants' => json_encode($sizes)]);

    Linkfinder::$view = fn (EditorPanelContext $context): PanelView => new PanelView(
        status: '2 links found',
        tone: 'ok',
        preview: new PanelPreview(title: 'Pruning roses in spring', mediaId: (string) $picture->id),
    );

    $this->panel = '[data-test="plugin-panel"]';

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->editor)->get($this->edit)->assertOk();
});

afterEach(function (): void {
    Linkfinder::reset();
    PluginFixtures::forget();
});

it('titles the preview “How the post will look”, labels its figure with the plugin’s name, and gives its picture its own alt text', function (): void {
    $this->actingAs($this->editor);
    lscrPrefer($this->editor, ['editor.pinned_tools' => ['assistant', 'share', 'plugin.linkfinder.links']]);

    $page = cmEditorSettled(cmNavigate(cmSignIn($this->editor), $this->edit));
    $page->click('header button[aria-label="Link suggestions"]');
    cmWaitUntil($page, "document.querySelector('[data-test=\"plugin-panel\"]')?.innerText.includes('2 links found') === true");

    $page->assertSeeIn($this->panel, 'How the post will look')
        ->assertScript('document.querySelector(\'[data-test="plugin-panel-preview"]\')?.getAttribute("aria-label") === "Preview of the post on Link Finder"', true)
        ->assertScript('document.querySelector(\'[data-test="plugin-panel-preview"] img\')?.getAttribute("alt") === "A harbour at dusk"', true);

    cmNoJavaScriptErrors($page);
});
