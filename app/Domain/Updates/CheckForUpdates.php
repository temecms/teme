<?php

/**
 * Asks GitHub for Teme's releases once and records the answer (I-?? draft), unless this server has switched the check off.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates;

use App\Domain\Updates\Operations\AskForReleaseCheck;
use App\Domain\Updates\Operations\Input\RecordReleaseCheckInput;
use App\Domain\Updates\Operations\Input\RecordReleaseWordsInput;
use App\Domain\Updates\Operations\RecordReleaseCheck;
use App\Domain\Updates\Operations\RecordReleaseWords;
use App\Domain\Updates\Queries\UpdateState;
use App\Domain\Updates\WhatsNew\WhatsNew;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class CheckForUpdates
{
    /** The most newer releases whose own words are fetched, the newest first, as many as the page shows. */
    public const int MOST_WORDS = 10;

    public function __construct(
        private GitHubReleases $github,
        private RecordReleaseCheck $record,
        private RecordReleaseWords $words,
        private UpdateState $state,
        private AnnounceNewReleases $announce,
    ) {}

    /**
     * Asks and records; null, having asked nothing, when the check is off.
     */
    public function run(): ?ReleaseCheck
    {
        if (config('teme.updates.check') !== true) {
            return null;
        }

        // Whoever pressed Check now is answered by this look.
        AskForReleaseCheck::answered();
        $before = array_column($this->state->newerSummaries(), 'version');
        $check = $this->github->ask($this->state->check()['etag'] ?? null);
        $token = config('teme.updates.token');
        $this->record->execute(new RecordReleaseCheckInput($check, CarbonImmutable::now(), is_string($token) && $token !== ''));

        // A release that wasn't waiting before this check is announced to those who may update.
        $appeared = array_reverse(array_values(array_filter($this->state->newerSummaries(), fn (array $release): bool => ! in_array($release['version'], $before, true))));

        if ($appeared !== []) {
            $this->announce->send($appeared);
        }

        $this->fetchWords();

        return $check;
    }

    /**
     * What each newer release says of itself (issue 1918), once for each:
     * kept here, so whoever opens the page asks this site alone.
     */
    private function fetchWords(): void
    {
        $versions = array_column($this->state->newerSummaries(), 'version');
        $waiting = DB::table('teme_release_words')->whereIn('version', $versions)->whereNull('words')->where('tries', '<', WhatsNew::MOST_TRIES)->pluck('source', 'version');

        foreach (array_slice($versions, 0, self::MOST_WORDS) as $version) {
            if (isset($waiting[$version])) {
                $this->words->execute(new RecordReleaseWordsInput($version, $this->github->words((string) $waiting[$version])));
            }
        }
    }
}
