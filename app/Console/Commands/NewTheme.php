<?php

/**
 * `teme:theme:new`: makes a new theme from the blank starter, in a folder of its own, ready for
 * `teme:theme:check`. With --package it is a Composer package too.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Themes\ThemeScaffold;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class NewTheme extends Command
{
    /** @var string */
    protected $signature = 'teme:theme:new {code : The new theme\'s code, such as my-theme} {--package : Make it a Composer package, with a composer.json} {--name= : Its name} {--author= : Its author} {--path= : The folder to make it in (themes by default)}';

    /** @var string */
    protected $description = 'Make a new theme from the blank starter';

    public function handle(ThemeScaffold $scaffold): int
    {
        $code = (string) $this->argument('code');
        $path = $this->option('path');
        $parent = rtrim(is_string($path) && $path !== '' ? $path : base_path('themes'), '/\\');

        $refusal = $scaffold->refusal($code, $parent);

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $name = $this->option('name');
        $author = $this->option('author');
        $name = is_string($name) && $name !== '' ? $name : (string) $this->ask(__('The theme’s name'), Str::headline($code));
        $author = is_string($author) && $author !== '' ? $author : (string) $this->ask(__('Its author'), 'Your name');

        $folder = $scaffold->create($code, $name, $author, $parent, (bool) $this->option('package'));

        $this->info(__('Made :folder.', ['folder' => $folder]));
        $this->line(__('Add the folder to TEME_THEME_PATHS, or require the package, then check it: php artisan teme:theme:check :code', ['code' => $code]));

        return self::SUCCESS;
    }
}
