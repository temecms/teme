<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\ImporterWide;

use Teme\Contracts\Import\ImportOutcome;
use Teme\Contracts\Import\ImportScope;
use Teme\Contracts\Import\WordPressImporter;
use Teme\Contracts\Import\WordPressRecord;

/**
 * The fixture's importer: takes everything and keeps nothing.
 */
final class WideImporter implements WordPressImporter
{
    public function options(array $options, ImportScope $scope): void {}

    public function record(WordPressRecord $record, ImportScope $scope): ImportOutcome
    {
        return ImportOutcome::imported();
    }
}
