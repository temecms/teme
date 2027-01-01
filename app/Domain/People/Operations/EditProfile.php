<?php

/**
 * Changes what readers see of someone else (issue 1903): their name,
 * picture, biography, role line, coverage line and links, for whoever may
 * manage people. The person may have an account, who is told in their inbox
 * and can change it back, or have none. An account's email address, password
 * and role are never changed here, and your own profile is Your account's.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\People\Operations;

use App\Domain\Cache\Footprints;
use App\Domain\Contents\AuthorSort;
use App\Domain\Inbox\InboxLink;
use App\Domain\Inbox\Operations\Input\SendToInboxInput;
use App\Domain\Inbox\Operations\SendToInbox;
use App\Domain\People\Credit;
use App\Domain\People\Operations\Input\EditProfileInput;
use App\Domain\People\PublicProfile;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Operations\Concerns\ManagesUsers;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;
use Teme\Contracts\People\PersonChanged;

final class EditProfile extends BaseOperation
{
    use ManagesUsers;

    public function __construct(private readonly SendToInbox $inbox) {}

    protected function authorize(OperationInput $input): void
    {
        $this->authorizeUserManagement($input->actorId());
    }

    protected function validate(OperationInput $input): void
    {
        /** @var EditProfileInput $input */
        if ($input->person->kind === Credit::ACCOUNT) {
            $this->refuseSelf($input->actorId(), $input->person->id, __('Change your own profile in Your account.'));
        }

        Validator::make(
            ['name' => trim($input->name), 'bio' => trim($input->bio), 'picture' => $input->pictureId],
            [
                'name' => ['required', 'string', 'max:255'],
                'bio' => ['nullable', 'string', 'max:1000'],
                'picture' => ['nullable', 'string'],
            ],
            ['name.required' => __('Give the person a name.')],
        )->validate();

        // One already theirs stays, though it was put in the trash since.
        if ($input->pictureId !== null && $input->pictureId !== $this->row($input->person)->picture_media_id) {
            Validator::make(
                ['picture' => $input->pictureId],
                ['picture' => [Rule::exists('media', 'id')->where('kind', 'image')->whereNull('deleted_at')]],
                ['picture.exists' => __('Choose an image from Media.')],
            )->validate();
        }

        $problems = PublicProfile::problems(PublicProfile::clean($input->publicProfile));

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * @return array{name: string, changed: bool}
     */
    protected function perform(OperationInput $input): array
    {
        /** @var EditProfileInput $input */
        $account = $input->person->kind === Credit::ACCOUNT;
        $before = $this->row($input->person, lock: true);
        $profile = PublicProfile::clean($input->publicProfile);
        $bio = trim($input->bio);
        $after = ['name' => trim($input->name), 'bio' => $bio === '' ? null : $bio, 'picture_media_id' => $input->pictureId, 'public_profile' => $profile === [] ? null : $profile];
        $held = ['name' => $before->name, 'bio' => $before->bio, 'picture_media_id' => $before->picture_media_id, 'public_profile' => $before->public_profile === null ? null : json_decode((string) $before->public_profile, true)];
        $done = ['name' => $after['name'], 'changed' => $after != $held];

        if (! $done['changed']) {
            return $done;
        }

        DB::table($account ? 'users' : 'people')->where('id', $input->person->id)->update([
            ...$after,
            'public_profile' => $after['public_profile'] === null ? null : json_encode($after['public_profile'], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        if ($account && $after['name'] !== $held['name']) {
            // As UpdateProfile does: the lists' author sort follows, and a rename is no change to their content.
            DB::table('contents')->where('author_id', (int) $input->person->id)->update(['author_sort' => AuthorSort::of($after['name'])]);
        }

        $shown = $account ? Footprints::person(User::query()->findOrFail($input->person->id)) : Footprints::guest($input->person->id);
        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::PERSON, $input->person->id, $shown));

        app(SecurityLog::class)->record(SecurityEventType::ProfileChangedForThem, $account ? (int) $input->person->id : null, context: [
            ...($account ? [] : ['person' => $input->person->id]),
            'by' => $input->actorId() === null ? 'operator' : (int) $input->actorId(),
        ]);

        if ($account) {
            $this->tell($input);
        }

        return $done;
    }

    /**
     * Tells an account's person who changed what readers see of them, and
     * the plugins that hear of it.
     */
    private function tell(EditProfileInput $input): void
    {
        $by = $input->actorId() === null ? null : User::query()->whereKey($input->actorId())->value('name');

        $this->inbox->execute(new SendToInboxInput(
            recipientId: $input->person->id,
            kind: 'users.profile-changed',
            title: is_string($by) ? __(':name changed your profile', ['name' => $by]) : __('Your profile was changed'),
            text: __('What readers see of you: your name, picture, biography, title, what you cover and links. You can change any of it back.'),
            link: new InboxLink('profile.edit'),
            actorId: $input->actorId(),
        ));

        $id = $input->person->id;
        $name = trim($input->name);
        $actorId = $input->actorId();
        $this->notifyAfterCommit(PersonChanged::class, fn (): PersonChanged => new PersonChanged($id, $name, $actorId));
    }

    /**
     * What is kept of them now; refused when there is no such account, or no
     * such person without one.
     *
     * @return object{name: string, bio: string|null, picture_media_id: string|null, public_profile: string|null}&stdClass
     */
    private function row(Credit $person, bool $lock = false): object
    {
        $query = $person->kind === Credit::ACCOUNT
            ? DB::table('users')->where('id', (int) $person->id)
            : DB::table('people')->where('id', $person->id)->whereNull('user_id');

        /** @var (object{name: string, bio: string|null, picture_media_id: string|null, public_profile: string|null}&stdClass)|null $row */
        $row = $query->when($lock, fn ($q) => $q->lockForUpdate())->first(['name', 'bio', 'picture_media_id', 'public_profile']);

        return $row ?? throw ValidationException::withMessages(['person' => __("There's no such person: :id.", ['id' => $person->id])]);
    }
}
