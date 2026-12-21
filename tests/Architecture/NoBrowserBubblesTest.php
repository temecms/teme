<?php

declare(strict_types=1);

use Tests\TestCase;

uses(TestCase::class);

// Issue 508: a field's problem is Teme's line under the field, never the
// browser's own bubble. Every Inertia form is Teme's Form, which turns the
// browser's check off, and every plain form turns it off itself.

it('builds every Inertia form from Teme’s Form, which turns the browser’s check off', function (): void {
    $wrapper = uiComponent('components/form.tsx');
    $own = [];

    foreach (uiTsxFiles() as $file) {
        if ($file !== 'components/form.tsx' && preg_match("/import\\s*\\{[^}]*\\bForm\\b[^}]*\\}\\s*from\\s*'@inertiajs\\/react'/", uiComponent($file)) === 1) {
            $own[] = $file;
        }
    }

    expect($wrapper)->toContain('noValidate')
        ->and($own)->toBe([], "Import Form from '@/components/form' instead of '@inertiajs/react':\n".implode("\n", $own));
});

it('turns the browser’s check off on every plain form', function (): void {
    $checked = [];

    foreach (uiTsxFiles() as $file) {
        $source = uiComponent($file);
        preg_match_all('/<form\b/', $source, $found, PREG_OFFSET_CAPTURE);

        foreach ($found[0] as [, $offset]) {
            // The opening tag, up to its first `>` outside braces.
            $depth = 0;

            for ($end = $offset; $end < strlen($source); $end++) {
                $depth += match ($source[$end]) {
                    '{' => 1,
                    '}' => -1,
                    default => 0,
                };

                if ($source[$end] === '>' && $depth === 0) {
                    break;
                }
            }

            if (! str_contains(substr($source, $offset, $end - $offset), 'noValidate')) {
                $checked[] = $file.':'.(substr_count(substr($source, 0, $offset), "\n") + 1);
            }
        }
    }

    expect($checked)->toBe([], "Give these forms noValidate, and show each problem under its field:\n".implode("\n", $checked));
});
