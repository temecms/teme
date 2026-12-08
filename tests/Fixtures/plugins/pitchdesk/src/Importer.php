<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\PitchDesk;

use Teme\Contracts\Import\ImportOutcome;
use Teme\Contracts\Import\ImportScope;
use Teme\Contracts\Import\WordPressImporter;
use Teme\Contracts\Import\WordPressRecord;

/**
 * The importer the manifest names; the stages come from the manifest's status map, so it brings nothing.
 */
final class Importer implements WordPressImporter
{
    public function options(array $options, ImportScope $scope): void {}

    public function record(WordPressRecord $record, ImportScope $scope): ImportOutcome
    {
        return ImportOutcome::skipped('Nothing of its own to bring across.');
    }
}
