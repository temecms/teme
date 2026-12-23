<?php

declare(strict_types=1);

use App\Domain\Cache\SignedInMarker;
use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\GatePass;
use App\Domain\Security\Gates\GateRefusal;
use App\Domain\Security\Gates\GateRefusals;
use App\Domain\Security\Gates\GateRuleSets;
use App\Http\Middleware\GateRequests;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Teme\Contracts\Security\GateRuleSet;
use Tests\Fixtures\Deployment\Edge;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->gates = sys_get_temp_dir().'/teme-gates-'.getmypid().'-'.uniqid();
    config(['teme.gates.path' => $this->gates, 'teme.gates.enabled' => true, 'teme.gates.allow' => []]);
    Edge::probe();
    $this->visitor = fn (string $address = Edge::READER, array $more = []) => $this->withServerVariables(['REMOTE_ADDR' => $address, ...$more]);
});

afterEach(function (): void {
    File::deleteDirectory($this->gates);
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
    Request::setTrustedHosts([]);
});

/**
 * Compiles these rules as the gatekeeper plugin's, as publishing them would.
 */
function gatesFor(GateRuleSet $rules, string $code = 'gatekeeper', ?string $passPath = null): void
{
    GateFile::write([$code => GateRuleSets::compile(GateRuleSets::read($rules), $passPath)]);
}

it('runs right after the proxies are trusted and before CORS, the 304 check and the page cache', function (): void {
    $global = app(HttpKernel::class)->getGlobalMiddleware();
    $gate = array_search(GateRequests::class, $global, true);

    expect($gate)->toBe(array_search(TrustProxies::class, $global, true) + 1)
        ->and($gate)->toBeLessThan(array_search(HandleCors::class, $global, true));
});

it('refuses to build a middleware stack with no TrustProxies to follow', function (): void {
    expect(GateRequests::placedIn([TrustProxies::class, HandleCors::class]))->toBe([TrustProxies::class, GateRequests::class, HandleCors::class])
        ->and(fn () => GateRequests::placedIn([HandleCors::class]))->toThrow(LogicException::class);
});

it('refuses a denied address with short plain text that no cache keeps', function (): void {
    gatesFor(new GateRuleSet(deny: ['203.0.113.0/24'], message: 'Not from here.'));

    $refused = ($this->visitor)()->get('/_teme/edge-probe');

    $refused->assertStatus(403)
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
        ->assertHeaderMissing('Set-Cookie');
    expect($refused->getContent())->toBe("Not from here.\n")
        ->and($refused->headers->get('Cache-Control'))->toContain('no-store');

    ($this->visitor)(Edge::OTHER_READER)->get('/_teme/edge-probe')->assertOk();
});

it('answers 451 when the rules say so, and Teme’s own text when they give none', function (): void {
    gatesFor(new GateRuleSet(deny: ['203.0.113.7'], status: 451));

    ($this->visitor)()->get('/_teme/edge-probe')->assertStatus(451)->assertSee('isn’t available where you are', false);
});

it('reads the visitor’s address behind a trusted proxy, and the proxy’s when it isn’t trusted', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER]));

    Edge::trustProxies('private');
    $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get('/_teme/edge-probe')->assertStatus(403);

    Edge::trustProxies('');
    $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get('/_teme/edge-probe')->assertOk();
});

it('refuses only in the scopes the rules name', function (string $path, string $scope): void {
    gatesFor(new GateRuleSet(scopes: [$scope], deny: [Edge::READER]));
    expect(($this->visitor)()->get($path)->status())->toBe(403);

    gatesFor(new GateRuleSet(scopes: array_values(array_diff(GateRuleSet::SCOPES, [$scope])), deny: [Edge::READER]));
    expect(($this->visitor)()->get($path)->status())->not->toBe(403);
})->with([
    'a public page' => ['/_teme/edge-probe', 'public'],
    'the API' => ['/api/v1', 'api'],
    'the API in capitals' => ['/API/v1', 'api'],
    'the admin' => ['/admin', 'admin'],
    'the admin with two slashes' => ['//admin', 'admin'],
    'the admin in capitals' => ['/Admin', 'admin'],
    'the admin behind index.php' => ['/index.php/admin', 'admin'],
    'the admin encoded' => ['/%61dmin', 'admin'],
    'a page under the admin' => ['/admin/users', 'admin'],
    'signing in' => ['/admin/login', 'sign-in'],
    'signing in behind index.php' => ['/index.php/admin/login', 'sign-in'],
    'a password reset' => ['/admin/forgot-password', 'sign-in'],
    'confirming a password' => ['/admin/user/confirm-password', 'sign-in'],
    'the confirmed password status' => ['/admin/user/confirmed-password-status', 'sign-in'],
    'verifying an email' => ['/admin/email/verify', 'sign-in'],
    'an email verification link' => ['/admin/email/verify/1/abc', 'sign-in'],
    'asking for another verification email' => ['/admin/email/verification-notification', 'sign-in'],
    'setting up two-factor' => ['/admin/user/two-factor-authentication', 'sign-in'],
    'two-factor recovery codes' => ['/admin/user/two-factor-recovery-codes', 'sign-in'],
    'the two-factor page' => ['/admin/account/two-factor', 'sign-in'],
    'signing in with a trailing slash' => ['/admin/login/', 'sign-in'],
    'signing in with an encoded slash' => ['/admin%2Flogin', 'sign-in'],
    'the admin with a trailing slash' => ['/admin/', 'admin'],
    'the admin with an encoded slash' => ['/%2Fadmin/users', 'admin'],
]);

it('reads a path with dot segments both resolved and as given, and applies rules for either', function (string $path, string $scope): void {
    gatesFor(new GateRuleSet(scopes: [$scope], deny: [Edge::READER]));

    expect(($this->visitor)()->get($path)->status())->toBe(403);
})->with([
    'the admin above a dot segment' => ['/admin/%2e%2e', 'admin'],
    'the API above dot segments' => ['/api/v1/%2e%2e/%2e%2e', 'api'],
]);

it('refuses a HEAD request as it refuses a GET', function (string $path): void {
    gatesFor(new GateRuleSet(scopes: ['admin', 'sign-in'], deny: [Edge::READER]));

    ($this->visitor)()->call('HEAD', $path)->assertStatus(403);
})->with(['/admin/login', '/admin/users']);

it('refuses with HSTS over https, and starts no session', function (): void {
    config(['session.driver' => 'database']);
    Edge::production();
    Edge::trustProxies('private');
    gatesFor(new GateRuleSet(scopes: GateRuleSet::SCOPES, deny: [Edge::READER]));

    $refused = $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get('http://example.com/admin/login');

    $refused->assertStatus(403);
    expect($refused->headers->get('Strict-Transport-Security'))->toStartWith('max-age=')
        ->and(DB::table('sessions')->count())->toBe(0);
});

it('lets the request through when the rules file won’t load', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER]));
    $name = trim((string) file_get_contents($this->gates.'/current'));
    file_put_contents($this->gates.'/'.$name, "<?php\n\nreturn [;\n");
    $reported = [];
    app(ExceptionHandler::class)->reportable(function (Throwable $failure) use (&$reported): void {
        $reported[] = $failure::class;
    });

    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
    expect($reported)->toContain(ParseError::class);
});

it('never refuses the Plugins, Extensions and Updates pages, or the health check', function (string $path): void {
    gatesFor(new GateRuleSet(scopes: GateRuleSet::SCOPES, deny: [Edge::READER]));

    expect(($this->visitor)()->get($path)->status())->not->toBe(403);
})->with(['/admin/plugins', '/admin/plugins/gatekeeper/disable', '/Admin/Plugins', '/admin/extensions', '/admin/tools/updates', '/up']);

it('refuses a path that only reaches those pages through dot segments', function (): void {
    gatesFor(new GateRuleSet(scopes: ['admin'], deny: [Edge::READER]));

    expect(($this->visitor)()->get('/admin/plugins/../users')->status())->toBe(403);
});

it('lets every request through with TEME_GATES=off', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER]));
    config(['teme.gates.enabled' => false]);

    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
});

it('never refuses an address TEME_GATE_ALLOW lists, or loopback', function (): void {
    gatesFor(new GateRuleSet(deny: ['203.0.113.0/24', '127.0.0.0/8', '::1']));
    config(['teme.gates.allow' => ['203.0.113.0/28']]);

    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
    ($this->visitor)('203.0.113.200')->get('/_teme/edge-probe')->assertStatus(403);
    ($this->visitor)('127.0.0.1')->get('/_teme/edge-probe')->assertOk();
    ($this->visitor)('::1')->get('/_teme/edge-probe')->assertOk();
});

it('lets loopback through only when the connection itself is from loopback', function (): void {
    gatesFor(new GateRuleSet(deny: ['127.0.0.0/8', Edge::TRAEFIK]));
    Edge::trustProxies('private');

    $this->withServerVariables(Edge::viaTraefik('127.0.0.1'))->get('/_teme/edge-probe')->assertStatus(403);
});

it('lets an allowed address through the plugin’s own rules', function (): void {
    gatesFor(new GateRuleSet(deny: ['203.0.113.0/24'], allow: [Edge::READER]));

    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
    ($this->visitor)('203.0.113.8')->get('/_teme/edge-probe')->assertStatus(403);
});

it('refuses a browser or a path the rules name', function (): void {
    gatesFor(new GateRuleSet(agents: ['badbot'], paths: ['/xmlrpc.php']));

    ($this->visitor)(Edge::READER, ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; BadBot/2.1)'])->get('/_teme/edge-probe')->assertStatus(403);
    ($this->visitor)()->get('/XMLRPC.php')->assertStatus(403);
    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
});

it('believes CF-IPCountry only from Cloudflare’s addresses, straight or through a trusted proxy', function (): void {
    gatesFor(new GateRuleSet(countries: ['XX']));
    Edge::trustProxies('private');
    $through = fn (string $chain, string $country) => $this->withServerVariables([...Edge::viaTraefik($chain), 'HTTP_CF_IPCOUNTRY' => $country])->get('/_teme/edge-probe');

    expect($through(Edge::READER.', '.Edge::CLOUDFLARE, 'xx')->status())->toBe(403)
        ->and($through(Edge::READER.', '.Edge::CLOUDFLARE, 'FR')->status())->toBe(200)
        // A trusted proxy that took the request from anyone but Cloudflare passes on the visitor's own word.
        ->and($through(Edge::READER, 'XX')->status())->toBe(200);

    Edge::trustProxies('');
    expect(($this->visitor)(Edge::CLOUDFLARE, ['HTTP_CF_IPCOUNTRY' => 'XX'])->get('/_teme/edge-probe')->status())->toBe(403)
        ->and(($this->visitor)(Edge::READER, ['HTTP_CF_IPCOUNTRY' => 'XX'])->get('/_teme/edge-probe')->status())->toBe(200)
        // Cloudflare's address claimed by an untrusted sender is not a hop of the chain.
        ->and(($this->visitor)(Edge::READER, ['HTTP_CF_IPCOUNTRY' => 'XX', 'HTTP_X_FORWARDED_FOR' => Edge::CLOUDFLARE])->get('/_teme/edge-probe')->status())->toBe(200);
});

it('answers 429 once an address asks more often than the rate, counted in Valkey', function (): void {
    config(['cache.prefix' => cacheValkey(), 'teme.gates.rate_store' => 'redis']);
    gatesFor(new GateRuleSet(perMinute: 30));

    foreach (range(1, 30) as $_) {
        ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
    }

    ($this->visitor)()->get('/_teme/edge-probe')->assertStatus(429)->assertHeader('Retry-After', '60');
    ($this->visitor)(Edge::OTHER_READER)->get('/_teme/edge-probe')->assertOk();
});

it('counts an IPv6 visitor’s rate by its /64', function (): void {
    config(['cache.prefix' => cacheValkey(), 'teme.gates.rate_store' => 'redis']);
    gatesFor(new GateRuleSet(perMinute: 30));

    foreach (range(1, 30) as $index) {
        ($this->visitor)('2001:db8:1:2::'.dechex($index))->get('/_teme/edge-probe')->assertOk();
    }

    ($this->visitor)('2001:db8:1:2:ffff::1')->get('/_teme/edge-probe')->assertStatus(429);
    ($this->visitor)('2001:db8:1:3::1')->get('/_teme/edge-probe')->assertOk();
});

it('counts no rate without a fast counter, such as on the database store', function (): void {
    config(['cache.default' => 'database', 'teme.gates.rate_store' => null, 'teme.gates.apcu' => false]);
    gatesFor(new GateRuleSet(perMinute: 30));

    foreach (range(1, 31) as $_) {
        ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
    }

    expect(DB::table('cache')->count())->toBe(0);
});

it('lets the request through when the counter fails', function (): void {
    config([
        'database.redis.gate-broken' => ['host' => '127.0.0.1', 'port' => 1, 'timeout' => 0.5],
        'cache.stores.gate-broken' => ['driver' => 'redis', 'connection' => 'gate-broken'],
        'teme.gates.rate_store' => 'gate-broken',
    ]);
    gatesFor(new GateRuleSet(perMinute: 30));

    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
});

it('logs a counted request.refused line, one an address an hour', function (): void {
    gatesFor(new GateRuleSet(deny: ['203.0.113.0/24']));

    ($this->visitor)()->get('/_teme/edge-probe')->assertStatus(403);
    ($this->visitor)()->get('/_teme/edge-probe')->assertStatus(403);
    ($this->visitor)('203.0.113.9')->get('/_teme/edge-probe')->assertStatus(403);

    $rows = DB::table('security_events')->where('type', 'request.refused')->orderBy('ip')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('count', 'ip')->all())->toBe([Edge::READER => 2, '203.0.113.9' => 1])
        ->and($rows->every(fn (object $row): bool => $row->counted === true))->toBeTrue()
        ->and(json_decode((string) $rows->first()->context, true))->toEqual(['plugin' => 'gatekeeper', 'scope' => 'public', 'status' => 403]);
});

it('keeps no new address’s line once the hour has its most, and goes on counting the ones it has', function (): void {
    $refusals = app(GateRefusals::class);
    $refusal = new GateRefusal('gatekeeper', 403, '', 'public');

    foreach (range(1, GateRefusals::MOST_PER_HOUR) as $index) {
        $refusals->record($refusal, '10.0.'.intdiv($index, 256).'.'.($index % 256));
    }

    $refusals->record($refusal, '203.0.113.250');
    $refusals->record($refusal, '10.0.0.1');

    expect(DB::table('security_events')->where('type', 'request.refused')->count())->toBe(GateRefusals::MOST_PER_HOUR)
        ->and(DB::table('security_events')->where('ip', '10.0.0.1')->value('count'))->toBe(2);
});

it('refuses a forged or ended pass, and lets a pass the plugin granted through', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER], passes: true, passRoute: 'pass'), passPath: '/gatekeeper/pass');
    $withPass = fn (string $pass) => ($this->visitor)()->withUnencryptedCookie(GatePass::COOKIE.'gatekeeper', $pass)->get('/_teme/edge-probe');

    expect($withPass('gatekeeper.'.(time() + 3600).'.forged')->status())->toBe(403)
        ->and($withPass(GatePass::make('another', 3600, 0, 'localhost'))->status())->toBe(403)
        ->and($withPass(GatePass::make('gatekeeper', 3600, 0, 'localhost'))->status())->toBe(200)
        ->and(($this->visitor)()->withHeader(GatePass::HEADER, GatePass::make('gatekeeper', 3600, 0, 'localhost'))->get('/_teme/edge-probe')->status())->toBe(200);

    $ending = GatePass::make('gatekeeper', 3600, 0, 'localhost');
    $this->travel(2)->hours();
    expect($withPass($ending)->status())->toBe(403);
});

it('refuses a pass whose end was moved, one for another host, and one longer than 30 days', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER], passes: true, passRoute: 'pass'), passPath: '/gatekeeper/pass');
    $withPass = fn (string $pass) => ($this->visitor)()->withUnencryptedCookie(GatePass::COOKIE.'gatekeeper', $pass)->get('/_teme/edge-probe');
    [$code, $ends, $signature] = explode('.', GatePass::make('gatekeeper', 3600, 0, 'localhost'));

    expect($withPass(implode('.', [$code, (int) $ends + 86_400, $signature]))->status())->toBe(403)
        ->and($withPass(GatePass::make('gatekeeper', 3600, 0, 'copy.example.org'))->status())->toBe(403)
        ->and($withPass(GatePass::make('gatekeeper', 31 * 86_400, 0, 'localhost'))->status())->toBe(403);
});

it('voids every pass the plugin granted once its pass generation is raised', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER], passes: true, passRoute: 'pass'), passPath: '/gatekeeper/pass');
    $pass = GatePass::make('gatekeeper', 3600, 0, 'localhost');
    $withPass = fn () => ($this->visitor)()->withUnencryptedCookie(GatePass::COOKIE.'gatekeeper', $pass)->get('/_teme/edge-probe');

    $withPass()->assertOk();

    gatesFor(new GateRuleSet(deny: [Edge::READER], passes: true, passRoute: 'pass', passGeneration: 1), passPath: '/gatekeeper/pass');

    $withPass()->assertStatus(403);
    ($this->visitor)()->withUnencryptedCookie(GatePass::COOKIE.'gatekeeper', GatePass::make('gatekeeper', 3600, 1, 'localhost'))->get('/_teme/edge-probe')->assertOk();
});

it('honours no pass while the site has no key', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER], passes: true, passRoute: 'pass'), passPath: '/gatekeeper/pass');
    config(['app.key' => '']);

    ($this->visitor)()->withUnencryptedCookie(GatePass::COOKIE.'gatekeeper', GatePass::make('gatekeeper', 3600, 0, 'localhost'))->get('/_teme/edge-probe')->assertStatus(403);
});

it('lets no pass through rules that don’t let passes through', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER]));

    ($this->visitor)()->withUnencryptedCookie(GatePass::COOKIE.'gatekeeper', GatePass::make('gatekeeper', 3600, 0, 'localhost'))->get('/_teme/edge-probe')->assertStatus(403);
});

it('lets the pass route past its own plugin’s rules only, and nothing else past them', function (): void {
    gatesFor(new GateRuleSet(scopes: ['public', 'sign-in'], deny: [Edge::READER], passes: true, passRoute: 'pass'), passPath: '/gatekeeper/pass');

    expect(($this->visitor)()->get('/gatekeeper/pass')->status())->not->toBe(403)
        ->and(($this->visitor)()->get('/some-post')->status())->toBe(403)
        ->and(($this->visitor)()->get('/admin/login')->status())->toBe(403);

    GateFile::write([
        'gatekeeper' => GateRuleSets::compile(GateRuleSets::read(new GateRuleSet(deny: [Edge::READER], passes: true, passRoute: 'pass')), '/gatekeeper/pass'),
        'warden' => GateRuleSets::compile(GateRuleSets::read(new GateRuleSet(deny: [Edge::READER])), null),
    ]);

    ($this->visitor)()->get('/gatekeeper/pass')->assertStatus(403);
});

it('reads no file and refuses nothing when no plugin published rules', function (): void {
    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();

    expect(is_dir($this->gates))->toBeFalse();
});

it('lets a signed-in browser through a set that passes them, and refuses a forged or ended marker', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER]));
    $marked = fn (string $value) => ($this->visitor)()->withUnencryptedCookie(SignedInMarker::COOKIE, $value)->get('/_teme/edge-probe');

    $marked(SignedInMarker::make(7, 3600, 'localhost'))->assertOk();
    $marked('1')->assertStatus(403);
    $marked('7.'.(time() + 3600).'.forged')->assertStatus(403);
    $marked(SignedInMarker::make(7, 3600, 'another.example'))->assertStatus(403);
    $ended = SignedInMarker::make(7, 60, 'localhost');
    $this->travel(2)->minutes();
    $marked($ended)->assertStatus(403);
});

it('refuses a signed-in browser when the rule set says not to pass them', function (): void {
    gatesFor(new GateRuleSet(deny: [Edge::READER], passSignedIn: false));

    ($this->visitor)()->withUnencryptedCookie(SignedInMarker::COOKIE, SignedInMarker::make(7, 3600, 'localhost'))->get('/_teme/edge-probe')->assertStatus(403);
});

it('never passes a marker in the sign-in scope', function (): void {
    gatesFor(new GateRuleSet(scopes: ['public', 'admin', 'sign-in'], deny: [Edge::READER]));
    $marker = SignedInMarker::make(7, 3600, 'localhost');

    ($this->visitor)()->withUnencryptedCookie(SignedInMarker::COOKIE, $marker)->get('/admin/login')->assertStatus(403);
    ($this->visitor)()->withUnencryptedCookie(SignedInMarker::COOKIE, $marker)->get('/_teme/edge-probe')->assertOk();
});

it('refuses nothing in a watch-only set, and counts what it would have refused as request.watched', function (): void {
    gatesFor(new GateRuleSet(deny: ['203.0.113.0/24'], watchOnly: true));

    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
    ($this->visitor)()->get('/_teme/edge-probe')->assertOk();
    ($this->visitor)(Edge::OTHER_READER)->get('/_teme/edge-probe')->assertOk();

    $rows = DB::table('security_events')->where('type', 'request.watched')->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->count)->toBe(2)
        ->and($rows->first()->counted)->toBeTrue()
        ->and($rows->first()->ip)->toBe(Edge::READER)
        ->and(json_decode((string) $rows->first()->context, true))->toEqual(['plugin' => 'gatekeeper', 'scope' => 'public', 'status' => 403])
        ->and(DB::table('security_events')->where('type', 'request.refused')->count())->toBe(0);
});

it('counts a watch-only set’s match and still refuses by a later set', function (): void {
    GateFile::write([
        'alarm' => GateRuleSets::compile(GateRuleSets::read(new GateRuleSet(deny: [Edge::READER], watchOnly: true)), null),
        'gatekeeper' => GateRuleSets::compile(GateRuleSets::read(new GateRuleSet(deny: [Edge::READER])), null),
    ]);

    ($this->visitor)()->get('/_teme/edge-probe')->assertStatus(403);

    expect(DB::table('security_events')->where('type', 'request.watched')->count())->toBe(1)
        ->and(DB::table('security_events')->where('type', 'request.refused')->count())->toBe(1);
});

it('keeps each plugin’s refusals in its own row for one address and hour', function (): void {
    $refusals = app(GateRefusals::class);

    $refusals->record(new GateRefusal('gatekeeper', 403, '', 'public'), '203.0.113.9');
    $refusals->record(new GateRefusal('watcher', 403, '', 'public'), '203.0.113.9');

    expect(DB::table('security_events')->where('type', 'request.refused')->orderBy('subject')->pluck('count', 'subject')->all())->toBe(['gate:gatekeeper' => 1, 'gate:watcher' => 1]);
});
