<?php

/**
 * Removes the archives chosen on Add plugin or Add theme that were never
 * installed (issue 1581): each is kept in the database, and so in every
 * backup, as soon as it is chosen, and only a request that ended took its
 * own away.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions;

use App\Domain\Extensions\Operations\RequestExtensionChange;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class UnusedUploads
{
    /** How long one waits for the person who chose it to install it. */
    public const int KEEP_HOURS = 24;

    /**
     * Deletes those older than a day that no open request and no package
     * waiting to come back from a backup uses; how many.
     */
    public function prune(): int
    {
        return DB::table('extension_uploads')
            ->where('created_at', '<', now()->subHours(self::KEEP_HOURS))
            ->whereNotExists(fn (Builder $open): Builder => $open->selectRaw('1')->from('extension_requests')->whereColumn('extension_requests.upload_id', 'extension_uploads.id')->whereIn('status', RequestExtensionChange::OPEN))
            ->whereNotExists(fn (Builder $waiting): Builder => $waiting->selectRaw('1')->from('restored_extensions')->whereColumn('restored_extensions.upload_id', 'extension_uploads.id')->where('state', RestoredExtensionQueue::PENDING))
            ->delete();
    }
}
