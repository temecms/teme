<?php

declare(strict_types=1);

use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\GateRuleSets;
use App\Domain\Status\Checks\GatesHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Teme\Contracts\Security\GateRuleSet;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->gates = sys_get_temp_dir().'/teme-gates-'.getmypid().'-'.uniqid();
    config(['teme.gates.path' => $this->gates, 'teme.gates.enabled' => true, 'teme.gates.allow' => [], 'cache.default' => 'database', 'teme.gates.rate_store' => null]);
    $this->rules = fn (GateRuleSet $rules) => GateFile::write(['gatekeeper' => GateRuleSets::compile(GateRuleSets::read($rules), null)]);
});

afterEach(fn () => File::deleteDirectory($this->gates));

it('warns that speed limits are off when a plugin sets one and the site has no fast counter', function (): void {
    config(['cache.default' => 'database', 'teme.gates.rate_store' => null, 'teme.gates.apcu' => false]);
    ($this->rules)(new GateRuleSet(deny: ['203.0.113.0/24']));
    expect((new GatesHealth)->banner())->toBeNull();

    ($this->rules)(new GateRuleSet(perMinute: 60));
    expect((new GatesHealth)->banner()?->message)->toBe('A security plugin sets a speed limit, but this site has no fast counter, so speed limits are off.');

    config(['cache.default' => 'redis']);
    expect((new GatesHealth)->banner())->toBeNull();
});

it('names the entries of TEME_GATE_ALLOW that are not an address or a range', function (): void {
    config(['teme.gates.allow' => ['198.51.100.23', 'example.com', '10.0.0.0/33']]);

    expect((new GatesHealth)->banner()?->message)->toContain('example.com, 10.0.0.0/33')
        ->not->toContain('198.51.100.23');
});

it('says nothing while gates are off', function (): void {
    ($this->rules)(new GateRuleSet(perMinute: 60));
    config(['teme.gates.enabled' => false, 'teme.gates.allow' => ['rubbish']]);

    expect((new GatesHealth)->banner())->toBeNull();
});

it('reads TEME_GATES as on only when unset, empty or a yes, and TEME_GATE_ALLOW as a list', function (?string $gates, bool $on): void {
    $read = function (array $env): array {
        foreach ($env as $name => $value) {
            $value === null ? putenv($name) : putenv($name.'='.$value);
            $_ENV[$name] = $_SERVER[$name] = $value;
        }

        try {
            return (require base_path('config/teme.php'))['gates'];
        } finally {
            foreach (array_keys($env) as $name) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            }
        }
    };

    expect($read(['TEME_GATES' => $gates])['enabled'])->toBe($on)
        ->and($read(['TEME_GATE_ALLOW' => ' 198.51.100.23 , 2001:db8::/48,, rubbish '])['allow'])->toBe(['198.51.100.23', '2001:db8::/48', 'rubbish']);
})->with([
    'unset' => [null, true],
    'empty' => ['', true],
    'on' => ['on', true],
    'off' => ['off', false],
    'false' => ['false', false],
    '0' => ['0', false],
    'a typo' => ['of', false],
]);
