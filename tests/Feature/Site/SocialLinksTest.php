<?php

declare(strict_types=1);

use App\Domain\Site\SocialLinks;
use App\Domain\Site\ViewModels\SocialLink;
use App\Domain\StructuredData\WhoPublishes;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;

uses(RefreshDatabase::class);

/*
 * The site's social links (issue 1345): typed once, for every theme and for
 * search engines.
 */
beforeEach(fn () => $this->seed(RoleSeeder::class));

it('gives a theme each link with its network’s name and icon, in order', function (): void {
    cmSettings(['social_links' => [
        ['url' => 'https://www.instagram.com/harbour', 'name' => ''],
        ['url' => 'https://harbour.example.org/news', 'name' => ''],
        ['url' => 'https://bsky.app/profile/harbour', 'name' => 'Our Bluesky'],
        ['url' => 'javascript:alert(1)', 'name' => 'Nope'],
    ]], SocialLinks::GROUP);
    $links = app(SocialLinks::class)->all();

    expect(array_map(fn (SocialLink $link): array => [$link->name, $link->network], $links))
        ->toBe([['Instagram', 'instagram'], ['harbour.example.org', null], ['Our Bluesky', 'bluesky']])
        ->and((string) $links[0]->icon())->toContain('aria-hidden="true"')->not->toBe((string) $links[1]->icon())
        ->and(Blade::render('{{ $link->icon() }}', ['link' => $links[0]]))->toStartWith('<svg');
});

it('knows an icon for every network a link can be', function (): void {
    $networks = json_decode((string) file_get_contents(resource_path('data/social-networks.json')), true);
    $kinds = ['mastodon', 'bluesky', 'x', 'facebook', 'instagram', 'linkedin', 'youtube', 'github', 'threads', 'tiktok', 'whatsapp', 'telegram', 'pinterest', 'rss', 'link'];

    expect(array_keys($networks))->toEqualCanonicalizing($kinds)
        ->and(array_filter($networks, fn (array $network): bool => $network['name'] === '' || $network['path'] === ''))->toBe([]);
});

it('tells search engines the links with the profile links, each address once', function (): void {
    cmSettings(['social_links' => [['url' => 'https://x.com/harbour', 'name' => '']]], SocialLinks::GROUP);
    cmSettings([WhoPublishes::KIND => 'NewsMediaOrganization', WhoPublishes::PROFILES => ['https://x.com/Harbour/', 'https://www.wikidata.org/wiki/Q1']], 'seo');

    expect(addrGet('/')->assertOk()->getContent())->toContain('"sameAs":["https://x.com/harbour","https://www.wikidata.org/wiki/Q1"]');
});

it('refuses an address that isn’t one, and more than the most', function (): void {
    $admin = User::factory()->create()->assignRole('administrator');
    $save = fn (array $links) => $this->actingAs($admin)->from('/admin/settings/general')->put(route('settings.update', 'general'), ['values' => ['site_title' => 'Harbour', 'tagline' => '', 'admin_email' => '', 'timezone' => 'UTC', 'language' => 'en-GB', 'social_links' => $links], 'expected_version' => 0]);

    $save([['url' => 'not an address', 'name' => '']])->assertSessionHasErrors('values.social_links.0.url');
    $save(array_fill(0, 21, ['url' => 'https://x.com/a', 'name' => '']))->assertSessionHasErrors('values.social_links');
    $save([['url' => 'https://x.com/a', 'name' => '']])->assertSessionHasNoErrors();
});
