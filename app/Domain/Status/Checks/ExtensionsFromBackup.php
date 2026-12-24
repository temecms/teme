<?php

/**
 * Says when plugins or themes a restored backup listed couldn't be fetched
 * again (issue 643): a private source without its key, a package removed
 * upstream, or a source this server doesn't allow. A package installed since,
 * or asked for again and still on its way, is no longer listed.
 *
 * @package Teme
 * @since   1.12.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Status\Checks;

use App\Domain\Extensions\Queries\ExtensionsScreen;
use App\Domain\Extensions\RequestStatus;
use App\Domain\Extensions\RestoredExtensionQueue;
use App\Domain\Status\StatusBanner;
use App\Domain\Status\StatusCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final readonly class ExtensionsFromBackup implements StatusCheck
{
    public function __construct(private ExtensionsScreen $extensions) {}

    /**
     * The check's stable key, matched by Home's summary rows.
     *
     * @since 1.12.0
     */
    public function key(): string
    {
        return 'extensions-from-backup';
    }

    public function ability(): string
    {
        return 'extensions.install';
    }

    /**
     * @since 1.12.0
     */
    public function label(): string
    {
        return __('Plugins and themes from the backup');
    }

    public function banner(): ?StatusBanner
    {
        $missing = $this->missing();

        if ($missing === []) {
            return null;
        }

        $names = implode(', ', array_slice($missing, 0, 5)).(count($missing) > 5 ? ', …' : '');
        $message = count($missing) === 1
            ? __(':names, listed in the backup this site was restored from, couldn’t be fetched again. Install it again from another source, or leave it out.', ['names' => $names])
            : __(':count plugins and themes listed in the backup this site was restored from couldn’t be fetched again: :names. Install them again from another source, or leave them out.', ['count' => count($missing), 'names' => $names]);

        return new StatusBanner('warning', $message, __('See the install requests'), route('plugins.index'), 40);
    }

    /**
     * The packages the last restore asked for that couldn't come back (refused, failed or cancelled) and are
     * neither installed nor asked for again since, by name.
     *
     * @return list<string>
     */
    private function missing(): array
    {
        if (! Schema::hasTable('restored_extensions')) {
            return [];
        }

        $installed = array_keys($this->extensions->folderPackages());
        $names = [];
        // A restore replaces the list of the one before; it goes when the package is installed again.
        $rows = DB::table('restored_extensions')
            ->where('restored_extensions.run_id', 'not like', RestoredExtensionQueue::UPDATES.'%')
            ->leftJoin('extension_requests', 'extension_requests.id', '=', 'restored_extensions.request_id')
            ->where(fn ($query) => $query
                ->where('restored_extensions.state', RestoredExtensionQueue::FAILED)
                ->orWhereIn('extension_requests.status', [RequestStatus::Failed->value, RequestStatus::Cancelled->value]))
            ->orderBy('restored_extensions.created_at')
            ->get(['restored_extensions.package', 'restored_extensions.created_at']);

        foreach ($rows as $row) {
            $package = (string) $row->package;

            if (in_array($package, $installed, true)) {
                continue;
            }

            // Asked for again, or finished, since the restore asked.
            $later = DB::table('extension_requests')
                ->where('package', $package)
                ->where('requested_at', '>', $row->created_at)
                ->whereIn('status', [RequestStatus::Requested->value, RequestStatus::Running->value, RequestStatus::Waiting->value, RequestStatus::Done->value])
                ->exists();

            if (! $later) {
                $names[$package] = $package;
            }
        }

        return array_values($names);
    }
}
