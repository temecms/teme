<?php

/**
 * Every admin page names itself in the tab, so the title callback can put
 * the site's name after it (issue 167).
 *
 * @package Teme
 * @license MIT
 */

declare(strict_types=1);

use Tests\TestCase;

uses(TestCase::class);

it('gives every page a tab title of its own, or draws the sign-in card that sets one', function (): void {
    $pages = array_values(array_filter(uiTsxFiles(), fn (string $file): bool => str_starts_with($file, 'pages/')));

    expect($pages)->not->toBeEmpty();

    $untitled = array_values(array_filter($pages, function (string $page): bool {
        $source = uiComponent($page);

        return preg_match('/<Head\s+title=/', $source) !== 1 && ! str_contains($source, '<AuthPage');
    }));

    expect($untitled)->toBe([]);
});
