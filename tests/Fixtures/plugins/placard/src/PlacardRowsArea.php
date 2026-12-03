<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Placard;

use Illuminate\Support\Facades\DB;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\HasRowById;
use Teme\Contracts\Admin\Row;

/**
 * Placard's area with one row read by id, for the tests of the row-by-id check. Placard
 * uses it only when PlacardArea::$rowsById is set; otherwise its area reads rows by page alone.
 */
final class PlacardRowsArea extends PlacardArea implements HasRowById
{
    public function row(string $record, string $id, AreaContext $context): ?Row
    {
        return $this->called(__FUNCTION__, func_get_args(), function () use ($id): ?Row {
            $ad = DB::table('placard_ads')->where('id', (int) $id)->first();

            return $ad === null ? null : $this->adRow($ad);
        });
    }
}
