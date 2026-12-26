<?php

/**
 * `teme:theme:check {code?}`: the preflight check for a theme, the active one
 * by default. It lists every manifest error, finds the built assets and
 * measures each file compressed, and warns past the budgets (study Q §4:
 * 15 KB of CSS, 20 KB of JavaScript). Going over either budget is a warning
 * that never blocks. It refuses an inline script in the theme's views. It
 * draws the home page and a published item's page with the theme, as the
 * public site does, and refuses a page with no `<h1>` or more than one. It
 * fails when there are errors.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Languages\PageLanguage;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Site\PathResolver;
use App\Domain\Site\ReaderKeys;
use App\Domain\Themes\ActiveTheme;
use App\Domain\Themes\ComponentOverrides;
use App\Domain\Themes\Theme;
use App\Domain\Themes\ThemeH1Check;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Themes\ThemeScripts;
use App\Domain\Updates\TemeVersion;
use App\Http\Site\PublicPage;
use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class CheckTheme extends Command
{
    /** Compressed bytes of CSS a page may load before a warning. */
    private const int CSS_BUDGET = 15 * 1024;

    /** Compressed bytes of JavaScript a page may load before a warning (issue 374). */
    private const int JS_BUDGET = 20 * 1024;

    /**
     * What a theme's own code contains when it does a block's work, by block: every sign must be there.
     *
     * @var array<string, list<string>>
     */
    private const array BLOCK_SIGNS = [
        'menu-toggle' => ['aria-expanded', 'Escape'],
        'search-overlay' => ['_teme/suggest'],
        'scheme-switch' => ['data-scheme', 'localStorage'],
        'load-more' => ['format=json'],
        'share' => ['navigator.share'],
    ];

    /** @var string */
    protected $signature = 'teme:theme:check {code? : The theme\'s code; the active theme by default} {--json : Print the report as JSON}';

    /** @var string */
    protected $description = 'Check a theme\'s manifest and built assets before it is used';

    public function handle(ThemeRegistry $themes, ActiveTheme $active): int
    {
        $code = (string) ($this->argument('code') ?? $active->chosen());
        $theme = $themes->find($code);
        $report = $theme === null
            ? ['code' => $code, 'errors' => ["No theme has the code \"{$code}\"."], 'warnings' => [], 'files' => [], 'css' => 0, 'js' => 0, 'headingsRan' => false]
            : $this->check($theme);

        $this->option('json')
            ? $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            : $this->show($report);

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{code: string, errors: list<string>, warnings: list<string>, files: list<array{file: string, bytes: int}>, css: int, js: int, headingsRan: bool}
     */
    private function check(Theme $theme): array
    {
        // Inline script stops working once the public site's policy is enforced (I-3375).
        $errors = [...$theme->errors, ...ThemeScripts::refusals($theme->path)];
        $warnings = [];
        $files = [];
        $headings = app(ThemeH1Check::class)->run($theme, $this->draw(...));
        $errors = [...$errors, ...$headings['errors']];
        $warnings = $headings['warnings'];
        $headingsRan = $headings['ran'];
        $manifest = $theme->manifest;
        $built = $manifest?->assetsManifest() ?? '';
        $entries = $manifest?->assetEntries() ?? [];

        if ($built !== '' && $entries !== []) {
            $path = $theme->path.'/'.$built;
            $chunks = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

            if (! is_array($chunks)) {
                $errors[] = "The theme's built assets are missing: {$built} does not exist. Run its build.";
            } else {
                foreach ($entries as $entry) {
                    $chunk = $chunks[$entry] ?? null;

                    if (! is_array($chunk) || ! is_string($chunk['file'] ?? null)) {
                        $errors[] = "The entry {$entry} is not in {$built}.";

                        continue;
                    }

                    foreach ([$chunk['file'], ...array_filter((array) ($chunk['css'] ?? []), 'is_string')] as $file) {
                        $bytes = $this->compressed(dirname($path).'/'.$file);

                        $bytes === null
                            ? $errors[] = "The built file {$file} is missing."
                            : $files[$file] = ['file' => $file, 'bytes' => $bytes];
                    }
                }
            }
        }

        // A note, not a failure: plugins place content between a list's items only where the theme asks (docs/plans/plugin-sockets-2.md, B2).
        if (! self::drawsBetweenItems($theme->path)) {
            $warnings[] = __('Lists don’t call x-teme::between-items, so plugins can’t place content between items.');
        }

        $names = TemeVersion::namesTeme($manifest?->requiresTeme() ?? '');
        $warnings = [...$warnings, ...($names === null ? [] : [$names]), ...$this->overrideWarnings($theme), ...self::blockHints($theme->path)];

        $css = array_sum(array_map(fn (array $file): int => str_ends_with($file['file'], '.css') ? $file['bytes'] : 0, $files));
        $js = array_sum(array_map(fn (array $file): int => str_ends_with($file['file'], '.js') ? $file['bytes'] : 0, $files));

        if ($css > self::CSS_BUDGET) {
            $warnings[] = sprintf('CSS is %.1f KB compressed, over the %d KB budget.', $css / 1024, self::CSS_BUDGET / 1024);
        }

        if ($js > self::JS_BUDGET) {
            $warnings[] = sprintf('JavaScript is %.1f KB compressed, over the %d KB budget.', $js / 1024, self::JS_BUDGET / 1024);
        }

        return [
            'code' => $theme->code,
            'errors' => $errors,
            'warnings' => $warnings,
            'files' => array_values($files),
            'css' => $css,
            'js' => $js,
            'headingsRan' => $headingsRan,
        ];
    }

    /**
     * Warnings about the theme's overrides of core's components: one for each
     * declared override written against an older contract than core's, and one
     * for each of core's components whose view the theme ships without
     * declaring it. Returns [] when there are none.
     *
     * @return list<string>
     */
    private function overrideWarnings(Theme $theme): array
    {
        $declared = $theme->manifest?->overrides() ?? [];
        $warnings = [];

        foreach ($declared as $name => $contract) {
            if (! array_key_exists($name, ComponentOverrides::CLASSES)) {
                continue;
            }

            $core = app(ComponentOverrides::class)->contractOf($name);

            if ($contract < $core) {
                $warnings[] = __('The override of :name is written against contract :theirs, and core is at contract :core. Check it against the components guide, then declare contract :core.', ['name' => $name, 'theirs' => $contract, 'core' => $core]);
            }
        }

        foreach (array_keys(ComponentOverrides::CLASSES) as $name) {
            if (is_file($theme->path.'/views/components/'.$name.'.blade.php') && ! array_key_exists($name, $declared)) {
                $warnings[] = __('views/components/:name.blade.php isn’t declared under overrides, so core’s :name is drawn instead.', ['name' => $name]);
            }
        }

        return $warnings;
    }

    /**
     * The HTML the public site answers at an address, drawn through the
     * template its address resolves to, as PublicController does.
     */
    private function draw(string $path): string
    {
        $request = Request::create($path, 'GET');
        PublicPage::start($request);

        $answer = PathResolver::resolve($request->getPathInfo(), '', ReaderKeys::from($request));

        if ($answer['kind'] !== 'view' || ! isset($answer['intent'], $answer['model'])) {
            throw new RuntimeException(__('the address answers with :kind, not a page', ['kind' => $answer['kind']]));
        }

        app(PageLanguage::class)->use(app(SiteLanguages::class)->of($answer['language'] ?? null));

        return (string) PublicPage::render($answer['intent'], $answer['model'], 200, $answer['pageNumber'] ?? 1)->getContent();
    }

    /**
     * Hints, never refusals: one for each of core's theme blocks (menu toggle, search overlay,
     * scheme switch, load more, share) whose work the theme's own scripts or views do and which
     * none of its views draws. Returns [] when there are none.
     *
     * @return list<string>
     */
    private static function blockHints(string $path): array
    {
        $views = self::viewFiles("{$path}/views");
        $drawn = implode("\n", array_map(fn (string $file): string => (string) file_get_contents($file), $views));
        $own = '';

        foreach (self::sourceFiles($path) as $file) {
            // An override's own markup is the theme drawing the block, not reimplementing it.
            if (! str_contains($file, '/views/components/')) {
                $own .= "\n".file_get_contents($file);
            }
        }

        $hints = [];

        foreach (self::BLOCK_SIGNS as $block => $signs) {
            $does = array_all($signs, fn (string $sign): bool => str_contains($own, $sign));

            if ($does && ! str_contains($drawn, "x-teme::{$block}")) {
                $hints[] = __('The theme seems to do the work of <x-teme:::block> itself. Core’s block is accessible, works with no script and keeps its script under the page policy; see the theme blocks guide.', ['block' => $block]);
            }
        }

        return $hints;
    }

    /**
     * The theme's own scripts and views, without installed packages and files too large to be hand-written.
     *
     * @return list<string>
     */
    private static function sourceFiles(string $path): array
    {
        if (! is_dir($path)) {
            return [];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            fn (SplFileInfo $file): bool => ! in_array($file->getFilename(), ['node_modules', 'vendor'], true),
        ));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getSize() < 512 * 1024 && preg_match('/\.(js|mjs|ts|tsx|jsx|vue|blade\.php)$/', $file->getFilename()) === 1) {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }

        return $files;
    }

    /**
     * Whether any of the theme's views call x-teme::between-items, including
     * skin folders a root template only includes; true when it has no views.
     */
    private static function drawsBetweenItems(string $path): bool
    {
        $views = self::viewFiles("{$path}/views");

        return $views === [] || array_any($views, fn (string $file): bool => str_contains((string) file_get_contents($file), 'x-teme::between-items'));
    }

    /**
     * Every Blade view under the theme's views folder.
     *
     * @return list<string>
     */
    private static function viewFiles(string $views): array
    {
        if (! is_dir($views)) {
            return [];
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * The file's size compressed with gzip at level 9, or null when it isn't there.
     */
    private function compressed(string $path): ?int
    {
        if (! is_file($path)) {
            return null;
        }

        return strlen((string) gzencode((string) file_get_contents($path), 9));
    }

    /**
     * @param  array{code: string, errors: list<string>, warnings: list<string>, files: list<array{file: string, bytes: int}>, css: int, js: int, headingsRan: bool}  $report
     */
    private function show(array $report): void
    {
        $this->components->twoColumnDetail('Theme', $report['code']);

        foreach ($report['errors'] as $error) {
            $this->components->error($error);
        }

        if ($report['files'] !== []) {
            $this->table(['Built file', 'Compressed'], array_map(fn (array $file): array => [$file['file'], sprintf('%.1f KB', $file['bytes'] / 1024)], $report['files']));
        }

        $this->components->twoColumnDetail('CSS', sprintf('%.1f KB of %d KB', $report['css'] / 1024, self::CSS_BUDGET / 1024));
        $this->components->twoColumnDetail('JavaScript', sprintf('%.1f KB of %d KB', $report['js'] / 1024, self::JS_BUDGET / 1024));

        foreach ($report['warnings'] as $warning) {
            $this->components->warn($warning);
        }

        if ($report['errors'] !== []) {
            $this->components->error(sprintf('The theme has %d %s.', count($report['errors']), count($report['errors']) === 1 ? 'error' : 'errors'));

            return;
        }

        // When the heading check could not run, its warn line is enough (issue 686).
        if ($report['headingsRan']) {
            $this->components->info('The theme passes.');
        }
    }
}
