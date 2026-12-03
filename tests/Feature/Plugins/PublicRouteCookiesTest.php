<?php

declare(strict_types=1);

use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\PublicRoutes\PublicCookies;
use App\Domain\PublicRoutes\PublicRouteRegistry;
use App\Domain\Security\Gates\GatePass;
use App\Domain\Security\Operations\Input\PublishGateRulesInput;
use App\Domain\Security\Operations\PublishGateRules;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Teme\Contracts\Routes\PublicCookie;
use Teme\Contracts\Security\GateRuleSet;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('gatekeeper');
    app()->instance(Elevation::class, new OperatorElevation);
    $this->gates = sys_get_temp_dir().'/teme-gates-'.getmypid().'-'.uniqid();
    config(['teme.gates.path' => $this->gates, 'teme.gates.enabled' => true, 'teme.gates.allow' => []]);

    app(EnablePlugin::class)->execute(new EnablePluginInput(
        name: 'tests/gatekeeper',
        version: '1.0.0',
        capabilities: ['requests.gate', 'routes.public'],
        hosts: [],
        hooks: [],
        actorId: null,
    ));
    app(PublicRouteRegistry::class)->flush();

    $this->rules = fn (GateRuleSet $rules) => app(PublishGateRules::class)->execute(new PublishGateRulesInput('gatekeeper', $rules, '198.51.100.23'));
    $this->visitor = fn () => $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
    $this->cookie = fn (TestResponse $response, string $name): ?Cookie => collect($response->headers->getCookies())->first(fn (Cookie $cookie): bool => $cookie->getName() === $name);
});

afterEach(function (): void {
    PluginFixtures::forget();
    File::deleteDirectory($this->gates);
});

it('sets a pass from the plugin’s pass route that its rules let through, even for a refused visitor', function (): void {
    ($this->rules)(new GateRuleSet(deny: ['203.0.113.0/24'], passes: true, passRoute: 'pass'));

    ($this->visitor)()->get('/gatekeeper/cookies')->assertStatus(403);

    $answer = ($this->visitor)()->get('/gatekeeper/pass')->assertOk()->assertSee('welcome');
    $pass = ($this->cookie)($answer, 'teme_pass_gatekeeper');

    expect($pass)->not->toBeNull()
        ->and($pass?->isSecure())->toBeTrue()
        ->and($pass?->isHttpOnly())->toBeTrue()
        ->and($pass?->getSameSite())->toBe('lax')
        ->and($pass?->getMaxAge())->toBe(3600)
        ->and($answer->headers->has(GatePass::HEADER))->toBeFalse()
        ->and($answer->headers->get('Cache-Control'))->toContain('no-store');

    // Only an API client is handed the pass in a header, which page scripts could read.
    $api = ($this->visitor)()->getJson('/gatekeeper/pass')->assertOk();
    expect($api->headers->get(GatePass::HEADER))->toBe(($this->cookie)($api, 'teme_pass_gatekeeper')?->getValue());

    ($this->visitor)()->withUnencryptedCookie('teme_pass_gatekeeper', (string) $pass?->getValue())->get('/gatekeeper/cookies')->assertOk();
    ($this->visitor)()->withHeader(GatePass::HEADER, (string) $pass?->getValue())->get('/gatekeeper/cookies')->assertOk();
});

it('drops a pass from any other route, or when its rules let no pass through', function (): void {
    ($this->rules)(new GateRuleSet(deny: ['192.0.2.0/24'], passes: true, passRoute: 'pass'));

    $other = $this->get('/gatekeeper/other')->assertOk();
    expect(($this->cookie)($other, 'teme_pass_gatekeeper'))->toBeNull()
        ->and($other->headers->has(GatePass::HEADER))->toBeFalse();

    ($this->rules)(new GateRuleSet(deny: ['192.0.2.0/24'], passRoute: 'pass'));

    expect(($this->cookie)($this->get('/gatekeeper/pass')->assertOk(), 'teme_pass_gatekeeper'))->toBeNull();
});

it('sets the plugin’s own cookie and an allowed header, and drops another plugin’s cookie, a forged pass and other headers', function (): void {
    $answer = $this->get('/gatekeeper/cookies')->assertOk();
    $own = ($this->cookie)($answer, 'gatekeeper_seen');

    expect($own?->getValue())->toBe('yes')
        ->and($own?->isSecure())->toBeTrue()
        ->and($own?->isHttpOnly())->toBeTrue()
        ->and(($this->cookie)($answer, 'inbound_seen'))->toBeNull()
        ->and(($this->cookie)($answer, 'teme_pass_gatekeeper'))->toBeNull()
        ->and(($this->cookie)($answer, 'sneaky'))->toBeNull()
        ->and($answer->headers->get('Retry-After'))->toBe('30')
        ->and($answer->headers->get('X-Frame-Options'))->not->toBe('ALLOWALL')
        ->and($answer->headers->get('Cache-Control'))->toContain('no-store');
});

it('never lets the page cache keep an answer that sets a cookie', function (): void {
    $answer = $this->get('/gatekeeper/stored')->assertOk();

    expect(($this->cookie)($answer, 'gatekeeper_seen'))->not->toBeNull()
        ->and($answer->headers->get('Cache-Control'))->toContain('no-store');
});

it('never sets a cookie under Teme’s own prefix, even for a plugin whose code would make it one', function (): void {
    expect(PublicCookies::make('teme', new PublicCookie('teme_session', 'x')))->toBeNull()
        ->and(PublicCookies::make('gatekeeper', new PublicCookie('gatekeeper_seen', 'x')))->not->toBeNull();
});
