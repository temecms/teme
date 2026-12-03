<?php

declare(strict_types=1);

use App\Domain\Plugins\Editor\EditorPanels;
use App\Domain\Plugins\Editor\PanelReads;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\PanelPreview;
use Teme\Contracts\Editor\PanelView;
use Tests\Fixtures\Plugins\Linkfinder\Linkfinder;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/Linkfinder.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    linkfinderEnabled();
    Queue::fake();
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->post = lifecycleDraft($this->editor, 'Pruning roses');
});

afterEach(function (): void {
    Linkfinder::reset();
    PluginFixtures::forget();
});

it('gives the preview an empty alt text when the picture has none, since the title is already shown', function (): void {
    Linkfinder::$view = fn (EditorPanelContext $context): PanelView => new PanelView(
        preview: new PanelPreview(title: 'Pruning roses in spring'),
    );

    $read = app(PanelReads::class)->read(
        app(EditorPanels::class)->find($this->post, (string) $this->editor->id, 'linkfinder', 'links'),
        $this->post,
        (string) $this->editor->id,
    );

    expect($read['preview']['title'])->toBe('Pruning roses in spring')
        ->and($read['preview']['alt'])->toBe('');
});

it('gives the preview the picture’s own alt text when the library has one', function (): void {
    $picture = mediaUpload($this->editor, mediaJpeg(1200, 800), 'harbour.jpg');
    $picture->update(['alt' => 'A harbour at dusk']);

    Linkfinder::$view = fn (EditorPanelContext $context): PanelView => new PanelView(
        preview: new PanelPreview(title: 'Pruning roses in spring', mediaId: (string) $picture->id),
    );

    $read = app(PanelReads::class)->read(
        app(EditorPanels::class)->find($this->post, (string) $this->editor->id, 'linkfinder', 'links'),
        $this->post,
        (string) $this->editor->id,
    );

    expect($read['preview']['alt'])->toBe('A harbour at dusk')
        ->and($read['preview']['title'])->toBe('Pruning roses in spring');
});
