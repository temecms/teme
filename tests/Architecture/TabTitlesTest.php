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

/**
 * The pages whose tab may name something other than words of the admin's
 * own, each with why that is the screen's name and not a bare thing's.
 *
 * @var array<string, string>
 */
const TAB_TITLES_NAMED_BY_DATA = [
    'pages/content/index.tsx' => 'a type\'s list: its plural is the screen\'s own name, as the menu reads',
    'pages/terms/index.tsx' => 'a taxonomy\'s list: its plural is the screen\'s own name, as the menu reads',
    'pages/plugins/area.tsx' => 'a plugin\'s page: its label and its area\'s label are the screen\'s own names, as the menu reads',
    'pages/plugins/record.tsx' => 'a plugin\'s record: its tab goes through "Edit: :title", checked below',
];

/** The expression between a JSX attribute's braces, from the opening brace on. */
function tabTitlesBraced(string $source, int $open): string
{
    $depth = 0;

    for ($at = $open, $length = strlen($source); $at < $length; $at++) {
        $depth += match ($source[$at]) {
            '{' => 1,
            '}' => -1,
            default => 0,
        };

        if ($depth === 0) {
            return trim(substr($source, $open + 1, $at - $open - 1));
        }
    }

    return '';
}

/**
 * The tab title's alternatives: the expression, read through a local
 * constant of the same name, split at its top-level ternaries, conditions
 * left out. Each is a string of code.
 *
 * @return list<string>
 */
function tabTitlesAlternatives(string $source, string $expression): array
{
    if (preg_match('/^[A-Za-z_]\w*$/', $expression) === 1 && preg_match('/const\s+'.$expression.'\s*=\s*([\s\S]*?);\n/', $source, $declared) === 1) {
        $expression = trim($declared[1]);
    }

    // Calls, groups and template literals hide their own ? and : from the split.
    $masked = '';
    $depth = 0;
    $quoted = null;

    foreach (str_split($expression) as $character) {
        if ($quoted !== null) {
            $quoted = $character === $quoted ? null : $quoted;
            $masked .= '_';

            continue;
        }

        if (in_array($character, ['\'', '"', '`'], true)) {
            $quoted = $character;
            $masked .= '_';

            continue;
        }

        $depth += match ($character) {
            '(', '{', '[' => 1,
            ')', '}', ']' => -1,
            default => 0,
        };
        $masked .= $depth > 0 && ! in_array($character, ['(', '{', '['], true) ? '_' : $character;
    }

    $parts = preg_split('/([?:])/', $masked, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE) ?: [];
    $alternatives = [];

    for ($index = 0, $count = count($parts); $index < $count; $index += 2) {
        $next = $parts[$index + 1][0] ?? null;

        if ($next === '?') {
            continue;
        }

        $offset = $parts[$index][1];
        $end = isset($parts[$index + 1]) ? $parts[$index + 1][1] : strlen($expression);
        $alternatives[] = trim(substr($expression, $offset, $end - $offset));
    }

    return $alternatives;
}

it('names a thing in a tab with its kind, never by its bare name', function (): void {
    $bare = [];

    foreach (uiTsxFiles() as $page) {
        if (! str_starts_with($page, 'pages/') || array_key_exists($page, TAB_TITLES_NAMED_BY_DATA)) {
            continue;
        }

        $source = uiComponent($page);

        if (preg_match_all('/<Head\s+title=\{/', $source, $found, PREG_OFFSET_CAPTURE) === 0) {
            continue;
        }

        foreach ($found[0] as [$match, $offset]) {
            $expression = tabTitlesBraced($source, $offset + strlen($match) - 1);

            foreach (tabTitlesAlternatives($source, $expression) as $alternative) {
                if (! str_contains($alternative, '__(')) {
                    $bare[] = "{$page}: {$alternative}";
                }
            }
        }
    }

    expect($bare)->toBe([]);
});

it('names a plugin record in its tab through "Edit: :title"', function (): void {
    expect(uiComponent('pages/plugins/record.tsx'))->toContain("__('Edit: :title'");
});
