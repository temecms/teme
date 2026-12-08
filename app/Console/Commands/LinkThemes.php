<?php

/**
 * `teme:themes:link`: links `public/themes/{code}` to each usable theme's
 * `public/` folder, so its built assets are served, replacing a link left
 * from before. Like `storage:link`, it runs at deploy and image build (study
 * X §3.1); on Windows each link is a junction.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Themes\ThemeRegistry;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

final class LinkThemes extends Command
{
    /** @var string */
    protected $signature = 'teme:themes:link';

    /** @var string */
    protected $description = 'Link each usable theme\'s public folder into public/themes';

    public function handle(ThemeRegistry $themes, Filesystem $files): int
    {
        $files->ensureDirectoryExists(public_path('themes'));

        foreach ($themes->all() as $theme) {
            $target = $theme->path.'/public';

            if (! $theme->usable() || ! is_dir($target)) {
                continue;
            }

            $link = public_path('themes/'.$theme->code);

            if ($this->isLink($link)) {
                // Only the link goes: a recursive delete would follow it into the theme.
                windows_os() ? rmdir($link) : unlink($link);
            } elseif (file_exists($link)) {
                $this->components->error("[{$link}] is a real folder or file, not a link, so it was left alone.");

                continue;
            }

            $files->link($target, $link);
            $this->components->info("The [{$link}] link has been connected to [{$target}].");
        }

        return self::SUCCESS;
    }

    /** Windows readlink() resolves real folders too; a junction has a different target. */
    private function isLink(string $path): bool
    {
        if (is_link($path)) {
            return true;
        }

        if (! windows_os()) {
            return false;
        }

        $target = @readlink($path);
        $parent = realpath(dirname($path));

        return $target !== false && $parent !== false
            && strcasecmp(str_replace('\\', '/', $target), str_replace('\\', '/', $parent.'/'.basename($path))) !== 0;
    }
}
