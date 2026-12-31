<?php

/**
 * What readers see of someone else (issue 1903), from the People screen: the
 * form of a person with an account or none, and its save through
 * EditProfile. Your own is Your account › Profile.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Users;

use App\Domain\People\Credit;
use App\Domain\People\Operations\EditProfile;
use App\Domain\People\Operations\Input\EditProfileInput;
use App\Domain\People\Pictures\PeoplePictures;
use App\Domain\People\Queries\WritersWithNoAccount;
use App\Domain\Users\Queries\RoleOptions;
use App\Domain\Users\Queries\UserList;
use App\Domain\Users\Roles;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Teme\Contracts\Settings\SettingsReader;

final class PersonProfileController extends Controller
{
    public function edit(Request $request, string $person, WritersWithNoAccount $people, RoleOptions $roles, SettingsReader $settings): Response|RedirectResponse
    {
        $credit = Credit::fromKey($person) ?? abort(404);

        if ($credit->kind === Credit::ACCOUNT && $credit->id === $this->actorId($request)) {
            return to_route('profile.edit');
        }

        $profile = $people->profile($credit) ?? abort(404);

        return Inertia::render('users/profile', [
            'person' => [...$profile, 'key' => $credit->key(), 'role' => $profile['role'] === null ? null : __(Roles::LABELS[$profile['role']] ?? $profile['role'])],
            // Where they are listed, for the way back.
            'peopleHref' => route('users.index', $credit->kind === Credit::PERSON ? ['view' => UserList::WRITERS] : [], false),
            'pictureDefault' => $settings->string(PeoplePictures::GROUP, PeoplePictures::KEY),
            'roles' => $roles->all(),
            'invitationDays' => intdiv((int) config('auth.passwords.invitations.expire'), 60 * 24),
        ]);
    }

    public function update(Request $request, string $person, EditProfile $edit): RedirectResponse
    {
        $credit = Credit::fromKey($person) ?? abort(404);

        /** @var array{name: string, changed: bool} $saved */
        $saved = $edit->execute(new EditProfileInput(
            actorId: $this->actorId($request),
            person: $credit,
            name: $request->string('name')->toString(),
            bio: $request->string('bio')->toString(),
            publicProfile: (array) $request->input('public_profile', []),
            pictureId: $request->filled('picture') ? $request->string('picture')->toString() : null,
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => $saved['changed'] ? __('Saved the profile of :name.', ['name' => $saved['name']]) : __('Nothing had changed.')]);

        return to_route('users.profile.edit', ['person' => $credit->key()]);
    }

    private function actorId(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }
}
