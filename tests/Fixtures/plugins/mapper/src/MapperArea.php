<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Mapper;

use Closure;
use Illuminate\Support\Facades\Cache;
use Teme\Contracts\Admin\AreaContext;
use Teme\Contracts\Admin\Chart;
use Teme\Contracts\Admin\DrawsPageParts;
use Teme\Contracts\Admin\FieldAnswer;
use Teme\Contracts\Admin\Figure;
use Teme\Contracts\Admin\Part;
use Teme\Contracts\Admin\PartBar;
use Teme\Contracts\Admin\PartButton;
use Teme\Contracts\Admin\PartLink;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Admin\Row;
use Teme\Contracts\Admin\RowPage;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Admin\TableQuery;
use Teme\Contracts\Lists\Cell;

/**
 * Mapper's pages: nothing until somebody presses Scan site, then what the scan
 * found. A test may give other parts through $parts.
 */
final class MapperArea implements DrawsPageParts, PluginArea
{
    /** @var (Closure(string): array<array-key, mixed>)|null what a test gives instead */
    public static ?Closure $parts = null;

    /** @var list<array{string, string, string}> every button pressed: its page, action and value */
    public static array $pressed = [];

    /** @var array<string, array<string, string>> the choices of the first row's actions */
    public static array $choices = ['translate' => ['yo' => 'Yoruba', 'ha' => 'Hausa']];

    /** An item a value leads to. */
    public static string $item = '';

    public static function reset(): void
    {
        self::$parts = null;
        self::$pressed = [];
        self::$item = '';
        self::$choices = ['translate' => ['yo' => 'Yoruba', 'ha' => 'Hausa']];
        Cache::forget('mapper.scanned');
    }

    public function parts(string $page, AreaContext $context): array
    {
        if (self::$parts !== null) {
            return (self::$parts)($page);
        }

        if (Cache::get('mapper.scanned') !== true) {
            return $page === 'map'
                ? [
                    Part::nothingYet('Map your site', 'Scan once to read your published articles and the links between them.', PartButton::press('Scan site', 'scan')),
                    Part::fold('How it works', Part::small('It never changes your articles.')),
                ]
                : [Part::nothingYet('Nothing to explore yet', 'It has to read your articles first.', PartButton::open('Go to Map', 'map'))];
        }

        if ($page === 'explore') {
            return [
                Part::heading('What links to what', 'The articles other articles lean on.'),
                Part::tabs('Explore', [
                    'Most linked to' => [Part::bars('', new PartBar('Planting maize', 64, 64, '64 links'), new PartBar('Storing yams', 41, 64, '41 links'))],
                    'Nothing links to them' => [Part::values('', ['2 Dec' => PartLink::toItem('Harmattan skin care', self::$item), '28 Nov' => 'Six ways with plantain'])],
                ]),
            ];
        }

        return [
            Part::text('Scanned just now', '148 articles read.', PartButton::press('Forget it', 'forget', 'all')->asking('Forget the scan?', 'The map is empty until you scan again.')),
            Part::block('totals'),
            Part::sideBySide(
                [Part::bars('How well they are joined', new PartBar('Another article links to it', 92), new PartBar('It links to another article', 78))],
                [Part::values('The last scan', ['Articles read' => '148', 'It took' => '4 seconds']), Part::picture('images/map.svg', 'Six dots joined by lines')],
            ),
            Part::copy('Put it on a page', '[map depth="2"]'),
            Part::block('broken'),
        ];
    }

    public function pressed(string $page, string $action, string $value, AreaContext $context): FieldAnswer
    {
        self::$pressed[] = [$page, $action, $value];

        if ($action === 'scan') {
            Cache::forever('mapper.scanned', true);

            return FieldAnswer::good('Scanned. 148 articles read.');
        }

        if ($action === 'forget') {
            Cache::forget('mapper.scanned');

            return FieldAnswer::good('Forgotten.');
        }

        return FieldAnswer::bad('It can’t do that.');
    }

    public function figures(string $page, string $block, AreaContext $context): array
    {
        return ['articles' => Figure::number(148), 'broken' => Figure::number(3)];
    }

    public function chart(string $page, string $block, AreaContext $context): Chart
    {
        return new Chart([], []);
    }

    public function rows(string $record, TableQuery $query, AreaContext $context): RowPage
    {
        return new RowPage([new Row('1', ['from' => Cell::text('A week in Enugu'), 'seen' => Cell::time(now()->subHours(3)->toDateTimeImmutable()), 'to' => Cell::code('/old-market/')], [], self::$choices)], 1);
    }

    public function values(string $record, string $id, AreaContext $context): ?array
    {
        return ['from' => 'A week in Enugu'];
    }

    public function save(string $record, ?string $id, array $values, AreaContext $context): Saved
    {
        return new Saved($id ?? '1');
    }

    public function act(string $record, string $action, array $ids, AreaContext $context): Saved
    {
        return new Saved('1');
    }
}
