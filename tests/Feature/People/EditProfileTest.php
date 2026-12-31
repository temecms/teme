<?php

/**
 * Tests changing what readers see of someone else from People (issue 1903): an account's
 * and a writer's with none, who may, what is told and recorded, and a writer invited who
 * keeps everything they had.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Addresses\PathProjection;
use App\Domain\Contents\Models\Content;
use App\Domain\Inbox\Models\InboxItem;
use App\Domain\People\Credit;
use App\Domain\People\Credits;
use App\Domain\Site\ArticleViews;
use App\Domain\Users\Operations\DeleteUser;
use App\Domain\Users\Operations\Input\DeleteUserInput;
use App\Domain\Users\Operations\Input\RevokeInvitationInput;
use App\Domain\Users\Operations\RevokeInvitation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\People\Credited;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->admin = User::factory()->create(['name' => 'Rowan Hale'])->assignRole('administrator');
    $this->mara = User::factory()->create(['name' => 'Mara Lind', 'email' => 'mara@example.com'])->assignRole('author');
    app(PathProjection::class)->syncUser($this->mara);
    $this->hanne = Credited::guest('Hanne Brandt', 'hanne-brandt', 'Hanne, 58, lives in Leeds.');
    $this->picture = pageImage($this->admin, 400, 400);
    $this->values = [
        'name' => 'Hanne B. Brandt', 'bio' => 'Hanne writes about bread.', 'picture' => $this->picture->id,
        'public_profile' => ['role' => 'Food writer', 'coverage' => 'Bread', 'links' => [['label' => 'Site', 'url' => 'https://example.org/hanne'], ['label' => '', 'url' => '']]],
    ];
    $this->save = fn (string $person, array $values = [], ?User $as = null) => $this->actingAs($as ?? $this->admin)->put(route('users.profile.update', ['person' => $person]), [...$this->values, ...$values]);
    $this->by = function (): Content {
        $article = addrPublished($this->mara, 'Rye bread');
        DB::table('content_bylines')->insert(['content_id' => $article->id, 'person_id' => $this->hanne, 'position' => 0]);

        return $article->refresh();
    };
});

it('changes a writer’s with no account, and shows it on their articles and their page', function (): void {
    $article = ($this->by)();

    ($this->save)("person:{$this->hanne}")->assertSessionHasNoErrors()->assertRedirect(route('users.profile.edit', ['person' => "person:{$this->hanne}"]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Saved the profile of Hanne B. Brandt.']);

    $author = app(ArticleViews::class)->published($article)->authors[0];

    expect($author->name)->toBe('Hanne B. Brandt')->and($author->bio)->toBe('Hanne writes about bread.')
        ->and($author->picture['alt'] ?? null)->toBe('Hanne B. Brandt')
        ->and($author->role)->toBe('Food writer')->and($author->coverage)->toBe('Bread')->and($author->links[0]->url)->toBe('https://example.org/hanne');
    addrGet('/author/hanne-brandt/')->assertOk()->assertSee('Hanne B. Brandt')->assertSee('Hanne writes about bread.')->assertDontSee('lives in Leeds');

    // The form has it again; empty values take each one off.
    $this->get(route('users.profile.edit', ['person' => "person:{$this->hanne}"]))->assertInertia(fn (Assert $page) => $page
        ->component('users/profile')
        ->where('person.publicProfile.links', [['label' => 'Site', 'url' => 'https://example.org/hanne']])
        ->where('person.pictureId', $this->picture->id)->where('person.articles', 1)
        ->where('person.authorPage.path', '/author/hanne-brandt/')->where('person.email', null));
    ($this->save)("person:{$this->hanne}", ['bio' => '', 'picture' => '', 'public_profile' => []])->assertSessionHasNoErrors();
    expect((array) DB::table('people')->where('id', $this->hanne)->first(['bio', 'picture_media_id', 'public_profile']))->toBe(['bio' => null, 'picture_media_id' => null, 'public_profile' => null]);
});

it('changes an account’s, tells them who did, records it, and leaves how they sign in alone', function (): void {
    ($this->save)("user:{$this->mara->id}", ['name' => 'Mara L. Lind', 'email' => 'taken@example.com', 'role' => 'administrator'])->assertSessionHasNoErrors();
    $mara = $this->mara->refresh();

    expect($mara->only(['name', 'bio', 'email', 'picture_media_id']))->toBe(['name' => 'Mara L. Lind', 'bio' => 'Hanne writes about bread.', 'email' => 'mara@example.com', 'picture_media_id' => $this->picture->id])
        ->and($mara->public_profile['role'])->toBe('Food writer')
        ->and($mara->getRoleNames()->all())->toBe(['author'])
        ->and(InboxItem::query()->where('user_id', $mara->id)->sole()->body['title'])->toBe('Rowan Hale changed your profile');
    $event = DB::table('security_events')->where('type', 'user.profile_changed')->sole();
    expect((int) $event->user_id)->toBe($mara->id)->and(json_decode((string) $event->context, true))->toBe(['by' => $this->admin->id]);

    $this->get(route('users.profile.edit', ['person' => "user:{$mara->id}"]))->assertInertia(fn (Assert $page) => $page
        ->component('users/profile')->where('person.name', 'Mara L. Lind')->where('person.email', 'mara@example.com')->where('person.role', 'Author'));

    // Saved as it was: nothing is told or recorded again.
    ($this->save)("user:{$this->mara->id}", ['name' => 'Mara L. Lind'])->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Nothing had changed.']);
    expect(InboxItem::query()->count())->toBe(1)->and(DB::table('security_events')->where('type', 'user.profile_changed')->count())->toBe(1);
});

it('is for whoever manages people, never for your own profile, and says what is wrong under each field', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    ($this->save)("person:{$this->hanne}", as: $editor)->assertForbidden();
    $this->actingAs($editor)->get(route('users.profile.edit', ['person' => "person:{$this->hanne}"]))->assertForbidden();

    $this->actingAs($this->admin)->get(route('users.profile.edit', ['person' => "user:{$this->admin->id}"]))->assertRedirect(route('profile.edit'));
    ($this->save)("user:{$this->admin->id}")->assertSessionHasErrors('user');

    ($this->save)("person:{$this->hanne}", ['name' => ' ', 'bio' => str_repeat('a', 1001)])->assertSessionHasErrors(['name', 'bio']);
    ($this->save)("person:{$this->hanne}", ['picture' => 'nothing'])->assertSessionHasErrors('picture');
    ($this->save)("person:{$this->hanne}", ['public_profile' => ['links' => [['label' => 'Site', 'url' => 'javascript:alert(1)']]]])->assertSessionHasErrors('public_profile.links.0.url');
    expect(DB::table('people')->where('id', $this->hanne)->value('name'))->toBe('Hanne Brandt');

    foreach (['user:999999', 'person:01k9zq5s1d4x2m7n8p0r3t6v9w'] as $nobody) {
        $this->get(route('users.profile.edit', ['person' => $nobody]))->assertNotFound();
    }
});

it('lists the writers with no account in a view of their own, by name, found by a search', function (): void {
    ($this->by)();
    Credited::guest('Jonah Fisk', 'jonah-fisk');

    $this->actingAs($this->admin)->get('/admin/users?view=writers')->assertInertia(fn (Assert $page) => $page
        ->where('view', 'writers')->where('users', [])
        ->where('writers', [
            ['id' => $this->hanne, 'name' => 'Hanne Brandt', 'articles' => 1, 'picture' => null],
            ['id' => DB::table('people')->where('slug', 'jonah-fisk')->value('id'), 'name' => 'Jonah Fisk', 'articles' => 0, 'picture' => null],
        ])
        ->where('tabs.3', ['key' => 'writers', 'label' => 'Writers with no account', 'count' => 2])
        ->where('paging.total', 2));
    $this->get('/admin/users?view=writers&search=jonah')->assertInertia(fn (Assert $page) => $page->has('writers', 1)->where('tabs.3.count', 1));
});

it('invites a writer who keeps their articles, page and profile, and gives them back when the invitation is revoked', function (): void {
    Notification::fake();
    $article = ($this->by)();
    ($this->save)("person:{$this->hanne}", ['name' => 'Hanne Brandt']);

    $this->withSession(['auth.password_confirmed_at' => now()->getTimestamp()])->post(route('users.store'), ['name' => 'Hanne Brandt', 'email' => 'hanne@example.com', 'role' => 'author', 'person' => $this->hanne])->assertSessionHasNoErrors();
    $user = User::query()->where('email', 'hanne@example.com')->sole();

    expect($user->only(['slug', 'bio', 'picture_media_id']))->toBe(['slug' => 'hanne-brandt', 'bio' => 'Hanne writes about bread.', 'picture_media_id' => $this->picture->id])
        ->and($user->public_profile['role'])->toBe('Food writer')
        ->and(app(Credits::class)->forItems([$article->id => $this->mara->id])[$article->id])->toEqual([Credit::account($user->id)])
        ->and(DB::table('paths')->where('path', 'author/hanne-brandt')->get(['target_type', 'target_id', 'is_current'])->map(fn (object $row): array => (array) $row)->all())->toBe([['target_type' => 'user', 'target_id' => (string) $user->id, 'is_current' => true]]);
    addrGet('/author/hanne-brandt/')->assertOk()->assertSee('Hanne writes about bread.');

    $this->withElevation();
    app(RevokeInvitation::class)->execute(new RevokeInvitationInput((string) $user->id, (string) $this->admin->id));
    $person = DB::table('people')->where('id', $this->hanne)->sole();
    expect($person->user_id)->toBeNull()->and($person->name)->toBe('Hanne Brandt')->and($person->slug)->toBe('hanne-brandt')
        ->and($person->picture_media_id)->toBe($this->picture->id)->and(json_decode((string) $person->public_profile, true)['role'])->toBe('Food writer');
    addrGet('/author/hanne-brandt/')->assertOk()->assertSee('Hanne writes about bread.');
});

it('keeps the picture and profile of an account that is deleted with their articles', function (): void {
    addrPublished($this->mara, 'Harbour news');
    ($this->save)("user:{$this->mara->id}", ['name' => 'Mara Lind']);
    $this->withElevation();

    app(DeleteUser::class)->execute(new DeleteUserInput((string) $this->mara->id, (string) $this->admin->id, (string) $this->admin->id));

    $kept = DB::table('people')->where('name', 'Mara Lind')->sole();
    expect($kept->picture_media_id)->toBe($this->picture->id)->and(json_decode((string) $kept->public_profile, true)['coverage'])->toBe('Bread');
});
