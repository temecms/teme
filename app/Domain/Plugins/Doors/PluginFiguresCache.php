<?php

/**
 * A plugin's door to the figures Teme keeps from it (issue 1902): it can
 * have them cleared, only while it is the one that supplies them.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Figures\FiguresSource;
use App\Domain\Figures\Operations\ClearFigures;
use App\Domain\Figures\Operations\Input\ClearFiguresInput;
use Teme\Contracts\Figures\FiguresCache;

final readonly class PluginFiguresCache implements FiguresCache
{
    public function __construct(private string $code) {}

    public function clear(): bool
    {
        ReadingWindow::refuseWrites();

        if (app(FiguresSource::class)->chosen()?->code !== $this->code) {
            return false;
        }

        app(ClearFigures::class)->execute(new ClearFiguresInput($this->code, ActingPerson::currentId()));

        return true;
    }
}
