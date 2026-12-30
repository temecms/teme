<?php

/**
 * What the people a page credits chose to show of themselves, read when a
 * template first asks for anyone's, for everyone named so far at once: a
 * list of thirty cards whose bylines show a role costs one statement, and
 * one that shows only names costs none (issue 1904). Kept for one request.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People;

use App\Domain\Site\ViewModels\ProfileLink;
use Illuminate\Support\Facades\DB;

final class PublicProfiles
{
    /** @var array<int, true> the accounts named on the page and not yet read */
    private array $named = [];

    /** @var array<int, array{role: ?string, coverage: ?string, links: list<ProfileLink>}> */
    private array $read = [];

    /** Notes accounts a page names, so the first question reads them all. */
    public function named(int ...$accounts): void
    {
        foreach ($accounts as $account) {
            if (! isset($this->read[$account])) {
                $this->named[$account] = true;
            }
        }
    }

    /**
     * An account's role, coverage and links, each empty when not filled in.
     *
     * @return array{role: ?string, coverage: ?string, links: list<ProfileLink>}
     */
    public function of(int $account): array
    {
        if (! isset($this->read[$account])) {
            $this->named[$account] = true;
            $stored = DB::table('users')->whereIn('id', array_keys($this->named))->pluck('public_profile', 'id');

            foreach (array_keys($this->named) as $id) {
                $profile = is_string($stored[$id] ?? null) ? json_decode($stored[$id], true) : null;
                $this->read[$id] = PublicProfile::shown(is_array($profile) ? $profile : []);
            }

            $this->named = [];
        }

        return $this->read[$account];
    }
}
