<?php

/**
 * `teme:demo:seed`: fills a site with demo content (people with pictures, categories and tags, posts with images,
 * pages, comments, menus, and the theme's regions and settings), through Operations, to see a theme with.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Demo\DemoSeeder;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class SeedDemo extends Command
{
    /** @var string */
    protected $signature = 'teme:demo:seed {--theme= : The theme to show it with, activated when it is not the active one} {--size=small : small or large} {--force : Go on with a site that has content, or is in production}';

    /** @var string */
    protected $description = 'Fill the site with demo content to see a theme with';

    public function handle(DemoSeeder $demo): int
    {
        $size = (string) $this->option('size');

        if (! in_array($size, ['small', 'large'], true)) {
            $this->error(__('The size is small or large.'));

            return self::FAILURE;
        }

        $refusal = $demo->refusal((bool) $this->option('force'), app()->isProduction());

        if ($refusal !== null) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $this->laravel->instance(Elevation::class, new OperatorElevation);
        $theme = $this->option('theme');

        try {
            $made = $demo->seed($size, is_string($theme) && $theme !== '' ? $theme : null);
        } catch (ValidationException $refused) {
            $this->error(collect($refused->errors())->flatten()->implode(' '));

            return self::FAILURE;
        } catch (RuntimeException $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }

        $this->table([__('Made'), __('How many')], array_map(fn (string $name, int $count): array => [$name, $count], array_keys($made), array_values($made)));
        $this->info(__('The demo content is in place.'));

        return self::SUCCESS;
    }
}
