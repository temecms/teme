<?php

/**
 * Makes a copy of the site in the background (issue 1372): the export's
 * files in a folder of its own, then one ZIP of them, then the folder removed
 * and the download sent to the person's inbox.
 *
 * @package Teme
 * @since   4.7.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Export\SiteCopies;

use App\Domain\Backups\Restore\RestoreRoom;
use App\Domain\Export\Operations\ExportSite;
use App\Domain\Export\Operations\Input\ExportSiteInput;
use App\Domain\Inbox\InboxLink;
use App\Domain\Inbox\Operations\Input\SendToInboxInput;
use App\Domain\Inbox\Operations\SendToInbox;
use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Jobs\Operations\FailJob;
use App\Domain\Jobs\Operations\FinishJob;
use App\Domain\Jobs\Operations\Input\FailJobInput;
use App\Domain\Jobs\Operations\Input\FinishJobInput;
use App\Domain\Jobs\Operations\Input\ReportJobProgressInput;
use App\Domain\Jobs\Operations\ReportJobProgress;
use App\Domain\Support\Security\JobActor;
use FilesystemIterator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Connection;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

#[Connection('database-long')]
final class MakeSiteCopy implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Under the long queue's own limit. */
    public int $timeout = 1790;

    public function __construct(public readonly string $trackedJobId, public readonly string $actorId)
    {
        $this->onConnection('database-long')->onQueue('long');
    }

    public function handle(SiteCopies $copies, ExportSite $export, ReportJobProgress $report, FinishJob $finish, SendToInbox $inbox): void
    {
        JobActor::person($this->actorId)->bind();

        $zip = $copies->path($this->trackedJobId) ?? throw new RuntimeException('A copy is named by its job.');
        $folder = substr($zip, 0, -4);
        $writingOnly = (TrackedJob::query()->whereKey($this->trackedJobId)->value('payload')['writing_only'] ?? false) === true;

        try {
            // False once somebody cancelled it.
            if (! $report->execute(new ReportJobProgressInput($this->trackedJobId, total: 2, message: __('Collecting the site’s files.'), actorId: $this->actorId))) {
                return;
            }

            // What an earlier try that was cut off left.
            File::deleteDirectory($folder);
            $export->execute(new ExportSiteInput($folder, actorId: $this->actorId, writingOnly: $writingOnly));

            if (! $report->execute(new ReportJobProgressInput($this->trackedJobId, advancedBy: 1, message: __('Packing them into one file.'), actorId: $this->actorId))) {
                return;
            }

            $this->pack($folder, $zip);
        } finally {
            File::deleteDirectory($folder);
        }

        // One cancelled while it was packed is not kept.
        if (! $finish->execute(new FinishJobInput($this->trackedJobId, __('The download is in the inbox.'), $this->actorId, notify: false))) {
            @unlink($zip);

            return;
        }

        $inbox->execute(new SendToInboxInput(
            recipientId: $this->actorId,
            kind: 'site-copy.ready',
            title: $writingOnly ? __('Your copy of the writing is ready') : __('Your copy of the site is ready'),
            text: __('Download it (:size). It is removed from the server after :days days. Keep it somewhere safe: it holds your drafts.', ['size' => RestoreRoom::size((int) filesize($zip)), 'days' => SiteCopies::KEPT_DAYS]),
            link: new InboxLink('tools.export.download', ['copy' => $this->trackedJobId], SiteCopies::ABILITY),
            actorId: $this->actorId,
        ));
    }

    public function failed(?Throwable $exception): void
    {
        JobActor::person($this->actorId)->bind();

        app(FailJob::class)->execute(new FailJobInput($this->trackedJobId, __('The copy couldn’t be made. The server’s log says why.'), $this->actorId));
    }

    /** One ZIP of the folder, written beside it and moved into place only when whole. */
    private function pack(string $folder, string $zip): void
    {
        $partial = $zip.'.partial';
        @unlink($partial);
        $mask = umask(0077);

        try {
            $archive = new ZipArchive;

            if ($archive->open($partial, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('Teme couldn’t write the ZIP: the disk may be full.');
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
                /** @var SplFileInfo $file */
                $name = str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1));
                $archive->addFile($file->getPathname(), $name);

                // Pictures are compressed already: packing them again only takes time.
                if (str_starts_with($name, 'media/')) {
                    $archive->setCompressionName($name, ZipArchive::CM_STORE);
                }
            }

            if (! $archive->close() || ! @rename($partial, $zip)) {
                throw new RuntimeException('Teme couldn’t finish the ZIP: the disk may be full.');
            }
        } finally {
            umask($mask);
            @unlink($partial);
        }
    }
}
