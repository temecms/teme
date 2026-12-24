<?php

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaPlugin;
use App\Domain\Plugins\Area\DeclaredArea;
use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\PluginRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

afterEach(fn () => PluginFixtures::forget());

it('asks a plugin for its area only when something reads it, and once (issue 427)', function (): void {
    $asked = 0;
    $area = PluginFixtures::manifest('placard')['contributes']['area'];
    $plugin = new AreaPlugin('tests/placard', 'placard', 'Placard', DeclaredArea::from($area), function () use (&$asked): null {
        $asked++;

        return null;
    });

    // What the menu reads.
    expect([$plugin->label, $plugin->ability(), $plugin->area->icon])->toHaveCount(3)
        ->and($asked)->toBe(0)
        ->and([$plugin->data, $plugin->data])->toBe([null, null])
        ->and($asked)->toBe(1);
});

it('reads a plugin\'s language file once a request (issue 421)', function (): void {
    $folder = PluginFixtures::copy('placard');
    PluginFixtures::use($folder);
    @mkdir($folder.'/lang');
    file_put_contents($folder.'/lang/es.json', json_encode(['Ads' => 'Anuncios']));
    $code = collect(app(PluginRegistry::class)->all())->firstOrFail(fn (object $plugin): bool => $plugin->path === $folder || realpath($plugin->path) === realpath($folder))->code;

    expect(ManifestText::for($code)->text('Ads', 'es'))->toBe('Anuncios');
    file_put_contents($folder.'/lang/es.json', json_encode(['Ads' => 'Publicidad']));
    expect(ManifestText::for($code)->text('Ads', 'es'))->toBe('Anuncios');

    // The next request, or a worker's next job, reads it again.
    app()->forgetScopedInstances();
    expect(ManifestText::for($code)->text('Ads', 'es'))->toBe('Publicidad');
});
