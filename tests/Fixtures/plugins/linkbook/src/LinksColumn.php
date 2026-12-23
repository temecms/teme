<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Linkbook;

use Teme\Contracts\Lists\Cell;
use Teme\Contracts\Lists\CellPart;
use Teme\Contracts\Lists\ListColumn;
use Teme\Contracts\Lists\ListRows;

/** Twelve links in, none out, and a warning, each count opening the row's report. */
final class LinksColumn implements ListColumn
{
    public function cells(ListRows $rows): array
    {
        $cells = [];

        foreach ($rows->rows as $row) {
            $cells[$row->id] = Cell::group(
                CellPart::count(12, 'arrow-down-left', '12 links in from other posts', 'ok')->opens('post', $row->id),
                CellPart::count(0, 'arrow-up-right', '0 links out to other posts', 'danger')->opens('gone', $row->id),
                CellPart::icon('triangle-alert', 'No link leads out of this post', 'warn'),
            );
        }

        return $cells;
    }
}
