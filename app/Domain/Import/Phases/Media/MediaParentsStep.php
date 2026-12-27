<?php

/**
 * After posts and pages (I-553): each imported attachment's item records
 * the post or page WordPress uploaded it to as its Uploaded for, never
 * overwritten. Its old attachment page needs no row: one rule answers them
 * all from the import map (RedirectLookup::oldAttachmentPage()). Two hundred
 * a job, in the map's order; a run carried on runs it again and finds
 * nothing left.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Phases\Media;

use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\RunsInMediaPass;
use App\Domain\Import\Phases\StepPhase;
use App\Domain\Import\Phases\StepResult;
use App\Domain\Import\Source\SourceReader;
use App\Domain\Media\Operations\AttachImportedMedia;
use App\Domain\Media\Operations\Input\AttachImportedMediaInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class MediaParentsStep implements RunsInMediaPass, StepPhase
{
    public const int PAGE = 200;

    public function key(): string
    {
        return 'media-parents';
    }

    public function order(): int
    {
        // After posts and pages (500), before the second pass (600).
        return 590;
    }

    public function label(): string
    {
        return 'Media’s posts and pages';
    }

    public function runsIn(ImportRunKind $kind): bool
    {
        return true;
    }

    public function run(ImportContext $context, SourceReader $reader, ?string $cursor): StepResult
    {
        // Each attachment's item, and its parent's item if the posts phase brought it.
        $rows = DB::select(<<<'SQL'
            SELECT a.object_id, a.teme_id AS media_id, a.facts->>'duplicate' AS duplicate, m.uploaded_for, c.id AS parent_id
            FROM import_map a
            JOIN media m ON m.id = a.teme_id
            LEFT JOIN import_map p ON p.source_id = a.source_id AND p.object_type = 'post'
                AND p.object_id = (a.facts->>'parent') COLLATE "C" AND p.teme_id IS NOT NULL
            LEFT JOIN contents c ON c.id = p.teme_id
            WHERE a.source_id = ? AND a.object_type = 'attachment' AND a.teme_id IS NOT NULL AND a.object_id > ?
            ORDER BY a.object_id
            LIMIT ?
            SQL, [$context->sourceId, $cursor ?? '', self::PAGE]);

        foreach ($rows as $row) {
            if ($row->parent_id === null) {
                continue;
            }

            // An item a person or another attachment made wasn't uploaded for this post.
            if ($row->uploaded_for === null && $row->duplicate !== 'true') {
                try {
                    app(AttachImportedMedia::class)->execute(new AttachImportedMediaInput((string) $row->media_id, (string) $row->parent_id, $context->actorId()));
                } catch (ValidationException) {
                    // The post was deleted since this job read it.
                }
            }
        }

        return count($rows) < self::PAGE
            ? StepResult::done()
            : StepResult::continueAt((string) $rows[count($rows) - 1]->object_id);
    }
}
