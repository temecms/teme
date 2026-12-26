<?php

/**
 * `teme:plugins:check {plugin}`: whether a plugin is fit to be released, from
 * its folder, its Composer name or its code. It lists every problem that would
 * stop a site using it and every file its manifest names and doesn't have,
 * then warnings that don't block, then what people will be asked to allow. It
 * runs none of the plugin's code, and fails when there are errors.
 *
 * @package Teme
 * @since   4.4.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Plugins\PluginCheck;
use Illuminate\Console\Command;

final class CheckPlugin extends Command
{
    /** @var string */
    protected $signature = 'teme:plugins:check {plugin : Its folder, its Composer name or its code} {--json : Print the report as JSON}';

    /** @var string */
    protected $description = 'Check a plugin before it is released';

    public function handle(PluginCheck $check): int
    {
        $given = (string) $this->argument('plugin');
        $report = $check->run($given)
            ?? ['plugin' => $given, 'version' => '', 'errors' => [__('There is no plugin, and no folder, called ":given".', ['given' => $given])], 'warnings' => [], 'asks' => []];

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
        }

        $this->components->twoColumnDetail($report['plugin'], $report['version']);

        foreach ($report['errors'] as $error) {
            $this->components->error($error);
        }

        foreach ($report['warnings'] as $warning) {
            $this->components->warn($warning);
        }

        if ($report['asks'] !== []) {
            $this->components->twoColumnDetail(__('People will be asked to allow'), implode(', ', $report['asks']));
        }

        if ($report['errors'] !== []) {
            $this->components->error(trans_choice('{1} The plugin has 1 error.|[2,*] The plugin has :count errors.', count($report['errors'])));

            return self::FAILURE;
        }

        $this->components->info(__('The plugin passes.'));

        return self::SUCCESS;
    }
}
