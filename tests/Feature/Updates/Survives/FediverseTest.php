<?php

declare(strict_types=1);

use App\Domain\Fediverse\Models\Activity;
use App\Domain\Fediverse\Models\Delivery;
use App\Domain\Fediverse\Models\FediverseObject;
use App\Domain\Fediverse\Models\Follower;
use App\Domain\Fediverse\Publishing\ContentActivities;
use App\Domain\Fediverse\Publishing\Jobs\DeliverActivity;
use App\Domain\Hooks\HookDispatcher;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Fediverse\Actors;
use Tests\Fixtures\Fediverse\Inbox;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->freezeSecond();
    importResolve(['solo.example' => ['93.184.216.36']]);
    Http::preventStrayRequests();
    Http::fake(['https://solo.example/users/alice/inbox' => Http::response('', 202)]);
    config(['teme.fediverse.deliver_outside_production' => true]);
    $this->seed(RoleSeeder::class);
    $this->author = User::factory()->create()->assignRole('editor');
    $this->blog = Actors::blog();
    Inbox::switch(true);
    ContentActivities::listen(app(HookDispatcher::class));
    $this->alice = Actors::remote('https://solo.example/users/alice', ['shared_inbox_url' => null]);
    Follower::query()->insert(['local_actor_id' => $this->blog->id, 'remote_actor_id' => $this->alice->id, 'since' => now()]);
});

it('delivers a new post to a follower when the update meets the delivery, and marks it sent', function (string $way): void {
    $drill = UpdateDrill::onTheQueue();

    $item = addrPublished($this->author, 'Harbour news');

    expect($drill->run($way))->toBeTrue()
        ->and(array_diff($drill->met, [DeliverActivity::class]))->toBe([]);

    $uri = FediverseObject::query()->where('content_id', $item->id)->value('uri');
    $activity = Activity::query()->where('object_uri', $uri)->where('type', 'Create')->sole();
    $delivery = Delivery::query()->where('activity_id', $activity->id)->sole();
    $posts = Http::recorded(fn (Request $request): bool => $request->url() === 'https://solo.example/users/alice/inbox')->count();

    expect($delivery->state)->toBe('sent')
        ->and($posts)->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());
