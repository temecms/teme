<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Stylist;

use Illuminate\Support\Facades\DB;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Lists\Cell;

/**
 * Stylist's banners, in its own table, each switched on or off in its row.
 */
final class StylistArea implements PluginArea
{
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
        $rows = DB::table('stylist_banners')->orderBy('id')->get()->map(fn (object $banner): Row => new Row((string) $banner->id, [
            'name' => Cell::text((string) $banner->name),
            'live' => Cell::onOff((bool) $banner->live),
        ]))->all();

        return new RowPage(array_values($rows), count($rows));
    }

    public function values(string $record, string $id, AreaContext $context): ?array
    {
        $banner = DB::table('stylist_banners')->where('id', (int) $id)->first();

        return $banner === null ? null : ['name' => (string) $banner->name, ...(json_decode((string) $banner->data, true) ?: [])];
    }

    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        $name = (string) ($values['name'] ?? '');
        unset($values['name']);

        if ($id === null) {
            return new Saved((string) DB::table('stylist_banners')->insertGetId(['name' => $name, 'data' => json_encode($values)]));
        }

        DB::table('stylist_banners')->where('id', (int) $id)->update(['name' => $name, 'data' => json_encode($values)]);

        return new Saved($id);
    }

    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        $banners = DB::table('stylist_banners')->whereIn('id', array_map(intval(...), $ids));

        if ($action === 'delete') {
            $banners->delete();
        } else {
            $banners->update(['live' => $action === 'enable']);
        }

        return new Saved($ids[0] ?? '');
    }
}
