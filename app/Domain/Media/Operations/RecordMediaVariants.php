<?php

/**
 * Records what processing produced for one file version of an image: its
 * variants, or the error that stopped them. Called by the queue job as the
 * person whose change caused it, or by the operator's regeneration. Refuses
 * a result for a file that has since been replaced. An actor who may not
 * change the image may still record its variants for an item they may edit
 * that uses it as its featured or social image, or as the site's own
 * default social image or icon where they may choose that.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations;

use App\Domain\Cache\PageTags;
use App\Domain\Contents\Models\Content;
use App\Domain\Media\Exceptions\StaleMediaException;
use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\RecordMediaVariantsInput;
use App\Domain\Media\Queries\ShareImageUse;
use App\Domain\Media\Queries\SiteIconUse;
use App\Domain\Media\RecordedVariants;
use App\Domain\Media\SvgCleaner;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Seo\SocialCards;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\JobActor;
use App\Domain\Support\Security\Operator;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

final class RecordMediaVariants extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        /** @var RecordMediaVariantsInput $input */
        if ($input->actorId() === null) {
            if (Operator::isPresent()) {
                return;
            }

            throw new AuthorizationException('Not permitted to change this file.');
        }

        $user = User::find($input->actorId());
        $media = Media::withTrashed()->findOrFail($input->mediaId);

        if ($user !== null && Gate::forUser($user)->allows('update', $media)) {
            return;
        }

        // Whoever used the image as an item's featured or social image may
        // have its variants made, the share images among them.
        $item = $input->usedBy === null ? null : Content::query()->find($input->usedBy);

        if ($user !== null && $item !== null && Gate::forUser($user)->allows('update', $item) && ShareImageUse::usedBy((string) $media->id, (string) $item->id)) {
            return;
        }

        if ($user !== null && self::choseForSite($user, (string) $media->id)) {
            return;
        }

        throw new AuthorizationException('Not permitted to change this file.');
    }

    /**
     * Whether the image is on one of the site's own cards or its icon, and
     * the person may choose which one is: it needs its sizes whoever may
     * edit the image itself (issue 74).
     */
    private static function choseForSite(User $user, string $mediaId): bool
    {
        $groups = array_keys(array_filter([
            SearchAndSocial::KEY => in_array($mediaId, SocialCards::images(), true),
            SiteIconUse::GROUP => SiteIconUse::chosen() === $mediaId,
        ]));

        foreach ($groups as $group) {
            $ability = app(SettingsRegistry::class)->find($group)?->ability;

            if ($ability !== null && $user->can($ability)) {
                return true;
            }
        }

        return false;
    }

    protected function validate(OperationInput $input): void {}

    protected function perform(OperationInput $input): RecordedVariants
    {
        /** @var RecordMediaVariantsInput $input */
        $media = Media::withTrashed()->lockForUpdate()->findOrFail($input->mediaId);

        if ($media->file_version !== $input->fileVersion) {
            throw new StaleMediaException("Media {$media->id} is now at version {$media->file_version}.");
        }

        if ($input->variants === null) {
            $media->forceFill(['processing' => 'failed', 'processing_error' => $input->error])->save();

            return new RecordedVariants([]);
        }

        // A copy made on request adds itself to the map; a full remake replaces it,
        // and the paths it no longer names are returned for deletion.
        $map = $input->merge ? [...(array) $media->variants, ...$input->variants] : $input->variants;
        $obsolete = $input->merge ? [] : array_values(array_diff(array_column($media->variants, 'path'), array_column($map, 'path')));

        // A theme may draw with the colour, so a page made before it was known is made again (issue 1215).
        $newColour = $input->colour !== null && $input->colour !== (string) $media->colour;

        $media->forceFill([
            'variants' => $map,
            'variant_set' => $input->merge ? $media->variant_set : $input->variantSet,
            'processing' => 'ready',
            'processing_error' => null,
            'colour' => $input->colour ?? $media->colour,
        ])->save();

        // A remake that began before the image was first used so lands
        // without its share images: make them now. Same for the
        // site icon's favicon sizes (issue 388). An SVG has neither.
        $pixels = $media->extension !== SvgCleaner::EXTENSION;
        $needsShare = $pixels && ! isset($map['social']) && ShareImageUse::wanted((string) $media->id);
        $needsIcon = $pixels && ! isset($map['icon-32']) && SiteIconUse::wanted((string) $media->id);

        if ($needsShare || $needsIcon) {
            // On a site that makes copies on request, only the missing extras: the widths are made when asked for.
            GenerateMediaVariants::dispatch((string) $media->id, (int) $media->file_version, JobActor::of($input->actorId()), $input->usedBy, MediaCopies::extraKeys($needsShare, $needsIcon))->afterCommit();
        }

        // Each size is in the srcset of every page that draws it (I-263). A width or thumbnail made on
        // request was already named by those pages, at the same address, so nothing changes for them.
        $namedAlready = $input->merge && MediaCopies::onDemand() && array_filter(array_keys($input->variants), fn (string|int $key): bool => preg_match('/^(w\d+|thumb)$/', (string) $key) !== 1) === [];

        if (! $namedAlready || $newColour) {
            $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::MEDIA, (string) $media->id, [PageTags::media((string) $media->id)]));
        }

        return new RecordedVariants($obsolete);
    }
}
