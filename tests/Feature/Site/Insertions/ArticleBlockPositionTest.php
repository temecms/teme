<?php

declare(strict_types=1);

use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Insertions\Insertion;
use Teme\Contracts\Insertions\Position;
use Tests\Fixtures\Plugins\Inserts\Inserts;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    PluginFixtures::use('inserts');
    app()->instance(Elevation::class, new OperatorElevation);

    $manifest = app(PluginRegistry::class)->all()['tests/inserts']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput(
        'tests/inserts',
        $manifest->version(),
        $manifest->capabilities(),
        $manifest->hosts(),
        $manifest->hooks(),
        null,
    ));
    app(PluginLoader::class)->load();

    $this->author = User::factory()->create()->assignRole('author');
    $this->folder = cacheOn();
});

afterEach(function (): void {
    Inserts::$gives = null;
    PluginFixtures::forget();
    if (isset($this->folder)) {
        cacheOff($this->folder);
    }
});

it('draws a block position on a published article with the markup cleaned by the page', function (): void {
    pageArticleFromDocument($this->author, 'Block story', [
        docText('Paragraph one.'),
        ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [docText('Item')]]]],
        docText('Paragraph three.'),
    ]);
    Inserts::$gives = [
        new Insertion('inserts.after-list', Position::afterBlock('list'), '<div data-test="after-list" onclick="alert(1)">After the list</div>'),
    ];

    $html = (string) addrGet('/block-story/')->assertOk()->getContent();
    $start = strpos($html, 'data-test="after-list"');

    expect($start)->not->toBeFalse()
        ->and($html)->not->toContain('onclick')
        ->and(strpos($html, 'Item'))->toBeLessThan($start)
        ->and($start)->toBeLessThan(strpos($html, 'Paragraph three.'));
});
