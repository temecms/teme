<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Figurer;

use Closure;
use RuntimeException;
use Teme\Contracts\Figures\FigureHit;
use Teme\Contracts\Figures\FiguresAnswer;
use Teme\Contracts\Figures\FiguresFreshness;
use Teme\Contracts\Figures\FiguresQuery;
use Teme\Contracts\Figures\HandlesFigureHits;
use Teme\Contracts\Figures\HasFigures;
use Teme\Contracts\Figures\ItemFigures;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin that fills the figures slot and takes beacon hits. The
 * tests set what it answers and read what it was asked and told.
 */
final class Figurer implements HandlesFigureHits, HasFigures, Plugin
{
    /** @var (Closure(FiguresQuery): FiguresAnswer)|null */
    public static ?Closure $answer = null;

    public static bool $fail = false;

    /** @var list<FiguresQuery> */
    public static array $asked = [];

    /** @var list<FigureHit> */
    public static array $hits = [];

    public static function reset(): void
    {
        self::$answer = null;
        self::$fail = false;
        self::$asked = [];
        self::$hits = [];
    }

    public function register(Hooks $hooks): void {}

    public function figures(FiguresQuery $query): FiguresAnswer
    {
        self::$asked[] = $query;

        if (self::$fail) {
            throw new RuntimeException('The analytics service is down.');
        }

        return self::$answer === null
            ? new FiguresAnswer([], new ItemFigures(0), now()->toIso8601String(), FiguresFreshness::Minutes)
            : (self::$answer)($query);
    }

    public function hit(FigureHit $hit): void
    {
        self::$hits[] = $hit;
    }
}
