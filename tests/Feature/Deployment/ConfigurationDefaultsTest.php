<?php

declare(strict_types=1);

use Tests\Fixtures\Deployment\Environment;

it('makes the session cookie Secure and __Host- in production over https (I-380)', function (): void {
    $session = Environment::with([
        'APP_ENV' => 'production', 'APP_URL' => 'https://example.com', 'APP_NAME' => 'Teme',
        'SESSION_COOKIE' => null, 'SESSION_SECURE_COOKIE' => null,
    ], fn (): array => require config_path('session.php'));

    expect($session['secure'])->toBeTrue()
        ->and($session['cookie'])->toBe('__Host-teme-session');
});

it('treats an unset APP_ENV as production, as Laravel does', function (): void {
    $session = Environment::with([
        'APP_ENV' => null, 'APP_URL' => 'https://example.com', 'APP_NAME' => 'Teme',
        'SESSION_COOKIE' => null, 'SESSION_SECURE_COOKIE' => null,
    ], fn (): array => require config_path('session.php'));

    expect($session['secure'])->toBeTrue()
        ->and($session['cookie'])->toBe('__Host-teme-session');
});

it('keeps Laravel’s cookie over http and outside production', function (string $environment, string $url): void {
    $session = Environment::with([
        'APP_ENV' => $environment, 'APP_URL' => $url, 'APP_NAME' => 'Teme',
        'SESSION_COOKIE' => null, 'SESSION_SECURE_COOKIE' => null,
    ], fn (): array => require config_path('session.php'));

    expect($session['secure'])->toBeFalse()
        ->and($session['cookie'])->toBe('teme-session');
})->with([
    'production over http' => ['production', 'http://example.com'],
    'local over https' => ['local', 'https://teme.test'],
    'staging over https' => ['staging', 'https://staging.example.com'],
]);

it('lets an operator’s own cookie settings stand, for the start rules to judge', function (): void {
    $session = Environment::with([
        'APP_ENV' => 'production', 'APP_URL' => 'https://example.com', 'APP_NAME' => 'Teme',
        'SESSION_COOKIE' => 'site-session', 'SESSION_SECURE_COOKIE' => 'false',
    ], fn (): array => require config_path('session.php'));

    expect($session['secure'])->toBeFalse()
        ->and($session['cookie'])->toBe('site-session');
});

it('reads TRUSTED_PROXIES as null when unset, so production can tell unset from empty', function (?string $value, ?string $read): void {
    $app = Environment::with(['TRUSTED_PROXIES' => $value], fn (): array => require config_path('app.php'));

    expect($app['trusted_proxies'])->toBe($read);
})->with([
    'unset' => [null, null],
    'empty' => ['', ''],
    'named' => ['private,cloudflare', 'private,cloudflare'],
]);

it('reads off and no as no in every switch, and a word it doesn’t know as the safe answer (issue 1719)', function (string $name, string $file, string $key, bool $unknown): void {
    $read = fn (?string $value): mixed => data_get(Environment::with([$name => $value], fn (): array => require config_path($file.'.php')), $key);

    expect(array_map($read, ['off', 'no', 'false', '0']))->toBe([false, false, false, false])
        ->and(array_map($read, ['on', 'yes', 'true', '1']))->toBe([true, true, true, true])
        ->and($read('perhaps'))->toBe($unknown);
})->with([
    ['TEME_ALLOW_DATABASE_WIPE', 'teme', 'allow_database_wipe', false],
    ['TEME_FEDIVERSE_DELIVER_OUTSIDE_PRODUCTION', 'teme', 'fediverse.deliver_outside_production', false],
    ['TEME_DISALLOW_SITE_CODE', 'teme', 'disallow_site_code', true],
    ['TEME_TYPES_LOCKED', 'teme', 'types_locked', true],
    ['PAGE_CACHE_ENABLED', 'page_cache', 'enabled', false],
    ['PAGE_CACHE_WARM', 'page_cache', 'warm.enabled', false],
    ['MEDIA_BUCKET_PATH_STYLE', 'filesystems', 'disks.media-bucket.use_path_style_endpoint', false],
    ['APP_DEBUG', 'app', 'debug', false],
]);

it('sends a year of HSTS unless TEME_HSTS says otherwise', function (?string $value, string $read): void {
    $teme = Environment::with(['TEME_HSTS' => $value], fn (): array => require config_path('teme.php'));

    expect($teme['deployment']['hsts'])->toBe($read);
})->with([
    'unset' => [null, 'max-age=31536000'],
    'empty' => ['', ''],
    'its own' => ['max-age=600', 'max-age=600'],
]);
