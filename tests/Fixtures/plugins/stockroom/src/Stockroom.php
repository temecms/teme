<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Stockroom;

use Closure;
use RuntimeException;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Media\FiltersMediaSource;
use Teme\Contracts\Media\HasMediaSources;
use Teme\Contracts\Media\MediaSource;
use Teme\Contracts\Media\MediaSourceItem;
use Teme\Contracts\Media\MediaSourcePage;
use Teme\Contracts\Media\MediaSourcePick;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin with one media source. The tests set what it finds and
 * gives, and read what it was asked.
 */
final class Stockroom implements FiltersMediaSource, HasMediaSources, Plugin
{
    /** @var (Closure(string, int): MediaSourcePage)|null */
    public static ?Closure $search = null;

    /** @var (Closure(string): MediaSourcePick)|null */
    public static ?Closure $pick = null;

    /** @var list<string> */
    public static array $asked = [];

    /** @var array<string, string> the filters the last search was given */
    public static array $filters = [];

    public static function reset(): void
    {
        self::$filters = [];
        self::$search = null;
        self::$pick = null;
        self::$asked = [];
    }

    public function register(Hooks $hooks): void {}

    public function mediaSource(string $sourceId): MediaSource
    {
        if ($sourceId !== 'openstock') {
            throw new RuntimeException('No such source.');
        }

        return $this;
    }

    public function search(string $query, int $page): MediaSourcePage
    {
        self::$asked[] = "search:{$query}:{$page}";

        return self::$search === null
            ? new MediaSourcePage([new MediaSourceItem('a1', 'https://stock.example.com/t/a1.jpg', 'Harbour', 800, 600, 'Ana Silva', 'CC BY 4.0')], false)
            : (self::$search)($query, $page);
    }

    public function searchFiltered(string $query, int $page, array $filters): MediaSourcePage
    {
        self::$filters = $filters;

        return $this->search($query, $page);
    }

    public function pick(string $id): MediaSourcePick
    {
        self::$asked[] = "pick:{$id}";

        return self::$pick === null
            ? new MediaSourcePick('https://stock.example.com/f/'.$id.'.jpg', 'Harbour', 'A harbour at dawn', 'Dawn over the harbour', 'Ana Silva', 'CC BY 4.0')
            : (self::$pick)($id);
    }
}
