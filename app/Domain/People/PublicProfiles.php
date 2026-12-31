<?php

/**
 * What the people a page credits chose to show of themselves, read when a
 * template first asks for anyone's, for everyone named so far at once: a
 * list of thirty cards whose bylines show a role costs one statement, and
 * one that shows only names costs none (issue 1904). An account is named by
 * its ID as a number, and a person with no account by theirs as text (issue
 * 1903), which costs one statement more. Kept for one request.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People;

use App\Domain\Site\ViewModels\ProfileLink;
use Illuminate\Support\Facades\DB;

final class PublicProfiles
{
    /** @var array<int|string, true> those named on the page and not yet read */
    private array $named = [];

    /** @var array<int|string, array{role: ?string, coverage: ?string, links: list<ProfileLink>}> */
    private array $read = [];

    /** Notes people a page names, so the first question reads them all. */
    public function named(int|string ...$people): void
    {
        foreach ($people as $person) {
            if (! isset($this->read[$person])) {
                $this->named[$person] = true;
            }
        }
    }

    /**
     * A person's role, coverage and links, each empty when not filled in.
     *
     * @return array{role: ?string, coverage: ?string, links: list<ProfileLink>}
     */
    public function of(int|string $person): array
    {
        if (! isset($this->read[$person])) {
            $this->named[$person] = true;
            $accounts = array_filter(array_keys($this->named), is_int(...));
            $guests = array_filter(array_keys($this->named), is_string(...));
            $stored = [
                ...($accounts === [] ? [] : ['users' => DB::table('users')->whereIn('id', $accounts)->pluck('public_profile', 'id')]),
                ...($guests === [] ? [] : ['people' => DB::table('people')->whereIn('id', $guests)->pluck('public_profile', 'id')]),
            ];

            foreach (array_keys($this->named) as $id) {
                $raw = $stored[is_int($id) ? 'users' : 'people'][$id] ?? null;
                $profile = is_string($raw) ? json_decode($raw, true) : null;
                $this->read[$id] = PublicProfile::shown(is_array($profile) ? $profile : []);
            }

            $this->named = [];
        }

        return $this->read[$person];
    }
}
