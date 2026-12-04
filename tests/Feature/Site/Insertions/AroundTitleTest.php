<?php

declare(strict_types=1);

use App\Domain\Cache\PageTags;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Teme\Contracts\Insertions\PageInsertion;
use Teme\Contracts\Insertions\PagePosition;
use Tests\Fixtures\Plugins\Billboard\Billboard;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('billboard');
    // Core's theme draws the article title line, and accepts the fixtures' Teme version.
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    app()->instance(Elevation::class, new OperatorElevation);

    $manifest = app(PluginRegistry::class)->all()['tests/billboard']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/billboard', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    Billboard::reset();

    $this->author = User::factory()->create()->assignRole('author');
    $this->folder = cacheOn();
});

afterEach(function (): void {
    Billboard::reset();
    PluginFixtures::forget();
    if (isset($this->folder)) {
        cacheOff($this->folder);
    }
});

it('draws a plugin\'s markup before and after the article title, cleaned', function (): void {
    pageArticle($this->author, 'Title story');
    Billboard::$gives = [
        new PageInsertion('title.before', PagePosition::beforeTitle(), '<div data-test="title-before" onclick="alert(1)">Before</div>'),
        new PageInsertion('title.after', PagePosition::afterTitle(), '<div data-test="title-after">After</div>'),
    ];

    $html = (string) addrGet('/title-story/')->assertOk()->getContent();
    $heading = strpos($html, '<h1>Title story</h1>');

    expect($heading)->not->toBeFalse()
        ->and(strpos($html, 'data-test="title-before"'))->toBeLessThan($heading)
        ->and($heading)->toBeLessThan(strpos($html, 'data-test="title-after"'))
        ->and($html)->not->toContain('onclick');
});

it('records the page-insertions tag on an article that has a title insertion', function (): void {
    pageArticle($this->author, 'Title tag story');
    Billboard::$gives = [
        new PageInsertion('title.after', PagePosition::afterTitle(), '<div data-test="title-after">After</div>'),
    ];

    addrGet('/title-tag-story/')->assertOk();

    expect(cacheEntry('/title-tag-story/')?->tags)->toContain(PageTags::PAGE_INSERTIONS);
});

it('puts the title lines in the default theme\'s article and page templates', function (string $template): void {
    expect((string) file_get_contents(base_path("themes/default/views/templates/{$template}.blade.php")))
        ->toContain('<x-teme::around-title where="before" />')
        ->toContain('<x-teme::around-title where="after" />');
})->with(['single', 'single-page', 'single-page-full-width']);

it('draws no wrapper when nothing is placed around the title', function (): void {
    pageArticle($this->author, 'Quiet title story');

    expect((string) addrGet('/quiet-title-story/')->assertOk()->getContent())
        ->not->toContain('teme-around-title');
});

it('draws nothing around the title when the item has no inserted content', function (): void {
    $post = pageArticle($this->author, 'Off title story');
    Billboard::$gives = [
        new PageInsertion('title.after', PagePosition::afterTitle(), '<div data-test="title-after">After</div>'),
    ];

    app(SaveDraft::class)->execute(new SaveDraftInput(
        $post->id,
        'Off title story',
        ['type' => 'doc', 'content' => [docText('Word.')]],
        [BuiltInFields::INSERTIONS_OFF => true],
        $post->working_revision_id,
        (string) $this->author->id,
        [],
    ));
    listsPublish($post->refresh(), $this->author);

    expect((string) addrGet('/off-title-story/')->assertOk()->getContent())
        ->not->toContain('teme-around-title')
        ->not->toContain('data-test="title-after"');
});
