<?php

declare(strict_types=1);

use App\Domain\Site\Insertions\Operations\AllowPluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use Teme\Contracts\Insertions\WebsiteSuggestions;

/**
 * The PHP files under these folders, relative to the repository, that name
 * this class or constant, as source text: by its short name, or in full.
 *
 * @param  list<string>  $folders
 *
 * @return list<string>
 */
function pwNaming(array $folders, string $pattern): array
{
    $root = dirname(__DIR__, 2);
    $found = [];

    foreach ($folders as $folder) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php' && preg_match($pattern, (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }
    }

    sort($found);

    return $found;
}

it('lets only the admin\'s screens allow a website for a plugin, never a plugin\'s door', function (): void {
    $allowing = pwNaming(['app', 'packages', 'plugins'], '/\bAllowPluginWebsite\b/');

    expect(array_values(array_filter($allowing, fn (string $path): bool => ! str_starts_with($path, 'app/Http/Admin/') && ! str_starts_with($path, 'app/Domain/Site/Insertions/Operations/'))))->toBe([])
        ->and(pwNaming(['app/Domain/Plugins', 'packages'], '/\bAllowPluginWebsite\b|PluginWebsite::(ALLOWED|KEPT|BY_PERSON)\b/'))->toBe([])
        // Of what a page or a plugin reaches, only the reader names an allowed website: to read it.
        ->and(pwNaming(['app/Domain/Site/Insertions/Websites'], '/\bAllowPluginWebsite\b|PluginWebsite::(ALLOWED|BY_PERSON)\b/'))
        ->toBe(['app/Domain/Site/Insertions/Websites/PluginWebsites.php']);
});

it('gives the suggestions door one way in, which only suggests', function (): void {
    $methods = array_map(fn (ReflectionMethod $method): string => $method->getName(), (new ReflectionClass(WebsiteSuggestions::class))->getMethods());
    $door = (string) file_get_contents(dirname(__DIR__, 2).'/app/Domain/Site/Insertions/Websites/PluginWebsiteSuggestions.php');

    expect($methods)->toBe(['suggest'])
        ->and($door)->toContain('PluginWebsite::BY_PLUGIN')
        ->not->toContain('PluginWebsite::KEPT')
        ->not->toContain('PluginWebsite::ALLOWED')
        ->not->toContain(class_basename(AllowPluginWebsite::class))
        ->and(PluginWebsite::KINDS)->toBe([WebsiteSuggestions::SCRIPT => 'script-src', WebsiteSuggestions::FRAME => 'frame-src', WebsiteSuggestions::IMAGE => 'img-src', WebsiteSuggestions::CONNECTION => 'connect-src']);
});
