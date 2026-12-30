<?php

/**
 * Why the updater can't carry out an update on this server now, in words people read: an updater driver the
 * server names but doesn't have, or the sentence the updater recorded the last time it tried its host (no
 * Dokploy API key, no updater image…). Null when nothing is known against it. It reads only.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Queries;

use App\Domain\Updates\Updater\PlatformCheck;
use App\Domain\Updates\Updater\UpdaterPlatforms;

final readonly class UpdaterRefusal
{
    public function __construct(private UpdaterPlatforms $platforms, private PlatformCheck $check, private TemeUpdates $updates) {}

    /**
     * What Tools › Updates says of it, or null. It is `certain` only where no
     * update can run at all, as with a driver this site doesn't have: a host
     * may refuse the updater's check and still take the update (issue 1919).
     * So the last update that went through is named with the refusal, and one
     * that did since the host began to refuse shows it wrong: nothing is said.
     *
     * @return array{words: string, certain: bool, checkedAt: string|null, updatedAt: string|null}|null
     */
    public function shown(): ?array
    {
        $words = $this->sentence();

        if ($words === null) {
            return null;
        }

        if ($this->platforms->unknown()) {
            return ['words' => $words, 'certain' => true, 'checkedAt' => null, 'updatedAt' => null];
        }

        $last = $this->check->last();
        $updated = $this->updates->lastDone();

        return $last === null || ($updated !== null && $updated->greaterThan($last['since']))
            ? null
            : ['words' => $words, 'certain' => false, 'checkedAt' => $last['checkedAt']->toIso8601String(), 'updatedAt' => $updated?->toIso8601String()];
    }

    /**
     * The sentence, in the viewer's language, or null.
     */
    public function sentence(): ?string
    {
        if ($this->platforms->unknown()) {
            $names = $this->platforms->names();

            return $names === []
                ? __('TEME_UPDATER_PLATFORM names “:name”, and this site has no updater driver installed.', ['name' => (string) $this->platforms->shown()])
                : __('TEME_UPDATER_PLATFORM names “:name”, but no installed driver has that name. The installed drivers are :names.', ['name' => (string) $this->platforms->shown(), 'names' => implode(', ', $names)]);
        }

        $sentence = $this->check->sentence();

        // The driver's sentence is in English; each viewer reads it in their own language.
        return $sentence === null ? null : __($sentence);
    }
}
