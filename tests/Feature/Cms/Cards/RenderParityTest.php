<?php

declare(strict_types=1);

use App\Domain\Cards\CardManifest;
use App\Domain\Cards\CardMedia;
use App\Domain\Cards\CardRegistry;
use App\Domain\Cards\DocumentRenderer;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

dataset('edFixtures', [
    'prose', 'callout', 'snippet', 'button', 'image', 'gallery', 'embed',
    'aligned', 'code-language', 'ordered-start', 'table-align', 'links',
    'outside-image', 'image-link', 'caption-links',
]);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');

    edFixtureMedia(User::factory()->create()->assignRole('author'));
});

/**
 * The same document, rendered by PHP for the site and by the browser for the
 * editor, must produce the same HTML. Without this the editor slowly starts
 * lying about what will be published.
 */
it('renders every fixture identically in both halves', function (string $name): void {
    [$php, $node] = edParity($name);

    expect($node->successful())->toBeTrue($node->errorOutput())
        ->and(edNormalise($node->output()))->toBe(edNormalise($php));
})->with('edFixtures');

/**
 * Renders a fixture document in PHP for the site and in the browser's code for
 * the editor, the browser getting exactly what the editor screen would send it.
 *
 * @return array{0: string, 1: ProcessResult}
 */
function edParity(string $name): array
{
    $document = json_decode(file_get_contents(base_path("tests/Fixtures/Documents/{$name}.json")), true);

    $php = app(DocumentRenderer::class)->html($document);

    $media = tempnam(sys_get_temp_dir(), 'teme-media');
    file_put_contents($media, json_encode((object) app(CardMedia::class)->forDocument($document)));
    $manifest = tempnam(sys_get_temp_dir(), 'teme-manifest');
    file_put_contents($manifest, json_encode(CardManifest::forBrowser(app(CardRegistry::class))));

    $node = Process::timeout(120)->run([
        'node', base_path('tests/Fixtures/render.mjs'), base_path("tests/Fixtures/Documents/{$name}.json"), $media, $manifest,
    ]);
    unlink($media);
    unlink($manifest);

    return [$php, $node];
}

it('writes a plugin’s card settings as data attributes in both halves, the same', function (): void {
    app()->instance(Elevation::class, new OperatorElevation);
    PluginFixtures::use('cardmarks');
    $manifest = app(PluginRegistry::class)->find('tests/cardmarks')->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/cardmarks', $manifest->version(), $manifest->capabilities(), [], [], null));

    [$php, $node] = edParity('card-attributes');

    expect($node->successful())->toBeTrue($node->errorOutput())
        ->and(edNormalise($node->output()))->toBe(edNormalise($php))
        // A boolean only when true, text and a choice as typed, escaped; a plugin that declares nothing here, an empty text and a false switch write nothing.
        ->and($php)->toContain('data-cardmarks-nopin="1"')
        ->and($php)->toContain('data-cardmarks-note="Say &quot;hello&quot; &amp; &lt;wave&gt;"')
        ->and($php)->toContain('data-cardmarks-ads="none"')
        ->and($php)->toContain('data-cardmarks-ads="auto"')
        ->and($php)->not->toContain('data-sharely')
        ->and(substr_count($php, 'data-cardmarks-nopin'))->toBe(1);

    PluginFixtures::forget();
});

it('accepts every fixture on the server, as the editor would write it', function (string $name): void {
    docValidate(json_decode(file_get_contents(base_path("tests/Fixtures/Documents/{$name}.json")), true));
})->with('edFixtures')->throwsNoExceptions();
