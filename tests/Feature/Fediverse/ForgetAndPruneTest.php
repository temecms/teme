<?php

declare(strict_types=1);

use App\Domain\Comments\Models\Comment;
use App\Domain\Fediverse\Models\Activity;
use App\Domain\Fediverse\Models\Delivery;
use App\Domain\Fediverse\Models\FediverseObject;
use App\Domain\Fediverse\Models\Follower;
use App\Domain\Fediverse\Models\RemoteActor;
use App\Domain\Fediverse\Operations\ForgetRemoteActor;
use App\Domain\Fediverse\Operations\Input\ForgetRemoteActorInput;
use App\Domain\Fediverse\Operations\Input\PruneFediverseInput;
use App\Domain\Fediverse\Operations\PruneFediverse;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Fediverse\Actors;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->blog = Actors::blog();
    $this->alice = Actors::remote();
    Follower::query()->create(['local_actor_id' => $this->blog->id, 'remote_actor_id' => $this->alice->id, 'since' => now()]);

    $item = lifecycleDraft($this->admin, 'Harbour notes');
    $this->reply = cmComment($item, 'approved', attributes: ['author_name' => 'Alice', 'author_url' => 'https://remote.example/@alice']);
    FediverseObject::query()->create(['uri' => 'https://remote.example/users/alice/statuses/1', 'kind' => FediverseObject::REPLY, 'comment_id' => $this->reply->id, 'remote_actor_id' => $this->alice->id]);

    $this->rows = fn (): array => [RemoteActor::query()->count(), Follower::query()->count(), Comment::query()->whereKey($this->reply->id)->value('author_name')];
});

it('forgets a remote account: its follows, its profile and the author details of its replies', function (): void {
    app(ForgetRemoteActor::class)->execute(new ForgetRemoteActorInput($this->alice->uri, (string) $this->admin->id));

    $reply = Comment::query()->findOrFail($this->reply->id);

    expect(RemoteActor::query()->where('uri', $this->alice->uri)->exists())->toBeFalse()
        ->and(Follower::query()->count())->toBe(0)
        ->and([$reply->author_name, $reply->author_url])->toBe([null, null])
        ->and(FediverseObject::query()->whereKey('https://remote.example/users/alice/statuses/1')->value('remote_actor_id'))->toBeNull();
});

it('forgets nothing for someone who does not manage the fediverse', function (): void {
    $editor = User::factory()->create()->assignRole('editor');
    $before = ($this->rows)();

    foreach ([(string) $editor->id, null] as $actor) {
        expect(fn () => app(ForgetRemoteActor::class)->execute(new ForgetRemoteActorInput($this->alice->uri, $actor)))
            ->toThrow(AuthorizationException::class);
    }

    expect(($this->rows)())->toBe($before);
});

it('prunes remote accounts unseen for 30 days that follow nothing and wrote no reply', function (): void {
    $old = now()->subDays(31);
    $quiet = Actors::remote('https://remote.example/users/quiet', ['fetched_at' => $old]);
    $recent = Actors::remote('https://remote.example/users/recent', ['fetched_at' => now()->subDays(29)]);
    $following = Actors::remote('https://remote.example/users/following', ['fetched_at' => $old]);
    Follower::query()->create(['local_actor_id' => $this->blog->id, 'remote_actor_id' => $following->id, 'since' => $old]);
    $this->alice->update(['fetched_at' => $old]);
    Follower::query()->where('remote_actor_id', $this->alice->id)->delete();

    expect(app(PruneFediverse::class)->execute(new PruneFediverseInput((string) $this->admin->id)))->toBe(1)
        ->and(RemoteActor::query()->pluck('uri')->sort()->values()->all())->toBe([$this->alice->uri, $following->uri, $recent->uri]);

    expect(RemoteActor::query()->whereKey($quiet->id)->exists())->toBeFalse();
});

it('lets the operator prune, and prunes nothing for anyone else', function (): void {
    Actors::remote('https://remote.example/users/quiet', ['fetched_at' => now()->subDays(31)]);
    $editor = User::factory()->create()->assignRole('editor');
    $count = RemoteActor::query()->count();

    foreach ([(string) $editor->id, null] as $actor) {
        expect(fn () => app(PruneFediverse::class)->execute(new PruneFediverseInput($actor)))->toThrow(AuthorizationException::class);
    }

    expect(RemoteActor::query()->count())->toBe($count);

    app()->instance(Elevation::class, new OperatorElevation);
    expect(app(PruneFediverse::class)->execute(new PruneFediverseInput))->toBe(1);
});

it('prunes through teme:fediverse:prune, as the operator', function (): void {
    $quiet = Actors::remote('https://remote.example/users/quiet', ['fetched_at' => now()->subDays(31)]);

    $this->artisan('teme:fediverse:prune')->expectsOutput('Removed 1 remote fediverse account.')->assertSuccessful();

    expect(RemoteActor::query()->whereKey($quiet->id)->exists())->toBeFalse()
        ->and(RemoteActor::query()->whereKey($this->alice->id)->exists())->toBeTrue();
});

it('prunes activities sent over 90 days ago with their deliveries, but for the newest twenty and any still to be delivered (issue 1610)', function (): void {
    $sent = function (int $daysAgo, string $state): string {
        $activity = Activity::query()->create(['local_actor_id' => $this->blog->id, 'type' => 'Create', 'object_uri' => 'https://example.com/'.$daysAgo, 'payload' => [], 'created_at' => now()->subDays($daysAgo)]);
        Delivery::query()->create(['activity_id' => $activity->id, 'inbox_url' => 'https://remote.example/inbox', 'host' => 'remote.example', 'state' => $state, 'next_attempt_at' => now()]);

        return $activity->id;
    };

    $newest = array_map(fn (int $day): string => $sent($day, 'sent'), range(100, 119));
    $waiting = $sent(120, 'queued');
    $sent(121, 'sent');
    $sent(122, 'failed');

    app(PruneFediverse::class)->execute(new PruneFediverseInput((string) $this->admin->id));

    expect(Activity::query()->pluck('id')->all())->toEqualCanonicalizing([...$newest, $waiting])
        ->and(Delivery::query()->count())->toBe(21);

    // More than twenty newer ones: only those over 90 days old go.
    foreach (range(1, 25) as $day) {
        $sent($day, 'sent');
    }

    app(PruneFediverse::class)->execute(new PruneFediverseInput((string) $this->admin->id));

    expect(Activity::query()->count())->toBe(26);
});

it('has teme:fediverse:prune on the daily schedule', function (): void {
    $this->artisan('schedule:list')->expectsOutputToContain('teme:fediverse:prune')->assertSuccessful();

    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'teme:fediverse:prune'));

    expect($event?->expression)->toBe('0 0 * * *');
});
