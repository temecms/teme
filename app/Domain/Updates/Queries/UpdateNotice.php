<?php

/**
 * What Home says about a release waiting for this site, for someone who may update (issue 1002): the newest
 * release, whether any release waiting fixes a security problem, and a one-line summary. A person may hide it
 * until a newer release; a security one is never hidden. It reads only.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Queries;

use App\Domain\Preferences\Queries\PreferencesFor;
use App\Domain\Updates\Release;
use App\Domain\Updates\ReleaseNotes;
use App\Domain\Updates\TemeVersion;
use App\Models\User;
use Illuminate\Support\Str;

final readonly class UpdateNotice
{
    public function __construct(private UpdateState $state) {}

    /**
     * The notice for this person, or null when they may not update, nothing is waiting, or they hid this release.
     *
     * @return array{version: string, security: bool, summary: string, url: string}|null
     */
    public function forUser(User $viewer): ?array
    {
        if (! $viewer->can('updates.manage')) {
            return null;
        }

        $waiting = $this->state->newer();

        if ($waiting === []) {
            return null;
        }

        $newest = $waiting[0];
        $security = array_any($waiting, fn (Release $release): bool => $release->security);
        $hidden = (string) (PreferencesFor::user($viewer)['updates.hidden_version'] ?? '');

        // Hiding lasts until a newer release, and a security release can't be hidden.
        if (! $security && $hidden !== '' && TemeVersion::compare($newest->version, $hidden) <= 0) {
            return null;
        }

        return [
            'version' => $newest->version,
            'security' => $security,
            'summary' => $security ? '' : $this->summary($newest),
            'url' => route('tools.updates.index'),
        ];
    }

    /** The first line the notes say, shortened. */
    private function summary(Release $release): string
    {
        foreach (ReleaseNotes::outline($release->notes) as $block) {
            $line = $block['paragraphs'][0] ?? $block['items'][0] ?? null;

            if ($line !== null && $line !== '') {
                return Str::limit($line, 140);
            }
        }

        return '';
    }
}
