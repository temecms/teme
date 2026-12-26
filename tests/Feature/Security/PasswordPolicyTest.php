<?php

declare(strict_types=1);

use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Site\SiteCopy;
use App\Domain\Users\Security\BreachedPasswordVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 */
function securitySettings(array $overrides): void
{
    SettingsGroupRecord::query()->updateOrCreate(['group_key' => 'security'], ['overrides' => $overrides, 'version' => 1]);
    Cache::memo()->forget(SettingsRepository::cacheKey('security'));
}

function passwordPasses(string $password): bool
{
    return Validator::make(['password' => $password], ['password' => [Password::defaults()]])->passes();
}

function pwnedRangeFor(string $password, int $count): string
{
    return substr(strtoupper(sha1($password)), 5).':'.$count."\r\n0018A45C4D1DEF81644B54AB7F969B88D65:1";
}

it('takes the minimum length from the security settings', function (): void {
    securitySettings(['password_check_breached' => false]);

    expect(passwordPasses(str_repeat('x', 14).'y'))->toBeTrue();

    securitySettings(['password_check_breached' => false, 'password_min_length' => 20]);

    expect(passwordPasses(str_repeat('x', 14).'y'))->toBeFalse()
        ->and(passwordPasses(str_repeat('x', 19).'y'))->toBeTrue();
});

it('allows up to 256 characters and no more', function (): void {
    securitySettings(['password_check_breached' => false]);

    expect(passwordPasses(str_repeat('ab', 128)))->toBeTrue()
        ->and(passwordPasses(str_repeat('ab', 128).'c'))->toBeFalse();
});

it('refuses a password found in breaches, sending only the first five hash characters', function (): void {
    $password = 'a-perfectly-long-but-leaked-passphrase';
    $prefix = substr(strtoupper(sha1($password)), 0, 5);

    Http::fake(['api.pwnedpasswords.com/*' => Http::response(pwnedRangeFor($password, 42))]);

    expect(passwordPasses($password))->toBeFalse();

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === "https://api.pwnedpasswords.com/range/{$prefix}"
        && $request->hasHeader('Add-Padding', 'true'));
});

it('accepts the password and logs a warning when the check times out', function (): void {
    Log::spy();
    Http::fake(fn () => throw new ConnectionException('Operation timed out after 3000 milliseconds'));

    expect(passwordPasses('a-perfectly-long-passphrase-here'))->toBeTrue();

    Log::shouldHaveReceived('warning')->once();
});

it('accepts the password and logs a warning when the service answers with an error', function (): void {
    Log::spy();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 503)]);

    expect(passwordPasses('a-perfectly-long-passphrase-here'))->toBeTrue();

    Log::shouldHaveReceived('warning')->once();
});

it('makes no request when the check is switched off', function (): void {
    securitySettings(['password_check_breached' => false]);

    expect(passwordPasses('a-perfectly-long-passphrase-here'))->toBeTrue();

    Http::assertNothingSent();
});

it('refuses a password shorter than a site’s chosen length without asking the breach service', function (): void {
    Http::fake();
    securitySettings(['password_min_length' => 8]);

    expect(passwordPasses('short'))->toBeFalse();

    Http::assertNothingSent();
});

it('gives the breach service a few seconds at most, so an unreachable one cannot run the request out of time', function (): void {
    $timeouts = [];
    Http::fake(function (ClientRequest $request, array $options) use (&$timeouts): void {
        $timeouts[] = $options['timeout'] ?? null;

        throw new ConnectionException('Connection refused');
    });
    Log::spy();

    expect(passwordPasses('a-perfectly-long-passphrase-here'))->toBeTrue()
        ->and($timeouts)->toHaveCount(1)
        ->and($timeouts[0])->toBeGreaterThan(0)->toBeLessThanOrEqual(5);
});

it('takes a password of any length when the site sets none, the default since 2.0.1 (issue 1239)', function (): void {
    securitySettings(['password_check_breached' => false]);

    expect(passwordPasses('ab'))->toBeTrue();
});

it('accepts a password on a copy of a site, which asks no one whether it leaked (issue 1488)', function (): void {
    Http::fake();
    cmSettings([SiteCopy::KEY => true], SiteCopy::GROUP);

    expect((new BreachedPasswordVerifier)->verify(['value' => 'any password at all', 'threshold' => 0]))->toBeTrue();
    Http::assertNothingSent();
});
