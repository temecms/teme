<?php

/**
 * Makes a writer with no account an account's person (issue 1903), the
 * other way round from KeepsDepartedWriters: every byline that names them
 * names the account, which takes their address, author page, biography,
 * picture and what their page shows of them. Inside an Operation's
 * perform(), once the account is saved.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People\Operations\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

trait GivesPeopleAccounts
{
    protected function becomeAccount(string $personId, User $user): void
    {
        $person = DB::table('people')->where('id', $personId)->whereNull('user_id')->lockForUpdate()->first(['slug', 'bio', 'picture_media_id', 'public_profile']);

        if ($person === null) {
            throw ValidationException::withMessages(['person' => __('They have an account now, or are no longer credited on anything. Reload the page.')]);
        }

        // Their own first: a slug is one person's or one account's, never both.
        DB::table('people')->where('id', $personId)->update(['user_id' => $user->id, 'name' => null, 'slug' => null, 'bio' => null, 'picture_media_id' => null, 'public_profile' => null, 'updated_at' => now()]);

        $user->slug = (string) $person->slug;
        $user->bio = $person->bio;
        $user->picture_media_id = $person->picture_media_id;
        $user->public_profile = $person->public_profile === null ? null : json_decode((string) $person->public_profile, true);
        $user->save();

        // Their page's address and every redirect to it.
        DB::table('paths')->where('target_type', 'person')->where('target_id', $personId)->update(['target_type' => 'user', 'target_id' => (string) $user->id]);
    }
}
