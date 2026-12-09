<?php

declare(strict_types=1);

use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\Doors\PluginGateRules;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\DisablePlugin;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\DisablePluginInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\PublicRoutes\PublicRouteRegistry;
use App\Domain\Security\Gates\GateCompiler;
use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\Models\GateRuleRecord;
use App\Domain\Security\Operations\Input\PublishGateRulesInput;
use App\Domain\Security\Operations\Input\WithdrawGateRulesInput;
use App\Domain\Security\Operations\PublishGateRules;
use App\Domain\Security\Operations\WithdrawGateRules;
use App\Domain\Status\Checks\GatesHealth;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Security\GateRules;
use Teme\Contracts\Security\GateRuleSet;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    PluginFixtures::use('gatekeeper');
    app()->instance(Elevation::class, new OperatorElevation);
    $this->gates = sys_get_temp_dir().'/teme-gates-'.getmypid().'-'.uniqid();
    config(['teme.gates.path' => $this->gates, 'teme.gates.enabled' => true, 'teme.gates.allow' => []]);

    $this->enable = function (): void {
        app(EnablePlugin::class)->execute(new EnablePluginInput(
            name: 'tests/gatekeeper',
            version: '1.0.0',
            capabilities: ['requests.gate', 'routes.public'],
            hosts: [],
            hooks: [],
            actorId: null,
        ));
        app(PublicRouteRegistry::class)->flush();
    };
    $this->publish = fn (GateRuleSet $rules, ?string $address = '198.51.100.23', ?string $actorId = null) => app(PublishGateRules::class)->execute(new PublishGateRulesInput('gatekeeper', $rules, $address, null, 'Mozilla/5.0', $actorId));
    $this->kept = fn (): int => GateRuleRecord::query()->count();
    $this->logged = fn (): int => DB::table('security_events')->where('type', 'gate.published')->count();
});

afterEach(function (): void {
    PluginFixtures::forget();
    File::deleteDirectory($this->gates);
});

it('offers GateRules only to a plugin granted requests.gate', function (): void {
    $doors = app(PluginDoors::class);

    expect($doors->for('tests/gatekeeper', 'gatekeeper', ['requests.gate'], [])[GateRules::class])->toBeInstanceOf(PluginGateRules::class)
        ->and($doors->for('tests/gatekeeper', 'gatekeeper', ['routes.public'], []))->not->toHaveKey(GateRules::class);
});

it('keeps one rule set a plugin, logs it, and compiles it for the gate after commit', function (): void {
    ($this->enable)();

    ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24']));
    ($this->publish)(new GateRuleSet(scopes: ['public', 'sign-in'], deny: ['203.0.113.0/24', '2001:db8::/32'], countries: ['xx'], message: 'No.'));

    $kept = GateRuleRecord::query()->sole();

    expect($kept->rules['deny'])->toBe(['203.0.113.0/24', '2001:db8::/32'])
        ->and($kept->rules['countries'])->toBe(['XX'])
        ->and(($this->logged)())->toBe(2)
        ->and(array_keys(GateFile::sets()))->toBe(['gatekeeper'])
        ->and(GateFile::sets()['gatekeeper']['scopes'])->toBe(['public' => true, 'sign-in' => true]);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get('/admin/login')->assertStatus(403);
});

it('stops gating once the plugin is disabled, and gates again once it is enabled', function (): void {
    ($this->enable)();
    ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24']));

    app(DisablePlugin::class)->execute(new DisablePluginInput('tests/gatekeeper', null));
    expect(GateFile::sets())->toBe([]);

    ($this->enable)();
    expect(array_keys(GateFile::sets()))->toBe(['gatekeeper']);
});

it('refuses rules that are too wide, writing nothing', function (GateRuleSet $rules): void {
    ($this->enable)();

    expect(fn () => ($this->publish)($rules))->toThrow(ValidationException::class);
    expect(($this->kept)())->toBe(0)
        ->and(($this->logged)())->toBe(0)
        ->and(GateFile::sets())->toBe([]);
})->with([
    'a range wider than a /8' => [new GateRuleSet(deny: ['10.0.0.0/7'])],
    'every address' => [new GateRuleSet(deny: ['0.0.0.0/0'])],
    'an IPv6 range wider than a /32' => [new GateRuleSet(deny: ['2001:db8::/31'])],
    'more IPv6 than 64 /32s' => [new GateRuleSet(deny: array_map(fn (int $index): string => sprintf('2001:%x::/32', $index), range(0, 64)))],
    'more than a quarter of IPv4' => [new GateRuleSet(deny: array_map(fn (int $first): string => $first.'.0.0.0/8', range(1, 65)))],
    'the whole site by path' => [new GateRuleSet(paths: ['/'])],
    'a browser word too short' => [new GateRuleSet(agents: ['a'])],
    'a rate below the lowest' => [new GateRuleSet(perMinute: 5)],
    'more than 200 countries' => [new GateRuleSet(countries: array_map(fn (int $index): string => chr(65 + intdiv($index, 26)).chr(65 + $index % 26), range(0, 200)))],
    'no scope' => [new GateRuleSet(scopes: [])],
    'a scope that isn’t one' => [new GateRuleSet(scopes: ['everything'])],
    'a status that isn’t a refusal' => [new GateRuleSet(status: 200)],
    'a pass with no route' => [new GateRuleSet(passes: true)],
    'a pass route the plugin doesn’t declare' => [new GateRuleSet(passes: true, passRoute: 'nowhere')],
    'a conditional pass route that matches any path' => [new GateRuleSet(passes: true, passRoute: 'anywhere')],
    'a negative pass generation' => [new GateRuleSet(passes: true, passRoute: 'pass', passGeneration: -1)],
    'not a range' => [new GateRuleSet(deny: ['example.com'])],
    'markup in the text' => [new GateRuleSet(message: '<b>No</b>')],
]);

it('refuses rules that would refuse the address publishing them, writing nothing', function (): void {
    ($this->enable)();

    expect(fn () => ($this->publish)(new GateRuleSet(scopes: ['admin'], deny: ['198.51.100.0/24'])))->toThrow(ValidationException::class, '198.51.100.23');
    expect(($this->kept)())->toBe(0);

    // Its own allow lets it through.
    ($this->publish)(new GateRuleSet(scopes: ['admin'], deny: ['198.51.100.0/24'], allow: ['198.51.100.23']));
    expect(($this->kept)())->toBe(1);
});

it('keeps a rule set’s watch-only and signed-in settings, and reads them back through the door', function (): void {
    ($this->enable)();

    ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24']));
    $default = GateRuleRecord::query()->sole()->rules;

    ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24'], watchOnly: true, passSignedIn: false));

    $kept = GateRuleRecord::query()->sole()->rules;
    $read = (new PluginGateRules('gatekeeper'))->current();

    expect([$default['watchOnly'], $default['passSignedIn']])->toBe([false, true])
        ->and([$kept['watchOnly'], $kept['passSignedIn']])->toBe([true, false])
        ->and([GateFile::sets()['gatekeeper']['watchOnly'], GateFile::sets()['gatekeeper']['passSignedIn']])->toBe([true, false])
        ->and([$read->watchOnly, $read->passSignedIn])->toBe([true, false]);
});

it('lets a watch-only set name the address publishing it, since it refuses no one', function (): void {
    ($this->enable)();

    ($this->publish)(new GateRuleSet(scopes: ['admin'], deny: ['198.51.100.0/24'], watchOnly: true));

    expect(($this->kept)())->toBe(1);
});

it('refuses rules that would refuse an address the publishing person is signed in from, writing nothing', function (): void {
    ($this->enable)();
    config(['session.driver' => 'database']);
    $person = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $person->id, 'ip_address' => '192.0.2.44', 'user_agent' => 'Mozilla/5.0', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    expect(fn () => ($this->publish)(new GateRuleSet(scopes: ['sign-in'], deny: ['192.0.2.0/24']), null, (string) $person->id))->toThrow(ValidationException::class, '192.0.2.44');
    expect(($this->kept)())->toBe(0);
});

it('refuses a plugin that wasn’t granted requests.gate, or isn’t enabled, writing nothing', function (): void {
    PluginRecord::factory()->enabled()->create([
        'name' => 'tests/gatekeeper',
        'code' => 'gatekeeper',
        'version' => '1.0.0',
        'consent' => ['capabilities' => ['routes.public'], 'hosts' => [], 'hooks' => []],
    ]);

    expect(fn () => ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24'])))->toThrow(AuthorizationException::class);

    PluginRecord::query()->update(['state' => PluginRecord::DISABLED, 'consent' => ['capabilities' => ['requests.gate'], 'hosts' => [], 'hooks' => []]]);

    expect(fn () => ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24'])))->toThrow(AuthorizationException::class);
    expect(($this->kept)())->toBe(0)
        ->and(($this->logged)())->toBe(0)
        ->and(GateFile::sets())->toBe([]);
});

it('publishes, reads and withdraws through the door, its refusals the contract’s', function (): void {
    ($this->enable)();
    $door = new PluginGateRules('gatekeeper');

    $door->publish(new GateRuleSet(deny: ['203.0.113.7'], perMinute: 120));

    expect($door->current()?->deny)->toBe(['203.0.113.7/32'])
        ->and($door->current()?->perMinute)->toBe(120)
        ->and(fn () => $door->publish(new GateRuleSet(deny: ['0.0.0.0/1'])))->toThrow(WriteRefused::class, 'too wide');

    $door->withdraw();

    expect($door->current())->toBeNull()
        ->and(GateFile::sets())->toBe([])
        ->and(DB::table('security_events')->where('type', 'gate.withdrawn')->count())->toBe(1);
});

it('refuses a door of a plugin that may not gate requests, writing nothing', function (): void {
    $door = new PluginGateRules('gatekeeper');

    expect(fn () => $door->publish(new GateRuleSet(deny: ['203.0.113.7'])))->toThrow(WriteRefused::class)
        ->and(fn () => $door->withdraw())->toThrow(WriteRefused::class);
    expect(($this->kept)())->toBe(0);
});

it('removes the rule set with the plugin’s row', function (): void {
    ($this->enable)();
    ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24']));

    PluginRecord::query()->delete();

    expect(($this->kept)())->toBe(0);
});

it('leaves out the rules of a plugin switched off on the server', function (): void {
    ($this->enable)();
    ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24']));
    config(['teme.plugins.disabled' => 'tests/gatekeeper']);

    app(GateCompiler::class)->compile();

    expect(GateFile::sets())->toBe([]);
});

it('warns on Status when rules are kept but the file they compile into can’t be read', function (): void {
    ($this->enable)();
    ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24']));
    expect((new GatesHealth)->banner())->toBeNull();

    File::deleteDirectory($this->gates);

    expect((new GatesHealth)->banner()?->message)->toContain('can’t read');
});

it('withdraws nothing for a plugin no longer granted requests.gate, writing nothing', function (): void {
    ($this->enable)();
    ($this->publish)(new GateRuleSet(deny: ['203.0.113.0/24']));
    PluginRecord::query()->update(['consent' => ['capabilities' => ['routes.public'], 'hosts' => [], 'hooks' => []]]);

    expect(fn () => app(WithdrawGateRules::class)->execute(new WithdrawGateRulesInput('gatekeeper', null)))->toThrow(AuthorizationException::class);
    expect(($this->kept)())->toBe(1)
        ->and(DB::table('security_events')->where('type', 'gate.withdrawn')->count())->toBe(0);
});
