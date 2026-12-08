<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\ImporterReporting;

use LogicException;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Import\ImportOutcome;
use Teme\Contracts\Import\ImportScope;
use Teme\Contracts\Import\ReportsOptions;
use Teme\Contracts\Import\WordPressImporter;
use Teme\Contracts\Import\WordPressRecord;

/**
 * An importer that says how it took its options: keeps what the scope tells
 * it, and answers as a test sets $answer.
 */
final class ReportingImporter implements ReportsOptions, WordPressImporter
{
    /** What optionsOutcome() answers, or imported when null. */
    public static ?ImportOutcome $answer = null;

    /** Whether optionsOutcome() throws a refused write that names a key and a reason. */
    public static bool $refuses = false;

    /** @var array<string, mixed> what optionsOutcome() was told, for the test */
    public static array $received = [];

    public function options(array $options, ImportScope $scope): void
    {
        throw new LogicException('An importer that reports its options is asked optionsOutcome(), never options().');
    }

    public function optionsOutcome(array $options, ImportScope $scope): ImportOutcome
    {
        if (self::$refuses) {
            throw new WriteRefused('The setting was refused.', key: 'endpoint', reason: 'It must be an https address.');
        }

        try {
            $person = $scope->personId();
        } catch (WriteRefused) {
            $person = null;
        }

        self::$received = ['person' => $person, 'term' => $scope->termFor('category', 11), 'otherTaxonomy' => $scope->termFor('post_tag', 11), 'options' => $options];

        return self::$answer ?? ImportOutcome::imported();
    }

    public function record(WordPressRecord $record, ImportScope $scope): ImportOutcome
    {
        return ImportOutcome::imported();
    }
}
