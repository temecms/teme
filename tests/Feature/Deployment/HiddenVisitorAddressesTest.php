<?php

declare(strict_types=1);

use App\Domain\Deployment\Health\Checks\TrustedProxyList;
use App\Domain\Deployment\Health\HiddenVisitorAddresses;
use App\Domain\Deployment\Health\Severity;
use App\Domain\Status\Checks\VisitorAddressesHidden;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Deployment\Edge;

uses(RefreshDatabase::class);

const HIDDEN_MESSAGE = "Visitors' addresses are hidden behind a proxy. Add TRUSTED_PROXIES=private,cloudflare in your host's environment (on Dokploy: the service's Environment tab), then redeploy.";

beforeEach(function (): void {
    Cache::flush();
    Edge::probe();
});

afterEach(function (): void {
    Request::setTrustedHosts([]);
});

it('notes a forwarded address from a proxy it does not trust, and names the line to add', function (): void {
    Edge::trustProxies(null);

    expect(app(HiddenVisitorAddresses::class)->seen())->toBeFalse()
        ->and(app(VisitorAddressesHidden::class)->banner())->toBeNull();

    $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get('http://example.com/_teme/edge-probe')->assertOk();

    expect(app(HiddenVisitorAddresses::class)->seen())->toBeTrue()
        ->and(app(VisitorAddressesHidden::class)->banner()?->message)->toBe(HIDDEN_MESSAGE)
        ->and(app(VisitorAddressesHidden::class)->banner()?->level)->toBe('warning');

    $findings = app(TrustedProxyList::class)->examine();

    expect(end($findings)->severity)->toBe(Severity::Warning)
        ->and(end($findings)->message)->toBe(HIDDEN_MESSAGE);
});

it('notes a Cloudflare header from a private proxy that is not trusted', function (): void {
    Edge::trustProxies(null);

    $this->withServerVariables(['REMOTE_ADDR' => Edge::TRAEFIK, 'HTTP_CF_CONNECTING_IP' => Edge::READER])->get('http://example.com/_teme/edge-probe');

    expect(app(HiddenVisitorAddresses::class)->seen())->toBeTrue();
});

it('notes nothing when the proxy is trusted', function (): void {
    Edge::trustProxies('private');

    $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get('http://example.com/_teme/edge-probe')->assertOk();

    expect(app(HiddenVisitorAddresses::class)->seen())->toBeFalse();
});

it('notes nothing for a public address sending the header, nor for a request without it', function (): void {
    Edge::trustProxies(null);

    $this->withServerVariables(['REMOTE_ADDR' => Edge::READER, 'HTTP_X_FORWARDED_FOR' => '10.1.2.3'])->get('http://example.com/_teme/edge-probe');
    $this->withServerVariables(['REMOTE_ADDR' => Edge::TRAEFIK])->get('http://example.com/_teme/edge-probe');

    expect(app(HiddenVisitorAddresses::class)->seen())->toBeFalse();
});

it('stops counting once TRUSTED_PROXIES is changed', function (): void {
    Edge::trustProxies(null);
    $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get('http://example.com/_teme/edge-probe');

    expect(app(HiddenVisitorAddresses::class)->seen())->toBeTrue();

    Edge::trustProxies('private,cloudflare');

    expect(app(HiddenVisitorAddresses::class)->seen())->toBeFalse();
});

it('says it again at once when TRUSTED_PROXIES is changed to another that is wrong (issue 1579)', function (): void {
    Edge::trustProxies(null);
    $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get('http://example.com/_teme/edge-probe');

    Edge::trustProxies('203.0.113.7');
    $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get('http://example.com/_teme/edge-probe');

    expect(app(HiddenVisitorAddresses::class)->seen())->toBeTrue();
});

it('says so when the address it takes is Cloudflare’s own, and which of the two settings to change (issue 2066)', function (?string $trusted, string $chain, ?string $words): void {
    Edge::trustProxies($trusted);

    $this->withServerVariables([...Edge::viaTraefik($chain), 'HTTP_CF_CONNECTING_IP' => Edge::READER])->get('http://example.com/_teme/edge-probe')->assertOk();

    $message = app(VisitorAddressesHidden::class)->banner()?->message;

    $words === null ? expect($message)->toBeNull() : expect($message)->toContain($words);
})->with([
    'the proxy in front replaced the chain' => ['private,cloudflare', Edge::CLOUDFLARE, 'TRUSTED_PROXIES is right as it is'],
    'Cloudflare is not trusted' => ['private', Edge::READER.', '.Edge::CLOUDFLARE, 'Add TRUSTED_PROXIES=private,cloudflare'],
    'both are right' => ['private,cloudflare', Edge::READER.', '.Edge::CLOUDFLARE, null],
]);

it('says it on the first-run page and on Status, and not before it is seen', function (): void {
    $this->seed(RoleSeeder::class);
    Edge::trustProxies(null);

    $this->get(route('first-run.show'))->assertInertia(fn (Assert $page) => $page->component('auth/set-up')->where('hiddenAddresses', null));

    $this->withServerVariables(Edge::viaTraefik(Edge::READER))->get(route('first-run.show'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/set-up')->where('hiddenAddresses', HIDDEN_MESSAGE));

    // Status shows banners to people who may fix it, not to an editor.
    $admin = User::factory()->create()->assignRole('administrator');
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
        ->where('siteStatus', fn ($rows): bool => collect($rows)->contains(fn ($row): bool => $row['message'] === HIDDEN_MESSAGE)));
    $this->actingAs($editor)->get('/admin')->assertInertia(fn (Assert $page) => $page
        ->where('siteStatus', fn ($rows): bool => ! collect($rows)->contains(fn ($row): bool => $row['message'] === HIDDEN_MESSAGE)));
});
