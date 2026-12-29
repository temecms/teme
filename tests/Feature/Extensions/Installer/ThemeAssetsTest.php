<?php

declare(strict_types=1);

use Tests\Fixtures\Deployment\ImageFiles;

/*
 * How nginx serves an installed theme's files, read as data: the suite
 * starts no nginx.
 */

/** @return array<string, string> each location's body by what it matches */
function themeLocations(): array
{
    return array_column(ImageFiles::locations('docker/nginx/site-opts.d/http.conf.template'), 'body', 'match');
}

it('serves the image’s own theme files first, then the current release’s, and never PHP from either', function (): void {
    $locations = themeLocations();

    expect($locations['^~ /themes/'])->toContain('location ~ \.php$ { return 404; }')
        ->and($locations['^~ /themes/'])->toContain('try_files $uri @teme_extension_themes;')
        ->and($locations['@teme_extension_themes'])->toContain('root /var/teme/extensions/current/public;');
});

it('caches a theme’s hashed files for a year, the image’s own and an installed theme’s, and no other file of a theme (issue 1721)', function (): void {
    $locations = themeLocations();
    $yearly = 'add_header Cache-Control "public, max-age=31536000, immutable";';
    preg_match('/location ~ (\S+build\S+) \{(.*?)\}/s', $locations['^~ /themes/'], $hashed);

    expect($hashed[2])->toContain($yearly)->toContain('try_files $uri @teme_extension_assets;')
        ->and($locations['@teme_extension_assets'])->toContain($yearly)->toContain('root /var/teme/extensions/current/public;')->toContain('try_files $uri =404;')
        ->and($locations['@teme_extension_themes'])->not->toContain('immutable')
        ->and(preg_match("#{$hashed[1]}#", '/themes/default/build/assets/theme-9a8b7c6d.css'))->toBe(1)
        ->and(preg_match("#{$hashed[1]}#", '/themes/default/build/manifest.json'))->toBe(0)
        ->and(preg_match("#{$hashed[1]}#", '/themes/default/screenshot.png'))->toBe(0);
});

it('refuses under /themes/ the files the image refuses everywhere, as no rule outside the block is read there', function (): void {
    $block = preg_replace('/\s+/', ' ', themeLocations()['^~ /themes/']);

    foreach (ImageFiles::locations('docker/nginx/server-opts.d/security.conf') as $location) {
        if (str_contains($location['body'], 'deny all;')) {
            expect($block)->toContain("location {$location['match']} { deny all; }");
        }
    }
});

it('follows no link from a theme’s files to a file the installer doesn’t own', function (string $location): void {
    expect(themeLocations()[$location])->toContain('disable_symlinks if_not_owner from=/var/teme/extensions/current/public;');
})->with(['@teme_extension_themes', '@teme_extension_assets']);

it('hands an address under /themes/ that is no theme’s file to the site, which may have a page there', function (): void {
    expect(themeLocations()['@teme_extension_themes'])->toContain('try_files $uri @teme_app;')
        ->and(themeLocations()['@teme_extension_themes'])->not->toContain('=404');
});
