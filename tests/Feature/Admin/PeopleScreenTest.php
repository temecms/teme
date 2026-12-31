<?php

declare(strict_types=1);

use App\Domain\Support\Security\DeniedElevation;
use App\Domain\Support\Security\Elevation;
use App\Domain\Users\Operations\Input\InviteUserInput;
use App\Domain\Users\Operations\Input\ResendInvitationInput;
use App\Domain\Users\Operations\InviteUser;
use App\Domain\Users\Operations\ResendInvitation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-14 09:00:00'));

    // Emails of their own: the search reads them, and a made-up one such as beahan@example.com is found by "bea".
    $this->admin = User::factory()->create(['name' => 'Ada Admin', 'email' => 'ada@example.com'])->assignRole('administrator');
    $this->author = User::factory()->create(['name' => 'Bea Author', 'email' => 'bea@example.com'])->assignRole('author');
    $this->editor = User::factory()->create(['name' => 'Eve Editor', 'email' => 'eve@example.com'])->assignRole('editor');
    $this->suspended = User::factory()->suspended()->create(['name' => 'Sam Suspended', 'email' => 'sam@example.com'])->assignRole('author');

    // Ivy is invited as the screen invites, so the log names Ada and a link is held.
    $this->withElevation();
    $result = app(InviteUser::class)->execute(new InviteUserInput(name: 'Ivy Invited', email: 'ivy@example.com', role: 'contributor', actorId: (string) $this->admin->id, deliver: false));
    $this->invited = User::query()->findOrFail($result['userId']);
    $this->app->instance(Elevation::class, new DeniedElevation);

    $this->confirmed = ['auth.password_confirmed_at' => now()->getTimestamp()];
    $this->screen = fn (array $query = []) => $this->actingAs($this->admin)->get(route('users.index', $query));
});

it('shows every view, always, in order, each counted as its list is: invitations only under Invited, and counts each role in the view', function (): void {
    ($this->screen)()
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('users/index')
            ->where('view', 'all')
            ->where('tabs', [
                ['key' => 'all', 'label' => 'All', 'count' => 4],
                ['key' => 'suspended', 'label' => 'Suspended', 'count' => 1],
                ['key' => 'invited', 'label' => 'Invited', 'count' => 1],
                ['key' => 'writers', 'label' => 'Writers with no account', 'count' => 0],
            ])
            ->where('roleCounts', ['administrator' => 1, 'editor' => 1, 'author' => 2, 'contributor' => 0]));

    ($this->screen)(['view' => 'invited'])->assertInertia(fn (Assert $page) => $page
        ->where('roleCounts', ['administrator' => 0, 'editor' => 0, 'author' => 0, 'contributor' => 1]));
});

it('finds people by name, email or author slug, in every view, and counts the matches (issue 1209)', function (string $search, string $view, array $names, array $counts): void {
    $this->author->forceFill(['email' => 'pen_name@example.com', 'slug' => 'harbour-reporter'])->save();

    ($this->screen)(['view' => $view, 'search' => $search])->assertInertia(fn (Assert $page) => $page
        ->where('search', trim($search))
        ->where('users', fn ($users): bool => collect($users)->pluck('name')->all() === $names)
        ->where('tabs', fn ($tabs): bool => collect($tabs)->pluck('count')->all() === $counts)
        ->where('paging.total', count($names)));
})->with([
    'a name, whatever its case' => ['bea', 'all', ['Bea Author'], [1, 0, 0, 0]],
    'an email' => ['PEN_name@', 'all', ['Bea Author'], [1, 0, 0, 0]],
    'a slug' => ['harbour-rep', 'all', ['Bea Author'], [1, 0, 0, 0]],
    'spaces around it' => ['  sam ', 'suspended', ['Sam Suspended'], [1, 1, 0, 0]],
    'someone who is only invited, from All' => ['ivy', 'all', [], [0, 0, 1, 0]],
    'someone who is only invited, from Invited' => ['ivy', 'invited', ['Ivy Invited'], [0, 0, 1, 0]],
    'a wildcard is only itself' => ['%', 'all', [], [0, 0, 0, 0]],
    'an underscore is only itself' => ['n_n', 'all', ['Bea Author'], [1, 0, 0, 0]],
]);

it('narrows a view to a role, with the search (issue 1209)', function (): void {
    ($this->screen)(['view' => 'suspended', 'role' => 'author'])->assertInertia(fn (Assert $page) => $page
        ->where('view', 'suspended')
        ->where('role', 'author')
        ->where('users', fn ($users): bool => collect($users)->pluck('name')->all() === ['Sam Suspended']));

    // Each role's count is of the search, whichever role is chosen; the views' are of both.
    ($this->screen)(['role' => 'editor', 'search' => 'e'])->assertInertia(fn (Assert $page) => $page
        ->where('users', fn ($users): bool => collect($users)->pluck('name')->all() === ['Eve Editor'])
        ->where('tabs.0.count', 1)
        ->where('tabs.2.count', 0)
        ->where('roleCounts.author', 2));
});

it('ignores a role, a search and a page that are not one', function (array $query): void {
    ($this->screen)($query)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('role', '')
        ->where('search', '')
        ->has('users', 4));
})->with([
    'a role that is not one' => [['role' => 'owner']],
    'lists' => [['view' => ['all'], 'role' => ['author'], 'search' => ['x'], 'page' => ['2']]],
    'spaces' => [['search' => '   ']],
]);

it('lists the people of the view asked for, by name, All for a view that is not one, and a role for an address kept from when it was a view', function (string $asked, string $view, string $role, array $names): void {
    ($this->screen)(['view' => $asked])->assertInertia(fn (Assert $page) => $page
        ->where('view', $view)
        ->where('role', $role)
        ->where('users', fn ($users): bool => collect($users)->pluck('name')->all() === $names));
})->with([
    'all' => ['all', 'all', '', ['Ada Admin', 'Bea Author', 'Eve Editor', 'Sam Suspended']],
    'a role, its suspended member too' => ['author', 'all', 'author', ['Bea Author', 'Sam Suspended']],
    'a role only an invitation has' => ['contributor', 'all', 'contributor', []],
    'suspended' => ['suspended', 'suspended', '', ['Sam Suspended']],
    'invited' => ['invited', 'invited', '', ['Ivy Invited']],
    'a view that is not one' => ['owners', 'all', '', ['Ada Admin', 'Bea Author', 'Eve Editor', 'Sam Suspended']],
]);

it('tells each invitation when it was sent, by whom, and until when its link works', function (): void {
    // A second administrator sends Ivy's again a day later: the first sender stays hers.
    $other = User::factory()->create(['name' => 'Oli Other'])->assignRole('administrator');
    $this->travel(1)->days();
    app(ResendInvitation::class)->execute(new ResendInvitationInput((string) $this->invited->id, (string) $other->id));
    // Made with no log entry and no link, as the operator's or a pruned one can be.
    User::factory()->invited()->create(['name' => 'Kim Unlogged', 'email' => 'kim@example.com'])->assignRole('author');

    ($this->screen)(['view' => 'invited'])->assertInertia(fn (Assert $page) => $page
        ->where('users.0.name', 'Ivy Invited')
        ->where('users.0.invitedAt', CarbonImmutable::parse('2026-10-14 09:00:00')->toIso8601String())
        ->where('users.0.invitedBy', 'Ada Admin')
        ->where('users.0.linkWorksUntil', CarbonImmutable::parse('2026-10-22 09:00:00')->toIso8601String())
        ->where('users.1.name', 'Kim Unlogged')
        ->where('users.1.invitedBy', null)
        ->where('users.1.linkWorksUntil', null));

    // Past the link's seven days: it no longer works.
    $this->travel(8)->days();
    // The first request after the clock jumps is answered with a redirect to its own address.
    ($this->screen)(['view' => 'invited'])->assertRedirect();

    ($this->screen)(['view' => 'invited'])->assertInertia(fn (Assert $page) => $page
        ->where('users.0.name', 'Ivy Invited')
        ->where('users.0.linkWorksUntil', null));
});

it('offers every account, and never an invitation, as whom to give content to, whatever the view', function (): void {
    ($this->screen)(['role' => 'contributor'])->assertInertia(fn (Assert $page) => $page
        ->where('invitationDays', 7)
        // Everyone is read only once the delete dialog asks (issue 1210).
        ->missing('reassignOptions')
        ->reloadOnly('reassignOptions', fn (Assert $reload) => $reload->where('reassignOptions', [
            ['value' => $this->admin->id, 'label' => 'Ada Admin'],
            ['value' => $this->author->id, 'label' => 'Bea Author'],
            ['value' => $this->editor->id, 'label' => 'Eve Editor'],
            ['value' => $this->suspended->id, 'label' => 'Sam Suspended'],
        ])));
});

it('sends a new invitation to the Invited view, naming the address', function (): void {
    $this->actingAs($this->admin)->withSession($this->confirmed)->from(route('users.index'))
        ->post(route('users.store'), ['name' => 'New Person', 'email' => ' New@Example.com ', 'role' => 'author'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index', ['view' => 'invited']))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Invitation sent to new@example.com.']);
});

it('answers 423 and adds nobody when an invitation asks in place and the password was not confirmed lately', function (): void {
    $this->actingAs($this->admin)->from(route('users.index'))
        ->post(route('users.store'), ['name' => 'Noor New', 'email' => 'noor@example.com', 'role' => 'author'], ['X-Teme-Ask-In-Place' => '1'])
        ->assertStatus(423);

    expect(User::query()->where('email', 'noor@example.com')->exists())->toBeFalse();
});

it('still sends the person to the password page when the form does not ask in place', function (): void {
    $this->actingAs($this->admin)->from(route('users.index'))
        ->post(route('users.store'), ['name' => 'Noor New', 'email' => 'noor@example.com', 'role' => 'author'])
        ->assertRedirect(route('password.confirm'));
});

it('says what a role change did, on the view the page was on', function (string $who, string $role, string $type, string $message): void {
    $person = $who === 'Bea' ? $this->author : $this->invited;

    $this->actingAs($this->admin)->withSession($this->confirmed)->from(route('users.index', ['role' => 'author']))
        ->put(route('users.role.update', ['user' => $person->id]), ['role' => $role])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index', ['role' => 'author']))
        ->assertInertiaFlash('toast', ['type' => $type, 'message' => $message]);
})->with([
    'a person' => ['Bea', 'editor', 'success', 'Role changed. Bea Author is now an editor and was signed out everywhere.'],
    'a person, to a role without a vowel first' => ['Bea', 'contributor', 'success', 'Role changed. Bea Author is now a contributor and was signed out everywhere.'],
    'an invitation' => ['Ivy', 'administrator', 'success', 'Role changed. Ivy Invited will be an administrator once they accept.'],
    'nothing changed' => ['Bea', 'author', 'info', 'Bea Author is already an author.'],
]);

it('answers on All when the page was not on one of its views', function (string $from): void {
    $this->actingAs($this->admin)->withSession($this->confirmed)->from($from)
        ->post(route('users.suspension.store', ['user' => $this->author->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index'));
})->with([
    'no view' => ['/admin/users'],
    'a view that is not one' => ['/admin/users?view=https://elsewhere.example'],
    'another screen' => ['/admin/posts?view=author'],
]);

it('sends an invitation again, naming the address and saying the old link no longer works', function (): void {
    $this->actingAs($this->admin)->from(route('users.index', ['view' => 'invited']))
        ->post(route('users.invitation.store', ['user' => $this->invited->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index', ['view' => 'invited']))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Sent the invitation to ivy@example.com again. The old link no longer works.']);
});

it('revokes an invitation from the Invited view without asking for the password, naming the address', function (): void {
    $this->actingAs($this->admin)->from(route('users.index', ['view' => 'invited']))
        ->delete(route('users.invitation.destroy', ['user' => $this->invited->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index', ['view' => 'invited']))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Revoked the invitation to ivy@example.com.']);

    expect(User::query()->whereKey($this->invited->id)->exists())->toBeFalse();
});

it('refuses to revoke an account, with the reason, and keeps it', function (): void {
    $this->actingAs($this->admin)->from(route('users.index'))
        ->delete(route('users.invitation.destroy', ['user' => $this->author->id]))
        ->assertSessionHasErrors(['user' => 'Only a pending invitation can be revoked.']);

    expect(User::query()->whereKey($this->author->id)->exists())->toBeTrue();
});

it('forbids revoking to anyone without users.manage, and keeps the invitation', function (): void {
    $this->actingAs($this->editor)
        ->delete(route('users.invitation.destroy', ['user' => $this->invited->id]))
        ->assertForbidden();

    expect(User::query()->whereKey($this->invited->id)->exists())->toBeTrue();
});

it('lists people a page at a time, counting every one, and holds a page past the end to the last (issue 1210)', function (): void {
    foreach (range(10, 31) as $n) {
        User::factory()->create(['name' => "Writer {$n}"])->assignRole('author');
    }

    $read = 0;
    // Everyone but the person signed in, whom the admin's frame reads by itself.
    User::retrieved(function (User $user) use (&$read): void {
        $read += $user->is($this->admin) ? 0 : 1;
    });

    // Bea, Sam and the 22: 24 authors, 10 a page.
    ($this->screen)(['role' => 'author', 'page' => '2'])->assertInertia(fn (Assert $page) => $page
        ->where('tabs.0', ['key' => 'all', 'label' => 'All', 'count' => 24])
        ->has('users', 10)
        ->where('users.0.name', 'Writer 18')
        ->where('paging.number', 2)
        ->where('paging.last', 3)
        ->where('paging.from', 11)
        ->where('paging.to', 20)
        ->where('paging.total', 24));

    // The page's ten, never everyone.
    expect($read)->toBe(10);

    ($this->screen)(['role' => 'author', 'page' => '99'])->assertInertia(fn (Assert $page) => $page
        ->has('users', 4)
        ->where('paging.number', 3));
    ($this->screen)(['page' => 'x'])->assertInertia(fn (Assert $page) => $page->where('paging.number', 1));
});

it('answers an action on the page it was on (issue 1210)', function (string $from, array $to): void {
    $this->actingAs($this->admin)->withSession($this->confirmed)->from($from)
        ->post(route('users.suspension.store', ['user' => $this->author->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('users.index', $to));
})->with([
    'a role, a search and a page' => ['/admin/users?role=author&search=bea%20a&page=3', ['role' => 'author', 'search' => 'bea a', 'page' => 3]],
    'a view and a page' => ['/admin/users?view=suspended&page=3', ['view' => 'suspended', 'page' => 3]],
    'a role from when it was a view' => ['/admin/users?view=author', ['role' => 'author']],
    'a page of All' => ['/admin/users?page=2', ['page' => 2]],
    'the first page' => ['/admin/users?page=1', []],
    'no number' => ['/admin/users?page=https://elsewhere.example', []],
]);
