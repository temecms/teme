<?php

declare(strict_types=1);

/** Removes only the test's links and empty folders, never a theme's files. */
function removeThemeTestPublic(string $public): void
{
    foreach (glob($public.'/themes/*') ?: [] as $link) {
        if (is_link($link) || (PHP_OS_FAMILY === 'Windows' && @readlink($link) !== false)) {
            PHP_OS_FAMILY === 'Windows' ? rmdir($link) : unlink($link);
        }
    }

    rmdir($public.'/themes');
    rmdir($public);
}

beforeEach(fn () => config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good'), base_path('tests/Fixtures/themes/broken')]]));

it('links each usable theme\'s public folder into public/themes, and no broken one', function (): void {
    // A per-process public folder: the parallel gate shares the real public/ (I-441).
    $public = sys_get_temp_dir().'/teme-public-'.getmypid().'-'.uniqid();
    mkdir($public);
    $this->app->usePublicPath($public);

    $this->artisan('teme:themes:link')->assertSuccessful();

    expect(is_file($public.'/themes/good/build/manifest.json'))->toBeTrue()
        ->and(file_exists($public.'/themes/broken'))->toBeFalse();

    // Only the link goes: a recursive delete could follow it into the fixture.
    if (PHP_OS_FAMILY === 'Windows') {
        rmdir($public.'/themes/good');
    } else {
        unlink($public.'/themes/good');
    }
});

it('recognises its Windows junction when linking themes twice', function (): void {
    $public = storage_path('framework/testing/theme-links-'.uniqid());
    mkdir($public.'/themes', 0777, true);
    $this->app->usePublicPath($public);
    $link = public_path('themes/good');
    $message = "The [{$link}] link has been connected to";

    try {
        $this->artisan('teme:themes:link')->expectsOutputToContain($message)->assertSuccessful();
        $this->artisan('teme:themes:link')
            ->expectsOutputToContain($message)
            ->doesntExpectOutputToContain('is a real folder or file, not a link')
            ->assertSuccessful();

        expect(realpath($link))->toBe(realpath(base_path('tests/Fixtures/themes/good/public')))
            ->and(is_file($link.'/build/manifest.json'))->toBeTrue();
    } finally {
        removeThemeTestPublic($public);
    }
})->skip(PHP_OS_FAMILY !== 'Windows', 'Windows junctions only.');

it('leaves a real theme folder and its contents alone', function (): void {
    $public = storage_path('framework/testing/theme-links-'.uniqid());
    mkdir($public.'/themes/good', 0777, true);
    $this->app->usePublicPath($public);
    $link = public_path('themes/good');
    file_put_contents($link.'/keep.txt', 'Keep this file.');

    try {
        // The console wraps a long path across lines, so what was left alone is read from the folder.
        $this->artisan('teme:themes:link')->assertSuccessful();

        expect(file_get_contents($link.'/keep.txt'))->toBe('Keep this file.')
            ->and(is_link($link))->toBeFalse()
            ->and(realpath($link))->not->toBe(realpath(base_path('tests/Fixtures/themes/good/public')));
    } finally {
        unlink($link.'/keep.txt');
        rmdir($link);
        removeThemeTestPublic($public);
    }
});
