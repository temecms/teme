<?php

/**
 * Empties the figures cache for the plugin that supplies the figures, after
 * it deleted its own counts (issue 1902). The next sync asks it for 30 days
 * again; one that asked before the clearing keeps nothing.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures\Operations;

use App\Domain\Cache\PageTags;
use App\Domain\Figures\FiguresSource;
use App\Domain\Figures\Operations\Input\ClearFiguresInput;
use App\Domain\Support\Operations\BaseOperation;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

final class ClearFigures extends BaseOperation
{
    public function __construct(private readonly FiguresSource $source) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var ClearFiguresInput $input */
        if ($this->source->chosen()?->code !== $input->plugin) {
            throw new AuthorizationException('Only the plugin that supplies the figures clears them.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        //
    }

    /**
     * How many rows were cleared.
     */
    protected function perform(OperationInput $input): int
    {
        /** @var ClearFiguresInput $input */
        $name = $this->source->chosen()->name ?? '';

        // First, so a sync that writes now waits here and then sees that its answer is an old one.
        DB::table('figures_sources')->upsert([[
            'plugin' => $name,
            'as_of' => null,
            'last_ok_at' => null,
            'last_failed_at' => null,
            'backfilled_to' => null,
            'cleared_at' => CarbonImmutable::now()->format('Y-m-d H:i:s.uP'),
        ]], ['plugin'], ['as_of', 'last_ok_at', 'last_failed_at', 'backfilled_to', 'cleared_at']);

        DB::table('figures_asked')->where('plugin', $name)->delete();
        $cleared = DB::table('item_figures')->delete();

        // Lists drawn most read first, as a sync purges them.
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SETTINGS, 'figures', [PageTags::FIGURES]));

        return $cleared;
    }
}
