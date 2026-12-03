<?php

declare(strict_types=1);

use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\GateRuleSets;
use App\Domain\Status\Checks\GatesUnseenPages;
use Illuminate\Support\Facades\File;
use Teme\Contracts\Security\GateRuleSet;

beforeEach(function (): void {
    $this->gates = sys_get_temp_dir().'/teme-gates-'.getmypid().'-'.uniqid();
    config(['teme.gates.path' => $this->gates, 'teme.gates.enabled' => true, 'page_cache.enabled' => true, 'page_cache.driver' => 'file', 'page_cache.cdn.driver' => null]);
    $this->rules = fn (array $scopes) => GateFile::write(['gatekeeper' => GateRuleSets::compile(GateRuleSets::read(new GateRuleSet(scopes: $scopes, deny: ['203.0.113.0/24'])), null)]);
});

afterEach(fn () => File::deleteDirectory($this->gates));

it('warns when the static-file driver serves pages a gate refuses visitors of', function (): void {
    ($this->rules)(['public']);
    expect((new GatesUnseenPages)->banner())->toBeNull();

    config(['page_cache.driver' => 'static']);
    expect((new GatesUnseenPages)->banner()?->message)->toContain('with no PHP');
});

it('warns when a CDN serves pages a gate refuses visitors of', function (): void {
    ($this->rules)(['api']);
    config(['page_cache.cdn.driver' => 'cloudflare']);

    expect((new GatesUnseenPages)->banner()?->message)->toContain('CDN');
});

it('says nothing when no rule refuses public pages or the API, or gates are off', function (): void {
    config(['page_cache.driver' => 'static']);
    expect((new GatesUnseenPages)->banner())->toBeNull();

    ($this->rules)(['admin', 'sign-in']);
    expect((new GatesUnseenPages)->banner())->toBeNull();

    ($this->rules)(['public']);
    config(['teme.gates.enabled' => false]);
    expect((new GatesUnseenPages)->banner())->toBeNull();
});
