<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Tally;

use Closure;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\HasAreaEarliest;
use Teme\Contracts\Admin\HasRecordStatistics;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\RecordPage;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Admin\TransfersRecords;
use Teme\Contracts\Lists\Cell;

/**
 * Tally's area: links kept in memory, each with a visit count, so a test
 * can tell one link's numbers from another's. $earliest is what earliest()
 * answers, and $on replaces a call; every call is kept in $calls.
 */
class TallyArea implements HasAreaEarliest, HasRecordStatistics, PluginArea, TransfersRecords
{
    /** @var array<int|string, array{name: string, target: string, visits: int}> */
    public static array $links = [];

    public static ?string $earliest = '2025-06-01';

    /** @var array<string, Closure> */
    public static array $on = [];

    /** @var list<array{0: string, 1: array<int, mixed>}> */
    public static array $calls = [];

    public static function reset(): void
    {
        self::$links = [
            '1' => ['name' => 'Spring launch', 'target' => 'https://example.org/spring', 'visits' => 120],
            '2' => ['name' => 'Autumn sale', 'target' => 'https://example.org/autumn', 'visits' => 7],
        ];
        self::$earliest = '2025-06-01';
        self::$on = [];
        self::$calls = [];
    }

    public function earliest(AreaContext $context): ?string
    {
        return $this->called(__FUNCTION__, func_get_args(), fn (): ?string => self::$earliest);
    }

    public function figures(string $page, string $block, AreaContext $context): array
    {
        return $this->called(__FUNCTION__, func_get_args(), fn (): array => [
            'visits' => Figure::number(array_sum(array_column(self::$links, 'visits')), 0.2),
            'share' => Figure::percent(0.4, -0.1),
        ]);
    }

    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        return $this->called(__FUNCTION__, func_get_args(), fn (): Chart => new Chart(['2026-11-01', '2026-11-02'], ['visits' => [3, 4]], ['visits' => [1, 2]]));
    }

    public function recordFigures(string $record, string $id, string $block, AreaContext $context): array
    {
        return $this->called(__FUNCTION__, func_get_args(), fn (): array => isset(self::$links[$id])
            ? ['visits' => Figure::number(self::$links[$id]['visits'], 0.5)]
            : []);
    }

    public function recordChart(string $record, string $id, string $block, AreaContext $context): Chart
    {
        return $this->called(__FUNCTION__, func_get_args(), function () use ($id): Chart {
            $visits = self::$links[$id]['visits'] ?? 0;

            return new Chart(['2026-11-01', '2026-11-02'], ['visits' => [$visits, $visits + 1]], ['visits' => [0, 1]]);
        });
    }

    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        return $this->called(__FUNCTION__, func_get_args(), fn (): RowPage => new RowPage(array_map(
            fn (string $id, array $link): Row => new Row((string) $id, ['name' => Cell::text($link['name'])]),
            array_keys(self::$links),
            self::$links,
        ), count(self::$links)));
    }

    public function values(string $record, string $id, AreaContext $context): ?array
    {
        return $this->called(__FUNCTION__, func_get_args(), fn (): ?array => isset(self::$links[$id])
            ? ['name' => self::$links[$id]['name'], 'target' => self::$links[$id]['target']]
            : null);
    }

    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        return $this->called(__FUNCTION__, func_get_args(), function () use ($id, $values): Saved {
            $id ??= (string) (count(self::$links) + 1);
            self::$links[$id] = [
                'name' => is_string($values['name'] ?? null) ? $values['name'] : '',
                'target' => is_string($values['target'] ?? null) ? $values['target'] : '',
                'visits' => self::$links[$id]['visits'] ?? 0,
            ];

            return new Saved($id);
        });
    }

    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        return $this->called(__FUNCTION__, func_get_args(), fn (): Saved => new Saved((string) ($ids[0] ?? '1')));
    }

    public function exportRecords(string $record, ?string $after): RecordPage
    {
        return $this->called(__FUNCTION__, func_get_args(), fn (): RecordPage => new RecordPage(array_values(array_map(
            fn (array $link): array => ['key' => $link['name'], 'values' => ['name' => $link['name'], 'target' => $link['target']] + (isset($link['related']) ? ['related' => $link['related']] : [])],
            self::$links,
        ))));
    }

    public function recordByKey(string $record, string $key): ?string
    {
        return $this->called(__FUNCTION__, func_get_args(), function () use ($key): ?string {
            foreach (self::$links as $id => $link) {
                if ($link['name'] === $key) {
                    return (string) $id;
                }
            }

            return null;
        });
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    private function called(string $method, array $arguments, Closure $default): mixed
    {
        self::$calls[] = [$method, $arguments];

        return isset(self::$on[$method]) ? (self::$on[$method])(...$arguments) : $default();
    }
}
