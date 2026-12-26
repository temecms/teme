<?php

declare(strict_types=1);

use App\Domain\Api\ApiPaths;
use App\Domain\Api\ProblemCode;
use App\Http\Api\V1\ItemsController;
use App\Http\Api\V1\TermsController;
use Illuminate\Support\Facades\Artisan;
use Tests\Fixtures\Guides\DeveloperGuide;
use Tests\Fixtures\Guides\GuideFile;

/*
 * The shape of every page of the developer handbook, and that no page makes
 * a claim it can't back: a missing file, a command that isn't registered, a
 * class or hook that isn't in the code, or an example block that isn't in
 * its named file.
 */

it('has every page the guide names and no other', function (): void {
    expect(DeveloperGuide::foundPages())->toEqualCanonicalizing(DeveloperGuide::PAGES);
});

it('lists every handbook page in the README in guide order', function (): void {
    preg_match_all('/\]\(([^)#]+\.md)(?:#[^)]*)?\)/', DeveloperGuide::page('README.md')->body(), $found);

    $listed = [];

    foreach ($found[1] as $target) {
        if (str_contains($target, '..')) {
            continue;
        }

        $listed[] = $target;
    }

    expect($listed)->toBe(array_values(array_filter(
        DeveloperGuide::PAGES,
        fn (string $name): bool => $name !== 'README.md',
    )));
});

it('opens with front matter for title, type, audience, summary and rests_on', function (GuideFile $page): void {
    $front = $page->frontMatter();

    expect($front)->toHaveKeys(['title', 'type', 'audience', 'summary', 'rests_on'])
        ->and(DeveloperGuide::TYPES)->toContain($front['type'])
        ->and(DeveloperGuide::AUDIENCES)->toContain($front['audience'])
        ->and($front['summary'])->toBeString()->not->toBe('')
        ->and($front['rests_on'])->toBeArray()->not->toBeEmpty()
        ->and($page->headingsAt(1))->toBe([$front['title']]);

    if ($front['type'] === 'stub') {
        expect($front)->toHaveKey('lands_with')
            ->and($front['lands_with'])->toBeString()->not->toBe('');
    }
})->with(DeveloperGuide::allPages());

it('names no branch, plan or idea, in its text or what it rests on', function (GuideFile $page): void {
    preg_match_all('#docs/(?:plans|proposals)/|\bI-\d{2,5}\b|`(?!main`)[^`\n]+/[^`\n]+` branch#', $page->text(), $found);

    expect($found[0])->toBe([]);
})->with(DeveloperGuide::allPages());

it('rests only on folders and files that exist', function (GuideFile $page): void {
    $missing = [];

    foreach ($page->frontMatter()['rests_on'] as $path) {
        if (! is_string($path) || (! is_file(GuideFile::root().'/'.$path) && ! is_dir(GuideFile::root().'/'.$path))) {
            $missing[] = $path;
        }
    }

    expect($missing)->toBe([]);
})->with(DeveloperGuide::allPages());

it('links only to files and headings that exist', function (GuideFile $page): void {
    $problems = [];

    foreach ($page->links() as $link) {
        $to = $page->resolve($link['target']);

        if ($to === null) {
            continue;
        }

        $file = GuideFile::root().'/'.$to['path'];

        if (! is_file($file) && ! is_dir($file)) {
            $problems[] = "{$link['target']} leads to {$to['path']}, which isn't there.";

            continue;
        }

        if ($to['anchor'] !== '' && is_file($file) && ! in_array($to['anchor'], (new GuideFile($to['path']))->anchors(), true)) {
            $problems[] = "{$link['target']} leads to a heading that {$to['path']} doesn't have.";
        }
    }

    expect($problems)->toBe([]);
})->with(DeveloperGuide::allPages());

it('names only commands that exist, with options they take', function (GuideFile $page): void {
    $registered = Artisan::all();
    $problems = [];

    foreach (DeveloperGuide::commands($page) as $command) {
        if (! isset($registered[$command['name']])) {
            $problems[] = "{$command['name']} isn't a command.";

            continue;
        }

        $registered[$command['name']]->mergeApplicationDefinition();

        foreach ($command['options'] as $option) {
            if (! $registered[$command['name']]->getDefinition()->hasOption($option)) {
                $problems[] = "{$command['name']} takes no --{$option}.";
            }
        }
    }

    expect($problems)->toBe([]);
})->with(DeveloperGuide::allPages());

it('names only classes and hooks that exist in the code', function (GuideFile $page): void {
    $problems = [];
    $known = array_values(array_unique([
        ...DeveloperGuide::hookBasenames(),
        ...DeveloperGuide::contractBasenames(),
        ...DeveloperGuide::kitNames(),
    ]));

    foreach (DeveloperGuide::codeNames($page) as $name) {
        if (str_contains($name, '\\')) {
            if (! class_exists($name) && ! interface_exists($name) && ! enum_exists($name)) {
                $problems[] = "{$name} isn't a class, interface or enum.";
            }

            continue;
        }

        if (! in_array($name, $known, true)) {
            $problems[] = "{$name} isn't a known hook or contracts class.";
        }
    }

    expect($problems)->toBe([]);
})->with(DeveloperGuide::allPages());

it('names only schema keys on the manifest page', function (): void {
    $page = DeveloperGuide::page('concepts/manifest.md');
    $keys = DeveloperGuide::schemaKeys();
    $problems = [];

    foreach ($page->codeSpans() as $span) {
        if (preg_match('/^[a-z][a-zA-Z0-9]*$/', $span) !== 1) {
            continue;
        }

        if (! in_array($span, $keys, true)) {
            $problems[] = "{$span} isn't a plugin or theme manifest key.";
        }
    }

    expect($problems)->toBe([]);
});

it('puts every plugin manifest key a plugin guide example names where the plugin schema keeps it', function (GuideFile $page): void {
    $schema = json_decode((string) file_get_contents(GuideFile::root().'/packages/teme-contracts/schema/teme-plugin.schema.json'), true, flags: JSON_THROW_ON_ERROR);
    $themeSchema = json_decode((string) file_get_contents(GuideFile::root().'/packages/teme-contracts/schema/teme-theme.schema.json'), true, flags: JSON_THROW_ON_ERROR);
    $problems = [];

    foreach ($page->fences() as $fence) {
        if ($fence['lang'] !== 'json') {
            continue;
        }

        // A fence that opens with a comment naming its file is checked against that file's schema; a theme's example in a plugin guide says so.
        $names = preg_match('~\A\s*//\s*(\S+)\n~', $fence['body'], $first) === 1 ? $first[1] : null;
        $body = trim((string) preg_replace('~\A\s*//[^\n]*\n~', '', $fence['body']));
        $example = json_decode($body, true);

        if (! is_array($example)) {
            $example = json_decode('{'.rtrim($body, ", \n").'}', true);
        }

        if (! is_array($example) || array_is_list($example)) {
            continue;
        }

        $checked = str_ends_with((string) $names, 'teme-theme.json') ? $themeSchema : $schema;
        $top = array_keys($checked['properties']);
        $contributes = array_keys($checked['properties']['contributes']['properties'] ?? []);

        foreach ($example as $key => $value) {
            if ($key === 'contributes' && is_array($value) && $contributes !== []) {
                foreach (array_keys($value) as $name) {
                    if (! in_array((string) $name, $contributes, true)) {
                        $problems[] = "contributes.{$name} isn't a key of contributes in the schema.";
                    }
                }

                continue;
            }

            if (! in_array((string) $key, $top, true)) {
                $problems[] = "{$key} isn't a key at the top of the manifest; in the schema it is under contributes, or it isn't one.";
            }
        }
    }

    expect($problems)->toBe([]);
})->with(array_filter(DeveloperGuide::allPages(), fn (string $name): bool => str_starts_with($name, 'plugins/'), ARRAY_FILTER_USE_KEY));

it('keeps every long code block in the file its first line names', function (GuideFile $page): void {
    $problems = [];

    foreach ($page->fences() as $fence) {
        $body = rtrim($fence['body'], "\n");
        $lines = $body === '' ? [] : explode("\n", $body);

        if (count($lines) <= 3) {
            continue;
        }

        $first = $lines[0];

        if (preg_match('#^//\s+(docs/guides/developers/examples/.+)$#', $first, $found) !== 1
            && preg_match('~^#\s+(docs/guides/developers/examples/.+)$~', $first, $found) !== 1) {
            $problems[] = 'A code block over three lines does not name its file.';

            continue;
        }

        $path = GuideFile::root().'/'.$found[1];

        if (! is_file($path)) {
            $problems[] = "{$found[1]} isn't there.";

            continue;
        }

        $file = str_replace("\r\n", "\n", (string) file_get_contents($path));
        $snippet = implode("\n", array_slice($lines, 1));

        if (! str_contains($file, $snippet)) {
            $problems[] = "The block for {$found[1]} is not in that file.";
        }
    }

    expect($problems)->toBe([]);
})->with(DeveloperGuide::allPages());

it('carries no internal labels in what a reader sees', function (GuideFile $page): void {
    preg_match_all('/\b[IB]-\d+\b|\bD\d+\b|\b[Ss]lice \d|\b[Ss]tudy [A-Z]\b/', $page->body(), $found);

    expect($found[0])->toBe([]);
})->with(DeveloperGuide::allPages());

it('has no pictures, which would go stale where nothing could notice', function (GuideFile $page): void {
    expect($page->text())->not->toContain('![');
})->with(DeveloperGuide::allPages());

it('names the No inserted content field by ID on the insertions page, and the contracts from 1.0.0', function (): void {
    $page = DeveloperGuide::page('plugins/insertions.md')->text();

    expect($page)->toContain('01K5Z0F1ED00000000000000XF')
        ->and($page)->toContain('insertions_off')
        ->and($page)->toContain('from Teme 1.0.0')
        ->and($page)->not->toContain('from Teme 0.8.0');
});

it('tells no reader that something lands later', function (GuideFile $page): void {
    preg_match_all('/\blands\b|until then|join\/v1/i', $page->prose(), $found);

    expect($found[0])->toBe([])
        ->and($page->frontMatter()['type'] ?? null)->not->toBe('stub');
})->with(DeveloperGuide::allPages());

it('knows the testing kit’s classes as it knows the contracts, and nothing made up', function (): void {
    expect(DeveloperGuide::contractBasenames())->toContain('TemeTestCase', 'InteractsWithTeme', 'FakeOutbound')
        ->not->toContain('TemeTestKase');
});

it('lists the contracts reference among the generated pages', function (): void {
    expect(DeveloperGuide::page('README.md')->body())->toContain('| [Contracts](../../reference/contracts.md) |');
});

it('names every component of the kit on the kit page, and none the kit hasn’t', function (): void {
    $page = DeveloperGuide::page('plugins/kit.md');
    preg_match_all('/^\| ((?:`[A-Za-z]+`(?:, )?)+) \|/m', (string) strstr($page->body(), '## Your data and actions', true), $rows);
    $named = array_map(fn (string $name): string => trim($name, ' `'), explode(',', implode(',', $rows[1])));

    expect([...$named, 'usePluginPage'])->toEqualCanonicalizing(DeveloperGuide::kitNames())
        ->and($page->body())->toContain('`usePluginPage()`');
});

it('names every filter and every error of the read API on its page', function (): void {
    $page = DeveloperGuide::page('outside/read-api.md')->body();

    foreach ([...ItemsController::PARAMETERS['index'], ...TermsController::PARAMETERS] as $filter) {
        expect($page)->toContain("`{$filter}`");
    }

    foreach (ProblemCode::cases() as $code) {
        // Two say only that something went wrong, which a reader needs no table for.
        if (! in_array($code, [ProblemCode::ServerError, ProblemCode::HttpError], true)) {
            expect($page)->toContain("`{$code->value}`");
        }
    }

    expect($page)->toContain(ApiPaths::PER_MINUTE.' times a minute');
});
