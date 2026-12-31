<?php

/**
 * The pictures of other sites in an article an outside tool sends (issue
 * 587): whether its token may have them copied into the library, asked
 * before the article is saved, and the copying, queued once it is.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\Cards\OutsidePictures;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\ManageApi\Jobs\CopySentPictures;
use App\Domain\Media\PictureHosts;
use App\Domain\Support\Security\JobActor;

final readonly class SentPictures
{
    public function __construct(private PictureHosts $hosts) {}

    /**
     * Returns when the caller may send the outside pictures this document
     * adds to the revision it is based on: every one is on a site the owner
     * leaves alone, or the token and its person may add media.
     *
     * @param  array<mixed>  $document
     * @param  string|null  $basedOn  the revision it replaces, or null for a new item
     *
     * @throws ManageApiProblem
     */
    public function check(ApiCaller $caller, array $document, ?string $basedOn = null): void
    {
        $sent = $this->hosts->without(OutsidePictures::sources($document));

        if ($sent === [] || self::mayAdd($caller)) {
            return;
        }

        $kept = $basedOn === null ? [] : OutsidePictures::sources((array) ContentRevision::query()->whereKey($basedOn)->value('document'));

        if (array_diff($sent, $kept) !== []) {
            throw ManageApiProblem::invalid(['body' => __('It shows pictures from other sites, which Teme copies into the media library. This token, or its person, may not add media: allow that, or leave the pictures out.')]);
        }
    }

    /**
     * Queues the copying of what the item now shows from other sites; call it once the item is saved.
     */
    public function copy(ApiCaller $caller, string $contentId): void
    {
        if (self::mayAdd($caller) && CopySentPictures::wanted($contentId) !== []) {
            CopySentPictures::dispatch($contentId, JobActor::person($caller->personId));
        }
    }

    private static function mayAdd(ApiCaller $caller): bool
    {
        return $caller->may(ApiAbility::MediaWrite) && $caller->person()?->can('media.upload') === true;
    }
}
