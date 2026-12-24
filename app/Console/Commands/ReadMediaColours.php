<?php

/**
 * teme:media:colours — works out the main colour of pictures stored before
 * Teme kept one (issue 1215), a few at a time, from the copies they already
 * have. New pictures get theirs with their copies, so once the older ones are
 * done it costs one small query.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Media\Exceptions\StaleMediaException;
use App\Domain\Media\MediaVariants;
use App\Domain\Media\Operations\Input\RecordMediaVariantsInput;
use App\Domain\Media\Operations\RecordMediaVariants;
use App\Domain\Media\Queries\ImagesNeedingColour;
use App\Domain\Media\VariantMaker;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;

final class ReadMediaColours extends Command
{
    /** @var string */
    protected $signature = 'teme:media:colours {--limit=200 : The most pictures to read in one run}';

    /** @var string */
    protected $description = 'Work out the main colour of pictures that have none recorded';

    public function handle(VariantMaker $maker, RecordMediaVariants $record): int
    {
        $this->laravel->instance(Elevation::class, new OperatorElevation);
        $read = 0;

        foreach (ImagesNeedingColour::next(max(1, (int) $this->option('limit'))) as $id => $image) {
            // Empty when no copy shows the picture, so it isn't asked for again until it has one that does.
            $colour = $maker->colour($id, $image['variants']) ?? '';

            try {
                $record->execute(new RecordMediaVariantsInput($id, $image['version'], MediaVariants::SET, [], null, null, null, true, $colour));
                $read++;
            } catch (StaleMediaException) {
                // Replaced meanwhile: its new copies bring its colour.
            }
        }

        $this->info("Read the colour of {$read} pictures.");

        return self::SUCCESS;
    }
}
