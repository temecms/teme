<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins;

use App\Domain\Plugins\Doors\ReadingWindow;
use Teme\Contracts\Lists\ListRows;

/**
 * Records ListRows each columns-fixture handler was asked with, so the
 * list-column tests can assert batching and order without depending on
 * the plugin folder's autoload.
 */
final class ListColumnCalls
{
    /** @var list<ListRows> */
    public static array $seen = [];

    /** @var list<bool> whether Teme was only reading the plugin at each call */
    public static array $reading = [];

    public static function reset(): void
    {
        self::$seen = [];
        self::$reading = [];
    }

    public static function record(ListRows $rows): void
    {
        self::$seen[] = $rows;
        self::$reading[] = app(ReadingWindow::class)->isOpen();
    }
}
