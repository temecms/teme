<?php

/**
 * After the comments phase, every item's comment counts, conversations and
 * last comment rebuilt once from the rows (I-273), never per comment; and
 * the run's note when its comments all carry one proxy's address (issue 994).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Comments;

use App\Domain\Comments\Operations\Input\RebuildCommentStatsInput;
use App\Domain\Comments\Operations\RebuildCommentStats;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\StepPhase;
use App\Domain\Import\Phases\StepResult;
use App\Domain\Import\Planning\LeftBehind;
use App\Domain\Import\Source\SourceReader;

final readonly class CommentCountsStep implements StepPhase
{
    public function key(): string
    {
        return 'comment-counts';
    }

    public function order(): int
    {
        return 780;
    }

    public function label(): string
    {
        return 'Comment counts';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return true;
    }

    public function run(ImportContext $context, SourceReader $reader, ?string $cursor): StepResult
    {
        if (LeftBehind::of($context->choices)->has(LeftBehind::COMMENTS)) {
            return StepResult::done();
        }

        app(RebuildCommentStats::class)->execute(new RebuildCommentStatsInput($context->actorId()));

        $note = OneAddressNote::for($context->runId);

        return StepResult::done($note === null ? [] : [$note]);
    }
}
