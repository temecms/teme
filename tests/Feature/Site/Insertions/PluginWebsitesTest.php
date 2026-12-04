<?php

declare(strict_types=1);

use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Site\Insertions\Operations\AllowPluginWebsite;
use App\Domain\Site\Insertions\Operations\Input\AllowPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\RefusePluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\RemovePluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\Input\SuggestPluginWebsiteInput;
use App\Domain\Site\Insertions\Operations\RefusePluginWebsite;
use App\Domain\Site\Insertions\Operations\RemovePluginWebsite;
use App\Domain\Site\Insertions\Operations\SuggestPluginWebsite;
use App\Domain\Site\Insertions\Websites\MarkupWebsites;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use App\Domain\Site\Policy\PolicyMode;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\ElevationRequiredException;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Insertions\PageInsertion;
use Teme\Contracts\Insertions\PagePosition;
use Teme\Contracts\Insertions\WebsiteSuggestions;
use Tests\Fixtures\Plugins\Billboard\Billboard;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('billboard');
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    app()->instance(Elevation::class, new OperatorElevation);

    $manifest = app(PluginRegistry::class)->all()['tests/billboard']->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/billboard', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app(PluginLoader::class)->load();
    Billboard::reset();
    // An ad whose code loads a script and draws a frame and a picture from three websites.
    Billboard::$gives = [new PageInsertion('billboard.bottom', PagePosition::bodyEnd(), '<div data-test="ad"><script src="https://tag.adnet.example/t.js"></script><iframe src="https://show.adnet.example/f"></iframe><img src="https://pix.adnet.example/p.gif" alt=""></div>')];

    // Deciding asks for the password again; each test elevates where it means to.
    app()->forgetInstance(Elevation::class);

    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
});

afterEach(function (): void {
    Billboard::reset();
    PluginFixtures::forget();
});

/** The page's policy, as the home page sends it, its directives by name. */
function pwPolicy(): array
{
    $header = (string) addrGet('/')->assertOk()->headers->get((string) PolicyMode::current()->header());
    $directives = [];

    foreach (explode(';', $header) as $directive) {
        $parts = preg_split('/\s+/', trim($directive)) ?: [];
        $directives[(string) array_shift($parts)] = $parts;
    }

    return $directives;
}

/** Allows a website for the billboard as this person, with the password asked again. */
function pwAllow(User $person, string $kind, string $host): array
{
    return scElevated(fn (): array => app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput('billboard', $kind, $host, (string) $person->id, 'Ads: Code')));
}

/**
 * The security log's plugin website events, oldest first: each one's type and context.
 *
 * @return list<array{string, array<string, mixed>}>
 */
function pwLog(): array
{
    return DB::table('security_events')->where('type', 'like', 'plugin_website.%')->orderBy('id')->get()
        ->map(fn (object $row): array => [(string) $row->type, (array) json_decode((string) $row->context, true)])
        ->values()
        ->all();
}

it('lets an allowed website into only its own kind of the page\'s policy', function (): void {
    pwAllow($this->admin, 'frame', 'show.adnet.example');
    $policy = pwPolicy();

    expect($policy['frame-src'])->toContain('https://show.adnet.example')
        ->and($policy['script-src'])->not->toContain('https://show.adnet.example')
        ->and($policy['img-src'])->not->toContain('https://show.adnet.example')
        ->and($policy['connect-src'])->not->toContain('https://show.adnet.example');
});

it('lets in a website the ad loads at run time once it is allowed, though its markup never names it', function (): void {
    expect(pwPolicy()['connect-src'])->not->toContain('https://bid.adnet.example');

    pwAllow($this->admin, 'connect', 'bid.adnet.example');

    expect(pwPolicy()['connect-src'])->toContain('https://bid.adnet.example');
});

it('keeps a website the ad\'s markup names out of the policy until a person allows it, and suggests it once the answer is sent', function (): void {
    $policy = pwPolicy();

    expect($policy['script-src'])->not->toContain('https://tag.adnet.example')
        ->and($policy['frame-src'])->not->toContain('https://show.adnet.example')
        ->and($policy['img-src'])->not->toContain('https://pix.adnet.example')
        ->and(PluginWebsite::query()->count())->toBe(0);

    app(MarkupWebsites::class)->record();

    expect(PluginWebsite::query()->orderBy('kind')->get(['kind', 'host', 'state', 'source'])->toArray())->toBe([
        ['kind' => 'frame', 'host' => 'show.adnet.example', 'state' => 'waiting', 'source' => 'page'],
        ['kind' => 'img', 'host' => 'pix.adnet.example', 'state' => 'waiting', 'source' => 'page'],
        ['kind' => 'script', 'host' => 'tag.adnet.example', 'state' => 'waiting', 'source' => 'page'],
    ])->and(pwPolicy()['script-src'])->not->toContain('https://tag.adnet.example');

    $waiting = (string) PluginWebsite::query()->where('kind', 'script')->value('id');
    pwAllow($this->admin, 'script', 'tag.adnet.example');

    expect(PluginWebsite::query()->find($waiting)?->state)->toBe(PluginWebsite::ALLOWED)
        ->and(pwPolicy()['script-src'])->toContain('https://tag.adnet.example');
});

it('still lets in what the plugin\'s manifest declared and was consented to', function (): void {
    Billboard::$gives = [new PageInsertion('billboard.bottom', PagePosition::bodyEnd(), '<iframe src="https://frames.billboard.example/x"></iframe>')];
    $policy = pwPolicy();
    app(MarkupWebsites::class)->record();

    expect($policy['frame-src'])->toContain('https://frames.billboard.example')
        ->and($policy['connect-src'])->toContain('https://*.billboard.example')
        ->and(PluginWebsite::query()->count())->toBe(0);
});

it('writes nothing and purges nothing when allowing is refused: for an editor, without the password, or while the host disallows site code', function (): void {
    $folder = cacheOn();
    addrGet('/')->assertOk();

    expect(fn () => pwAllow($this->editor, 'script', 'tag.adnet.example'))->toThrow(AuthorizationException::class, 'Not permitted to change site code.')
        ->and(fn () => app(AllowPluginWebsite::class)->execute(new AllowPluginWebsiteInput('billboard', 'script', 'tag.adnet.example', (string) $this->admin->id)))
        ->toThrow(ElevationRequiredException::class);

    config(['teme.disallow_site_code' => true]);

    expect(fn () => pwAllow($this->admin, 'script', 'tag.adnet.example'))->toThrow(AuthorizationException::class, 'The host has switched site code off, so it can’t be changed here.')
        ->and(PluginWebsite::query()->count())->toBe(0)
        ->and(pwLog())->toBe([])
        ->and(cacheEntry('/'))->not->toBeNull();

    config(['teme.disallow_site_code' => false]);
    pwAllow($this->admin, 'script', 'tag.adnet.example');

    expect(cacheEntry('/'))->toBeNull();
});

it('drops the cached pages that show the plugin\'s cards when a website is allowed or removed', function (): void {
    cacheOn();
    cachePage('/card-page', tags: ['plugin:billboard']);
    cachePage('/other-page', tags: ['plugin:someone-else']);

    $allowed = pwAllow($this->admin, 'frame', 'show.adnet.example');

    expect(cacheEntry('/card-page'))->toBeNull()
        ->and(cacheEntry('/other-page'))->not->toBeNull();

    cachePage('/card-page', tags: ['plugin:billboard']);
    scElevated(fn () => app(RemovePluginWebsite::class)->execute(new RemovePluginWebsiteInput($allowed['id'], (string) $this->admin->id)));

    expect(cacheEntry('/card-page'))->toBeNull();
});

it('refuses a wildcard over anything anyone can register, a shared host, and anything but a website\'s name', function (string $host, string $message): void {
    expect(fn () => pwAllow($this->admin, 'script', $host))->toThrow(ValidationException::class, $message)
        ->and(PluginWebsite::query()->count())->toBe(0);
})->with([
    'a top-level wildcard' => ['*.com', 'isn’t a website’s name'],
    'a scheme alone' => ['https:', 'isn’t a website’s name'],
    'everything' => ['*', 'isn’t a website’s name'],
    'an address' => ['https://tag.adnet.example/t.js', 'isn’t a website’s name'],
    'a port' => ['tag.adnet.example:8443', 'isn’t a website’s name'],
    'a public suffix\'s wildcard' => ['*.co.uk', 'covers websites anyone can register'],
    'a hosting platform\'s wildcard' => ['*.github.io', 'covers websites anyone can register'],
    'a public suffix' => ['github.io', 'covers websites anyone can register'],
    'a country\'s second level, from the public suffix list' => ['*.co.ma', 'covers websites anyone can register'],
    'a shop platform, from the public suffix list' => ['*.myshopify.com', 'covers websites anyone can register'],
    'a shared content network' => ['cdn.jsdelivr.net', 'is a shared host'],
    'a wildcard over one' => ['*.jsdelivr.net', 'is a shared host'],
    'a wildcard over a shared network' => ['*.cloudfront.net', 'is a shared host'],
    'a wildcard under one' => ['*.d1234.cloudfront.net', 'is a shared host'],
]);

it('allows a wildcard under a website registered beneath a country\'s second level', function (): void {
    pwAllow($this->admin, 'frame', '*.example.co.uk');

    expect(PluginWebsite::query()->sole()->host)->toBe('*.example.co.uk')
        ->and(pwPolicy()['frame-src'])->toContain('https://*.example.co.uk');
});

it('allows one exact address on a shared network, which is a single customer\'s', function (): void {
    pwAllow($this->admin, 'script', 'd1234.cloudfront.net');

    expect(PluginWebsite::query()->sole()->host)->toBe('d1234.cloudfront.net')
        ->and(pwPolicy()['script-src'])->toContain('https://d1234.cloudfront.net');
});

it('allows a narrow wildcard under a registrable domain, typed with https:// and in capitals', function (): void {
    pwAllow($this->admin, 'img', 'https://*.AdNet.example/');

    expect(PluginWebsite::query()->sole()->host)->toBe('*.adnet.example')
        ->and(pwPolicy()['img-src'])->toContain('https://*.adnet.example');
});

it('logs allowing, refusing and removing, with the state before and after', function (): void {
    addrGet('/');
    app(MarkupWebsites::class)->record();
    $frame = (string) PluginWebsite::query()->where('kind', 'frame')->value('id');

    scElevated(fn () => app(RefusePluginWebsite::class)->execute(new RefusePluginWebsiteInput($frame, (string) $this->admin->id)));
    $allowed = pwAllow($this->admin, 'script', 'tag.adnet.example');
    scElevated(fn () => app(RemovePluginWebsite::class)->execute(new RemovePluginWebsiteInput($allowed['id'], (string) $this->admin->id)));

    expect(pwLog())->toEqual([
        ['plugin_website.refused', ['website' => $frame, 'plugin' => 'billboard', 'kind' => 'frame', 'host' => 'show.adnet.example', 'before_state' => 'waiting', 'after_state' => 'refused']],
        ['plugin_website.allowed', ['website' => $allowed['id'], 'plugin' => 'billboard', 'kind' => 'script', 'host' => 'tag.adnet.example', 'before_state' => 'waiting', 'after_state' => 'allowed']],
        ['plugin_website.removed', ['website' => $allowed['id'], 'plugin' => 'billboard', 'kind' => 'script', 'host' => 'tag.adnet.example', 'before_state' => 'allowed', 'after_state' => 'refused']],
    ])->and(pwPolicy()['script-src'])->not->toContain('https://tag.adnet.example');

    // A removed website isn't suggested again by the markup that still names it.
    addrGet('/');
    app(MarkupWebsites::class)->record();

    expect(PluginWebsite::query()->where('state', PluginWebsite::WAITING)->count())->toBe(1);
});

it('writes nothing when refusing or removing is refused for an editor', function (): void {
    addrGet('/');
    app(MarkupWebsites::class)->record();
    $before = DB::table('plugin_websites')->orderBy('id')->get()->all();
    $id = (string) PluginWebsite::query()->value('id');

    expect(fn () => scElevated(fn () => app(RefusePluginWebsite::class)->execute(new RefusePluginWebsiteInput($id, (string) $this->editor->id))))->toThrow(AuthorizationException::class)
        ->and(fn () => scElevated(fn () => app(RemovePluginWebsite::class)->execute(new RemovePluginWebsiteInput($id, (string) $this->editor->id))))->toThrow(AuthorizationException::class)
        ->and(DB::table('plugin_websites')->orderBy('id')->get()->all())->toEqual($before)
        ->and(pwLog())->toBe([]);
});

it('writes nothing when refusing or removing is asked without the password', function (): void {
    addrGet('/');
    app(MarkupWebsites::class)->record();
    $waiting = (string) PluginWebsite::query()->where('kind', 'frame')->value('id');
    $allowed = pwAllow($this->admin, 'script', 'tag.adnet.example');
    $before = DB::table('plugin_websites')->orderBy('id')->get()->all();
    $logged = count(pwLog());

    expect(fn () => app(RefusePluginWebsite::class)->execute(new RefusePluginWebsiteInput($waiting, (string) $this->admin->id)))->toThrow(ElevationRequiredException::class)
        ->and(fn () => app(RemovePluginWebsite::class)->execute(new RemovePluginWebsiteInput($allowed['id'], (string) $this->admin->id)))->toThrow(ElevationRequiredException::class)
        ->and(DB::table('plugin_websites')->orderBy('id')->get()->all())->toEqual($before)
        ->and(count(pwLog()))->toBe($logged);
});

it('lets none of a plugin\'s websites into a page where it drew nothing', function (): void {
    pwAllow($this->admin, 'script', 'tag.adnet.example');
    pwAllow($this->admin, 'connect', 'bid.adnet.example');

    expect(pwPolicy()['script-src'])->toContain('https://tag.adnet.example');

    Billboard::$gives = [];
    $policy = pwPolicy();

    expect($policy['script-src'])->not->toContain('https://tag.adnet.example')
        ->and($policy['connect-src'])->not->toContain('https://bid.adnet.example');
});

it('holds at most twenty websites waiting for one plugin', function (): void {
    foreach (range(1, PluginWebsite::MOST_WAITING) as $n) {
        app(SuggestPluginWebsite::class)->execute(new SuggestPluginWebsiteInput('billboard', 'img', "p{$n}.adnet.example", PluginWebsite::BY_PLUGIN));
    }

    expect(fn () => app(SuggestPluginWebsite::class)->execute(new SuggestPluginWebsiteInput('billboard', 'img', 'p21.adnet.example', PluginWebsite::BY_PLUGIN)))
        ->toThrow(ValidationException::class, 'Too many websites wait for a decision.')
        ->and(PluginWebsite::query()->count())->toBe(PluginWebsite::MOST_WAITING);
});

it('never lets a suggestion allow a website, nor keep one', function (): void {
    expect(app(SuggestPluginWebsite::class)->execute(new SuggestPluginWebsiteInput('billboard', 'script', 'tag.adnet.example', PluginWebsite::BY_PLUGIN)))->toBe(PluginWebsite::WAITING)
        ->and(fn () => app(SuggestPluginWebsite::class)->execute(new SuggestPluginWebsiteInput('billboard', 'script', 'other.adnet.example', PluginWebsite::BY_PERSON)))->toThrow(ValidationException::class)
        ->and(fn () => app(SuggestPluginWebsite::class)->execute(new SuggestPluginWebsiteInput('billboard', 'script', 'other.adnet.example', PluginWebsite::KEPT)))->toThrow(ValidationException::class)
        ->and(PluginWebsite::query()->where('state', PluginWebsite::ALLOWED)->count())->toBe(0);
});

it('lets nothing a plugin draws after the update in, even while its saved ad code waits for the snapshot', function (): void {
    // As the update's migration leaves a plugin that inserted markup.
    DB::table('plugins')->where('code', 'billboard')->update(['websites_snapshot_pending' => true]);
    app(PluginRecords::class)->changed();

    $policy = pwPolicy();
    app(MarkupWebsites::class)->record();

    expect($policy['script-src'])->not->toContain('https://tag.adnet.example')
        ->and($policy['frame-src'])->not->toContain('https://show.adnet.example')
        ->and(PluginWebsite::query()->orderBy('kind')->get(['kind', 'host', 'state', 'source'])->toArray())->toBe([
            ['kind' => 'frame', 'host' => 'show.adnet.example', 'state' => 'waiting', 'source' => 'page'],
            ['kind' => 'img', 'host' => 'pix.adnet.example', 'state' => 'waiting', 'source' => 'page'],
            ['kind' => 'script', 'host' => 'tag.adnet.example', 'state' => 'waiting', 'source' => 'page'],
        ]);
});

it('keeps what the owner allowed when the plugin is updated and its consent asked again', function (): void {
    pwAllow($this->admin, 'script', 'tag.adnet.example');

    // Disabled and enabled again, its consent given anew, at a newer version.
    $manifest = app(PluginRegistry::class)->all()['tests/billboard']->manifest;
    app()->instance(Elevation::class, new OperatorElevation);
    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/billboard', null));
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/billboard', $manifest->version(), $manifest->capabilities(), $manifest->hosts(), $manifest->hooks(), null));
    app()->forgetInstance(Elevation::class);
    DB::table('plugins')->where('code', 'billboard')->update(['version' => '1.1.0']);
    app(PluginRecords::class)->changed();

    expect(PluginWebsite::query()->sole()->state)->toBe(PluginWebsite::ALLOWED)
        ->and(pwPolicy()['script-src'])->toContain('https://tag.adnet.example');
});

it('reads the websites once a request', function (): void {
    pwAllow($this->admin, 'script', 'tag.adnet.example');
    PluginWebsites::forget();
    DB::enableQueryLog();

    PluginWebsites::allowed('billboard');
    PluginWebsites::allows('billboard', 'script', 'tag.adnet.example');
    PluginWebsites::known('billboard', 'img', 'pix.adnet.example');

    expect(collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'plugin_websites'))->count())->toBe(1);
});

it('lets a plugin suggest a website through its door, which waits, and refuses one a person couldn\'t allow', function (): void {
    expect(Billboard::$websites)->not->toBeNull();

    Billboard::$websites?->suggest(WebsiteSuggestions::CONNECTION, 'bid.adnet.example', 'Where the ad asks for bids.');

    expect(PluginWebsite::query()->sole()->only(['kind', 'host', 'state', 'source', 'note']))->toBe(['kind' => 'connect', 'host' => 'bid.adnet.example', 'state' => 'waiting', 'source' => 'plugin', 'note' => 'Where the ad asks for bids.'])
        ->and(pwPolicy()['connect-src'])->not->toContain('https://bid.adnet.example')
        ->and(fn () => Billboard::$websites?->suggest('script', '*.com'))->toThrow(WriteRefused::class);
});

it('allows, refuses and removes from the admin, answering on the page it came from, and lets only who may change site code', function (): void {
    addrGet('/');
    app(MarkupWebsites::class)->record();
    $frame = (string) PluginWebsite::query()->where('kind', 'frame')->value('id');
    $as = fn (User $person) => $this->actingAs($person)->withSession(scConfirmed())->from('/admin/plugin/billboard/records/ad/1');

    $as($this->editor)->post('/admin/settings/site-code/websites', ['plugin' => 'billboard', 'kind' => 'connect', 'host' => 'bid.adnet.example'])->assertForbidden();
    $as($this->admin)->post('/admin/settings/site-code/websites', ['plugin' => 'billboard', 'kind' => 'connect', 'host' => '*.com'])
        ->assertRedirect('/admin/plugin/billboard/records/ad/1')
        ->assertSessionHasNoErrors();

    expect(PluginWebsite::query()->where('kind', 'connect')->count())->toBe(0);

    $as($this->admin)->post('/admin/settings/site-code/websites', ['plugin' => 'billboard', 'kind' => 'connect', 'host' => 'bid.adnet.example', 'place' => 'Ad: Code'])
        ->assertRedirect('/admin/plugin/billboard/records/ad/1');
    $as($this->admin)->post("/admin/settings/site-code/websites/{$frame}/refuse")->assertRedirect('/admin/plugin/billboard/records/ad/1');
    $connect = (string) PluginWebsite::query()->where('kind', 'connect')->value('id');
    $as($this->admin)->post("/admin/settings/site-code/websites/{$connect}/remove")->assertRedirect('/admin/plugin/billboard/records/ad/1');

    expect(PluginWebsite::query()->orderBy('kind')->get(['kind', 'state', 'source', 'place'])->toArray())->toBe([
        ['kind' => 'connect', 'state' => 'refused', 'source' => 'person', 'place' => 'Ad: Code'],
        ['kind' => 'frame', 'state' => 'refused', 'source' => 'page', 'place' => null],
        ['kind' => 'img', 'state' => 'waiting', 'source' => 'page', 'place' => null],
        ['kind' => 'script', 'state' => 'waiting', 'source' => 'page', 'place' => null],
    ]);
});

it('lists every plugin\'s websites on Settings › Site code, the waiting first', function (): void {
    addrGet('/');
    app(MarkupWebsites::class)->record();
    pwAllow($this->admin, 'connect', 'bid.adnet.example');

    $this->actingAs($this->admin)->get('/admin/settings/site-code')->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('pluginWebsites', 4)
            ->where('pluginWebsites.0.state', 'waiting')
            ->where('pluginWebsites.3.host', 'bid.adnet.example')
            ->where('pluginWebsites.3.state', 'allowed')
            ->where('pluginWebsites.3.pluginName', 'Billboard')
            ->where('pluginWebsites.3.decidedBy', $this->admin->name)
            ->where('pluginWebsites.3.place', 'Ads: Code'));
});
