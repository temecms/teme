<?php

/**
 * Places each category WordPress lists before its parent (I-397): once
 * every term of the run is here, a term the terms phase left at the top is
 * moved under its parent, two hundred at a time. Reads nothing from the
 * old site; a run carried on runs it again from the start.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Terms;

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Operations\Input\PlaceImportedTermInput;
use App\Domain\Import\Operations\PlaceImportedTerm;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\StepPhase;
use App\Domain\Import\Phases\StepResult;
use App\Domain\Import\Source\SourceReader;

final readonly class TermParentsStep implements StepPhase
{
    public const int PAGE = 200;

    public function __construct(private ImportedTerms $terms) {}

    public function key(): string
    {
        return 'term-parents';
    }

    public function order(): int
    {
        return 310;
    }

    public function label(): string
    {
        return 'Category parents';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return true;
    }

    public function run(ImportContext $context, SourceReader $reader, ?string $cursor): StepResult
    {
        $rows = $this->terms->withParents($context->sourceId, (int) $cursor, self::PAGE);
        $messages = [];

        foreach ($rows as $row) {
            $said = app(PlaceImportedTerm::class)->execute(new PlaceImportedTermInput($context->sourceId, (string) $row, $context->actorId()));

            if ($said !== null) {
                $messages[] = $said;
            }
        }

        return count($rows) < self::PAGE
            ? StepResult::done($messages)
            : StepResult::continueAt((string) $rows[count($rows) - 1], $messages);
    }
}
