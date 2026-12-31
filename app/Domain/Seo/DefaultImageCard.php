<?php

/**
 * Makes the 1200×630 card of the default social image, and of the home page's
 * picture in each language, when someone chooses it, as a featured image's is made at its first use (I-855): queued as the person
 * who chose it, after the change has committed. A change no person made
 * queues nothing; teme:media:regenerate makes every card a used image lacks.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\SvgCleaner;
use App\Domain\Settings\Events\SettingsChanged;
use App\Domain\Support\Security\JobActor;
use Illuminate\Support\Facades\DB;

final class DefaultImageCard
{
    public function handle(SettingsChanged $change): void
    {
        if ($change->group !== SearchAndSocial::KEY || array_intersect([SocialCards::DEFAULT_IMAGE, HomePageWords::IMAGE], $change->keys) === [] || $change->actorId === null) {
            return;
        }

        $chosen = SocialCards::images();

        if ($chosen === []) {
            return;
        }

        foreach (DB::table('media')->whereIn('id', $chosen)->where('kind', 'image')->where('extension', '!=', SvgCleaner::EXTENSION)->whereNull('deleted_at')->whereNull('variants->social')->get(['id', 'file_version']) as $image) {
            GenerateMediaVariants::dispatch((string) $image->id, (int) $image->file_version, JobActor::person($change->actorId), null, MediaCopies::extraKeys(true, false));
        }
    }
}
