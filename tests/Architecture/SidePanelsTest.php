<?php

/**
 * Every side panel is the one panel (docs/architecture/design-system.md,
 * section 4.20; issue 1349): a header, a SheetBody that alone scrolls, and a
 * SheetFooter whose buttons stay in view. No file lays out its own.
 */

declare(strict_types=1);

/** @return array<string, string> each file that opens a side panel, by its path under resources/js, with its source */
function sidePanelFiles(): array
{
    $found = [];
    $root = dirname(__DIR__, 2).'/resources/js';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = $file->getExtension() === 'tsx' ? (string) file_get_contents($file->getPathname()) : '';
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

        // The panel itself, the main menu on a phone, and the page that draws every component; a sheet from the bottom, a phone's filters or menu, is no side panel.
        if (str_contains($source, '<SheetHeader') && ! str_contains($source, 'side="bottom"') && ! in_array($path, ['components/ui/sheet.tsx', 'components/ui/sidebar.tsx', 'pages/dev/catalogue.tsx'], true)) {
            $found[$path] = $source;
        }
    }

    return $found;
}

it('gives every side panel with a header the shared body, and never a width or a scroll of its own', function (): void {
    $files = sidePanelFiles();
    $wrong = [];

    foreach ($files as $path => $source) {
        if (substr_count($source, '<SheetBody') < substr_count($source, '<SheetHeader')) {
            $wrong[] = "{$path}: a SheetHeader without a SheetBody";
        }

        preg_match_all('/<(?:Responsive)?SheetContent\b((?:[^>]|(?<==)>)*)>/', $source, $opened);

        foreach ($opened[1] as $props) {
            if (preg_match('/overflow-|max-w-|--sheet-w/', $props) === 1) {
                $wrong[] = "{$path}: a SheetContent with its own width or scroll";
            }
        }
    }

    expect(count($files))->toBeGreaterThan(14)
        ->and($wrong)->toBe([]);
});
