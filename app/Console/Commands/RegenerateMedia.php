<?php

/**
 * teme:media:regenerate — remakes the variants of every image made with an
 * older variant set, in this process, as the operator, a chunk at a time. Safe
 * to stop and run again: finished items are no longer older. It also makes the
 * share images of every image used as a featured or social image that lacks
 * them (I-855).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Media\Exceptions\StaleMediaException;
use App\Domain\Media\MediaVariants;
use App\Domain\Media\Operations\Input\RecordMediaVariantsInput;
use App\Domain\Media\Operations\Input\RegenerateMediaCopiesInput;
use App\Domain\Media\Operations\Input\SetMediaCopyFormatInput;
use App\Domain\Media\Operations\RecordMediaVariants;
use App\Domain\Media\Operations\RegenerateMediaCopies;
use App\Domain\Media\Operations\SetMediaCopyFormat;
use App\Domain\Media\Queries\ImagesNeedingVariants;
use App\Domain\Media\Queries\MediaForProcessing;
use App\Domain\Media\Queries\ShareImageUse;
use App\Domain\Media\Queries\SiteIconUse;
use App\Domain\Media\VariantMaker;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RegenerateMedia extends Command
{
    /** @var string */
    protected $signature = 'teme:media:regenerate {--chunk=100 : Images per chunk} {--all : Clear every image\'s copies and make them again as they are asked for (queued, shown on Tools › Jobs)} {--format= : The format copies are made in from now on (webp, original or avif); remakes every image\'s copies}';

    /** @var string */
    protected $description = 'Remake image variants made with an older variant set';

    public function handle(VariantMaker $maker, RecordMediaVariants $record): int
    {
        $this->laravel->instance(Elevation::class, new OperatorElevation);

        if ($this->option('all') === true || $this->option('format') !== null) {
            return $this->regenerateCopies();
        }

        $chunk = max(1, (int) $this->option('chunk'));
        [$done, $failed] = [0, 0];

        foreach ([
            fn (?string $last): array => ImagesNeedingVariants::after($last, $chunk),
            fn (?string $last): array => ShareImageUse::lacking($last, $chunk),
            fn (?string $last): array => SiteIconUse::lacking($last, $chunk),
        ] as $next) {
            $last = null;

            while (($ids = $next($last)) !== []) {
                foreach ($ids as $id) {
                    $last = $id;
                    $version = (int) (MediaForProcessing::find($id)['fileVersion'] ?? 0);

                    try {
                        $variants = $maker->make($id, $version);

                        if ($variants !== null) {
                            $maker->discard($record->execute(new RecordMediaVariantsInput($id, $version, MediaVariants::SET, $variants, null, null, colour: $maker->colour($id, $variants)))->obsoletePaths);
                            $done++;
                        }
                    } catch (StaleMediaException) {
                        continue;
                    } catch (Throwable $exception) {
                        $record->execute(new RecordMediaVariantsInput($id, $version, MediaVariants::SET, null, $exception->getMessage(), null));
                        $failed++;
                    }
                }
            }
        }

        $this->info("Regenerated {$done} images; {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Starts Regenerate copies (issue 1012) as the operator, after setting the format when one is
     * given: the batches run on the queue and show on Tools › Jobs.
     */
    private function regenerateCopies(): int
    {
        $format = $this->option('format');

        if ($format !== null) {
            try {
                app(SetMediaCopyFormat::class)->execute(new SetMediaCopyFormatInput((string) $format, null));
            } catch (ValidationException $refused) {
                $this->error((string) collect($refused->errors())->flatten()->first());

                return self::FAILURE;
            }
        }

        try {
            app(RegenerateMediaCopies::class)->execute(new RegenerateMediaCopiesInput(null));
        } catch (ValidationException $refused) {
            $this->error((string) collect($refused->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->info('Regenerating copies. It runs on the queue; Tools › Jobs shows how far it is.');

        return self::SUCCESS;
    }
}
