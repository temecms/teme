<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

/**
 * Changes PHP's settings for the whole process, and stops it: rule 6.
 */
final class Process
{
    public function change(bool $stop): void
    {
        ini_set('memory_limit', '1G');
        setlocale(LC_ALL, 'fr_FR');
        date_default_timezone_set('Europe/Paris');
        set_error_handler(fn () => true);
        set_exception_handler(fn () => null);
        register_shutdown_function(fn () => null);
        mt_srand(42);
        srand(42);
        error_reporting(0);
        $level = error_reporting();

        if ($stop) {
            exit(1);
        }

        exit('stopped');
    }
}
