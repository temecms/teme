<?php

/**
 * Copies the pictures an outside tool's article shows from other sites into
 * the media library, as the token's person, then shows the library's (issue
 * 587). A picture that can't be fetched stays as it was, and the editor's
 * Checks name it. It fetches for three minutes, then hands on what is left;
 * while somebody has unsaved work on the item it waits, for an hour at most.
 * It runs on the long queue, as every download does.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Jobs;

use App\Domain\Cards\OutsidePictures;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\Input\UseLibraryPicturesInput;
use App\Domain\Contents\Operations\UseLibraryPictures;
use App\Domain\ManageApi\Changes\ChangeLog;
use App\Domain\Media\Operations\DownloadImage;
use App\Domain\Media\Operations\Input\DownloadImageInput;
use App\Domain\Media\PictureHosts;
use App\Domain\Support\Security\JobActor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Connection;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Validation\ValidationException;

#[Connection('database-long')]
#[Queue('long')]
final class CopySentPictures implements ShouldQueue
{
    use Queueable;

    /** Seconds of fetching before the rest is handed on. */
    private const int BUDGET = 180;

    /** The minutes between looks while somebody has unsaved work, and how many. */
    private const int WAIT = 10;

    private const int WAITS = 6;

    public int $tries = 2;

    public int $timeout = 300;

    /**
     * @param  array<string, string|null>  $fetched  media IDs by address, null for one that couldn't be fetched
     */
    public function __construct(
        public readonly string $contentId,
        public readonly JobActor $actor,
        public readonly array $fetched = [],
        public readonly int $waited = 0,
    ) {}

    /**
     * The outside pictures the item shows, live or in its draft, that the
     * owner doesn't leave where they are; [] once it is gone.
     *
     * @return list<string>
     */
    public static function wanted(string $contentId): array
    {
        $content = Content::query()->find($contentId, ['id', 'working_revision_id', 'published_revision_id']);
        $found = [];

        foreach (ContentRevision::query()->whereKey(array_filter([$content?->working_revision_id, $content?->published_revision_id]))->get(['id', 'document']) as $revision) {
            array_push($found, ...OutsidePictures::sources((array) $revision->document));
        }

        return app(PictureHosts::class)->without(array_values(array_unique($found)));
    }

    public function handle(DownloadImage $download, UseLibraryPictures $use, ChangeLog $changes): void
    {
        $this->actor->bind();
        $started = microtime(true);
        $fetched = $this->fetched;

        foreach (self::wanted($this->contentId) as $address) {
            if (array_key_exists($address, $fetched)) {
                continue;
            }

            if (microtime(true) - $started > self::BUDGET) {
                self::dispatch($this->contentId, $this->actor, $fetched, $this->waited);

                return;
            }

            try {
                $fetched[$address] = $download->execute(new DownloadImageInput($address, $this->actor->userId, $this->contentId))['mediaId'];
            } catch (ValidationException) {
                $fetched[$address] = null;
            }
        }

        $library = array_filter($fetched, is_string(...));

        if ($library === [] || ! Content::query()->whereKey($this->contentId)->exists()) {
            return;
        }

        $moved = $use->execute(new UseLibraryPicturesInput($this->contentId, $library, $this->actor->userId));

        if ($moved === null) {
            if ($this->waited < self::WAITS) {
                self::dispatch($this->contentId, $this->actor, $fetched, $this->waited + 1)->delay(now()->addMinutes(self::WAIT));
            }

            return;
        }

        $changes->follow($this->contentId, $moved);
    }
}
