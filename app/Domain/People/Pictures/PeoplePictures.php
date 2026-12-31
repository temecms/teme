<?php

/**
 * The picture each account has on the public site: the one they uploaded, or
 * else, when Settings › Sign-in chooses Gravatar, Teme's own copy of their
 * Gravatar. An account with neither has none, and a theme draws its initials.
 * Addresses are made now from the site's own address (rule 9).
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People\Pictures;

use App\Domain\Users\Queries\PersonPictures;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\SettingsReader;

final class PeoplePictures
{
    /** The group and key of the setting, and its two values. */
    public const string GROUP = 'profiles';

    public const string KEY = 'pictures';

    public const string INITIALS = 'initials';

    public const string GRAVATAR = 'gravatar';

    public function __construct(
        private readonly SettingsReader $settings,
        private readonly PersonPictures $own,
        private readonly GravatarPictures $gravatar,
    ) {}

    /**
     * Each person's public picture as an address and its alt text, keyed as they are named; one with none is left out.
     *
     * @param  array<int|string, string>  $names  an account's ID as a number, or the ID of a person with no account as text (issue 1903) => their name, the alt text
     *
     * @return array<int|string, array{url: string, alt: string}>
     */
    public function for(array $names): array
    {
        $pictures = [];

        foreach ($this->own->forPeople(array_values(array_filter(array_keys($names), is_string(...)))) as $id => $url) {
            $pictures[$id] = ['url' => $url, 'alt' => $names[$id]];
        }

        // Only an account has an email address to ask Gravatar with.
        $names = array_filter($names, is_int(...), ARRAY_FILTER_USE_KEY);

        if ($names === []) {
            return $pictures;
        }

        foreach ($this->own->for(array_keys($names)) as $id => $url) {
            $pictures[$id] = ['url' => $url, 'alt' => $names[$id]];
        }

        if ($this->settings->string(self::GROUP, self::KEY) !== self::GRAVATAR) {
            return $pictures;
        }

        $missing = array_values(array_diff(array_keys($names), array_keys($pictures)));

        if ($missing === []) {
            return $pictures;
        }

        foreach (DB::table('users')->whereIn('id', $missing)->whereNotNull('email')->get(['id', 'email']) as $user) {
            $hash = GravatarPictures::hashOf((string) $user->email);

            // Asked of Gravatar only when the picture itself is first fetched, never while a page is drawn; known to have none, it is left out.
            if ($this->gravatar->known($hash) !== false) {
                $pictures[(int) $user->id] = ['url' => rtrim(url('/'), '/').'/_teme/picture/'.$hash, 'alt' => $names[(int) $user->id]];
            }
        }

        return $pictures;
    }

    /**
     * Whether an account on this site has this hash for its email address, and Gravatar is the chosen default: the only hashes Teme fetches.
     */
    public function mayFetch(string $hash): bool
    {
        return $this->settings->string(self::GROUP, self::KEY) === self::GRAVATAR
            && DB::table('users')->whereNotNull('email')->whereRaw("encode(sha256(convert_to(lower(btrim(email)), 'UTF8')), 'hex') = ?", [$hash])->exists();
    }
}
