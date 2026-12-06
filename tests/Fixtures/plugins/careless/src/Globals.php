<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

/**
 * Reaches for globals and the environment: rule 2.
 */
final class Globals
{
    public function read(): ?string
    {
        global $wpdb;
        $GLOBALS['careless'] = true;
        $_SERVER['HTTP_X_CARELESS'] = '1';
        $_ENV['CARELESS'] = '1';
        putenv('CARELESS=1');

        return $_SERVER['HTTP_HOST'] ?? $_ENV['APP_NAME'] ?? null;
    }
}
