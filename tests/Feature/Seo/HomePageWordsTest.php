<?php

declare(strict_types=1);

use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Media\Queries\ShareImageUse;
use App\Domain\Seo\HomePageWords;
use App\Domain\Seo\SearchAndSocial;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Languages\LanguageSite;

uses(RefreshDatabase::class);

// What the home page says of itself while it shows the latest posts (issue 2014).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->version = fn (): int => (int) DB::table('settings')->where('group_key', SearchAndSocial::KEY)->value('version');
    $this->save = fn (array $values, array $words = []) => $this->actingAs($this->admin)->from('/admin/settings/seo')
        ->put(route('settings.seo.update'), ['values' => $values, 'words' => $words, 'expected_version' => ($this->version)()]);
    // What a page says of itself: to search engines, then on a shared link.
    $this->says = function (string $uri): array {
        $dom = headDom($uri);

        return [
            'title' => headValue($dom, '//title'),
            'description' => headValue($dom, '//head/meta[@name="description"]/@content'),
            'og:title' => headValue($dom, '//head/meta[@property="og:title"]/@content'),
            'og:description' => headValue($dom, '//head/meta[@property="og:description"]/@content'),
            'og:image' => headValue($dom, '//head/meta[@property="og:image"]/@content'),
        ];
    };
});

it('describes the home page in its own words, each falling back as its help says', function (): void {
    cmSettings(['site_title' => 'Harbour Weekly', 'tagline' => 'News from the quay'], 'general');

    expect(($this->says)('/'))->toBe(['title' => 'Harbour Weekly – News from the quay', 'description' => 'News from the quay', 'og:title' => 'Harbour Weekly – News from the quay', 'og:description' => 'News from the quay', 'og:image' => '']);

    ($this->save)([HomePageWords::DESCRIPTION => 'Fares, tides and the people who work on the water, every Friday.'])->assertSessionHasNoErrors();

    expect(($this->says)('/'))->toMatchArray(['description' => 'Fares, tides and the people who work on the water, every Friday.', 'og:description' => 'Fares, tides and the people who work on the water, every Friday.']);

    $picture = pageImage($this->admin, 1600, 900);
    ($this->save)(['title_home' => 'Harbour news', HomePageWords::SOCIAL_TITLE => 'Read the harbour paper', HomePageWords::SOCIAL_TEXT => 'Every Friday.', HomePageWords::IMAGE => $picture->id])->assertSessionHasNoErrors();
    $says = ($this->says)('/');

    expect($says)->toMatchArray(['title' => 'Harbour news', 'description' => 'Fares, tides and the people who work on the water, every Friday.', 'og:title' => 'Read the harbour paper', 'og:description' => 'Every Friday.'])
        ->and($says['og:image'])->toContain($picture->id);
});

it('leaves all of it to a page chosen as the home page, and leads there', function (): void {
    ($this->save)([HomePageWords::DESCRIPTION => 'What the latest posts say.', HomePageWords::SOCIAL_TITLE => 'Shared posts'])->assertSessionHasNoErrors();
    $home = addrPublished($this->admin, 'Welcome', 'page');
    $news = addrPublished($this->admin, 'News', 'page');
    addrChange($this->admin, ['frontShows' => 'page', 'frontPageId' => $home->id, 'postsPageId' => $news->id]);

    expect(json_encode(($this->says)('/')))->not->toContain('What the latest posts say.')->not->toContain('Shared posts')
        ->and(json_encode(($this->says)('/news/')))->not->toContain('What the latest posts say.');

    $this->actingAs($this->admin)->get('/admin/settings/seo')->assertInertia(fn (Assert $page) => $page
        ->where('home.front', ['title' => 'Welcome', 'edit' => route('content.edit', $home->id)])
        ->where('home.languages', [])
        ->where('values.home_description', 'What the latest posts say.'));
});

it('has words of its own in each language, and never shows another language’s sentence', function (): void {
    $site = LanguageSite::build();
    ($this->save)([HomePageWords::DESCRIPTION => 'All about the harbour.', HomePageWords::SOCIAL_TITLE => 'The harbour'], ['fr' => ['title_home' => '', HomePageWords::DESCRIPTION => '']])->assertSessionHasNoErrors();
    $tagline = ($this->says)('/fr/')['description'];

    expect(($this->says)('/')['description'])->toBe('All about the harbour.')
        ->and($tagline)->not->toBe('All about the harbour.')
        ->and(($this->says)('/fr/')['og:title'])->not->toBe('The harbour');

    $picture = pageImage($this->admin, 1600, 900);
    ($this->save)([HomePageWords::IMAGE => $picture->id], ['fr' => [HomePageWords::DESCRIPTION => 'Tout sur le port.', HomePageWords::SOCIAL_TEXT => 'Chaque vendredi.']])->assertSessionHasNoErrors();

    // A picture reads the same in both, so French shows the one chosen for English.
    expect(($this->says)('/fr/'))->toMatchArray(['description' => 'Tout sur le port.', 'og:description' => 'Chaque vendredi.'])
        ->and(($this->says)('/fr/')['og:image'])->toContain($picture->id)
        ->and(($this->says)('/')['description'])->toBe('All about the harbour.');

    $this->actingAs($site->admin)->get('/admin/settings/seo')->assertInertia(fn (Assert $page) => $page
        ->where('home.front', null)
        ->where('home.languages', fn ($languages): bool => collect($languages)->map(fn ($one): array => [$one['tag'], $one['isDefault'], $one['address'], $one['words'][HomePageWords::DESCRIPTION]])->all() === [
            ['en-GB', true, 'http://localhost', 'All about the harbour.'],
            ['fr', false, 'http://localhost/fr', 'Tout sur le port.'],
            ['es', false, 'http://localhost/es', ''],
        ]));
});

it('saves every language or none, naming the language of what it refuses', function (array $french, string $key): void {
    LanguageSite::build();
    $before = DB::table('settings')->where('group_key', SearchAndSocial::KEY)->first();

    ($this->save)([HomePageWords::DESCRIPTION => 'All about the harbour.'], ['fr' => $french])->assertSessionHasErrors($key);

    expect(DB::table('settings')->where('group_key', SearchAndSocial::KEY)->first())->toEqual($before);
})->with([
    'a token Teme hasn’t got' => [['title_home' => '{nom}'], 'words.fr.title_home'],
    'a description too long' => [[HomePageWords::DESCRIPTION => str_repeat('a', 501)], 'words.fr.home_description'],
    'a setting with no words per language' => [['robots_extra_rules' => 'Disallow: /'], 'words.fr.robots_extra_rules'],
]);

it('refuses someone who may not manage Search and social, and writes nothing', function (): void {
    $this->actingAs(User::factory()->create()->assignRole('editor'))
        ->put(route('settings.seo.update'), ['values' => [HomePageWords::DESCRIPTION => 'Mine now.'], 'expected_version' => ($this->version)()])
        ->assertForbidden();

    expect(HomePageWords::words(HomePageWords::DESCRIPTION))->toBeNull();
});

it('makes the share image of the home page’s picture as it is chosen, in any language', function (): void {
    LanguageSite::build();
    [$english, $french] = [pageImage($this->admin, 1600, 900), pageImage($this->admin, 1500, 900)];
    DB::table('media')->update(['variants' => DB::raw("variants - 'social'")]);
    Queue::fake();

    ($this->save)([HomePageWords::IMAGE => $english->id], ['fr' => [HomePageWords::IMAGE => $french->id]])->assertSessionHasNoErrors();

    Queue::assertPushed(GenerateMediaVariants::class, fn (GenerateMediaVariants $job): bool => str_contains(serialize($job), $english->id));
    Queue::assertPushed(GenerateMediaVariants::class, fn (GenerateMediaVariants $job): bool => str_contains(serialize($job), $french->id));
    expect(ShareImageUse::wanted($english->id))->toBeTrue()
        ->and(ShareImageUse::wanted($french->id))->toBeTrue()
        ->and(ShareImageUse::lacking(null, 10))->toContain($english->id, $french->id);
});
