<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Linkbook;

use RuntimeException;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\HasAreaCounts;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Lists\Cell;

/** One report, on whatever a test sets; it must never be asked to write. */
final class LinkbookArea implements HasAreaCounts, PluginArea
{
    /** @var array<string, mixed> */
    public static array $values = ['title' => 'Feeding roses in spring'];

    public function counts(AreaContext $context): array
    {
        return ['orphans' => 1, 'broken' => 2];
    }

    public function figures(string $page, string $block, AreaContext $context): array
    {
        return [];
    }

    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        return new Chart([], []);
    }

    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        return new RowPage([new Row('p1', ['title' => Cell::text('Feeding roses in spring'), 'in' => Cell::number(12)])], 1);
    }

    public function values(string $record, string $id, AreaContext $context): ?array
    {
        return $id === 'gone' ? null : self::$values;
    }

    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        throw new RuntimeException('A report was asked to save.');
    }

    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        throw new RuntimeException('A report was asked to act.');
    }
}
