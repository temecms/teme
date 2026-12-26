<?php

declare(strict_types=1);

use App\Domain\Jobs\Operations\FinishJob;
use App\Domain\Jobs\Operations\ReportJobProgress;
use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Media\Jobs\RegenerateMediaCopiesBatch;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Models\MediaRegeneration;
use App\Domain\Media\Operations\Input\RegenerateMediaCopiesInput;
use App\Domain\Media\Operations\RecordMediaRegenerationStep;
use App\Domain\Media\Operations\RegenerateMediaCopies;
use App\Domain\Media\StorageKeys;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Settings\SettingsReader;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->author = User::factory()->create()->assignRole('author');
});

/** A picture that has its two warm-up copies and one made on request. */
function regenImage(User $by): Media
{
    $media = mediaUpload($by, mediaJpeg(1600, 900))->refresh();
    test()->get('/storage/media/'.StorageKeys::variant($media->id, 1, $media->name, 'w640'))->assertOk();

    return $media->refresh();
}

it('clears every copy and makes the warm-up ones again, then ends its job', function (): void {
    $media = regenImage($this->author);
    $disk = Storage::disk('media');
    $extra = StorageKeys::variant($media->id, 1, $media->name, 'w640');

    expect(array_keys($media->variants))->toContain('w640', 'w960', 'thumb');
    $disk->assertExists($extra);

    $this->actingAs($this->admin)->withSession(scConfirmed())
        ->post(route('settings.media.copies.regenerate'))
        ->assertRedirect();

    $run = MediaRegeneration::query()->firstOrFail();
    $job = DB::table('tracked_jobs')->where('id', $run->tracked_job_id)->first();

    expect($run->state)->toBe('finished')
        ->and([$run->done, $run->total])->toBe([1, 1])
        ->and($job->state)->toBe('finished')
        ->and(array_keys($media->refresh()->variants))->toEqualCanonicalizing(['w960', 'thumb']);
    $disk->assertMissing($extra);
    $disk->assertExists(StorageKeys::variant($media->id, 1, $media->name, 'w960'));
});

it('leaves an image that has no copies without any, and one that failed alone', function (): void {
    Queue::fake();
    $bare = mediaUpload($this->author, mediaJpeg(1600, 900))->refresh();
    DB::table('media')->where('id', $bare->id)->update(['variants' => '{}']);
    $failed = mediaUpload($this->author, mediaJpeg(1000, 700), 'Failed.jpg')->refresh();
    DB::table('media')->where('id', $failed->id)->update(['processing' => 'failed']);

    $this->actingAs($this->admin)->withSession(scConfirmed())->post(route('settings.media.copies.regenerate'));
    $run = MediaRegeneration::query()->firstOrFail();
    Queue::assertPushed(RegenerateMediaCopiesBatch::class);

    // Run the batch itself, with nothing else queued.
    Queue::fake();
    (new RegenerateMediaCopiesBatch($run->id, JobActor::person((string) $this->admin->id)))
        ->handle(app(RecordMediaRegenerationStep::class), app(ReportJobProgress::class), app(FinishJob::class));

    Queue::assertNotPushed(GenerateMediaVariants::class);
    expect($failed->refresh()->processing)->toBe('failed')
        ->and($run->refresh()->state)->toBe('finished');
});

it('writes nothing when the person may not change the Media settings, or has not confirmed their password', function (): void {
    Queue::fake();

    expect(fn () => app(RegenerateMediaCopies::class)->execute(new RegenerateMediaCopiesInput((string) $this->author->id)))
        ->toThrow(AuthorizationException::class);

    // Not confirmed: the password is asked for, and nothing is started.
    $this->actingAs($this->admin)->post(route('settings.media.copies.regenerate'));

    $this->actingAs($this->author)->withSession(scConfirmed())
        ->post(route('settings.media.copies.regenerate'))->assertForbidden();

    expect(MediaRegeneration::query()->count())->toBe(0)
        ->and(DB::table('tracked_jobs')->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('refuses a second run while one goes, and carries a stopped run on from where it was', function (): void {
    Queue::fake();
    $confirmed = scConfirmed();

    $this->actingAs($this->admin)->withSession($confirmed)->post(route('settings.media.copies.regenerate'))->assertRedirect();
    $first = MediaRegeneration::query()->firstOrFail();

    expect(fn () => app(RegenerateMediaCopies::class)->execute(new RegenerateMediaCopiesInput((string) $this->admin->id)))
        ->toThrow(ValidationException::class);

    $this->actingAs($this->admin)->post(route('settings.media.copies.stop'))->assertRedirect();
    expect(DB::table('tracked_jobs')->where('id', $first->tracked_job_id)->value('state'))->toBe('cancelled');

    $this->actingAs($this->admin)->post(route('settings.media.copies.resume'))->assertRedirect();

    $first->refresh();
    expect(MediaRegeneration::query()->count())->toBe(1)
        ->and(DB::table('tracked_jobs')->where('id', $first->tracked_job_id)->value('state'))->toBe('waiting')
        ->and($first->state)->toBe('running');
    Queue::assertPushed(RegenerateMediaCopiesBatch::class, 2);
});

it('shows the run on Settings › Uploads and images, with how far it is', function (): void {
    Queue::fake();
    $this->actingAs($this->admin)->withSession(scConfirmed())->post(route('settings.media.copies.regenerate'));

    $this->actingAs($this->admin)->get(route('settings.show', ['group' => 'media']))
        ->assertInertia(fn ($page) => $page
            ->where('mediaCopies.canChange', true)
            ->where('mediaCopies.run.state', 'running')
            ->where('mediaCopies.run.done', 0));
});

it('starts from the console, setting the format first', function (): void {
    Queue::fake();

    $this->artisan('teme:media:regenerate', ['--format' => 'original'])->assertSuccessful();

    expect(app(SettingsReader::class)->string('media', 'copy_format'))->toBe('original')
        ->and(MediaRegeneration::query()->count())->toBe(1);

    $this->artisan('teme:media:regenerate', ['--format' => 'bmp'])->assertFailed();
});

it('lists a thumb address for an image with no copies, and none for one whose original can\'t be read', function (): void {
    $bare = mediaUpload($this->author, mediaJpeg(1200, 800))->refresh();
    DB::table('media')->where('id', $bare->id)->update(['variants' => '{}']);
    $failed = mediaUpload($this->author, mediaJpeg(1000, 700), 'Failed.jpg')->refresh();
    DB::table('media')->where('id', $failed->id)->update(['variants' => '{}', 'processing' => 'failed']);

    $rows = collect($this->actingAs($this->admin)->getJson(route('media.more'))->assertOk()->json('rows'))->keyBy('id');

    expect($rows[$bare->id]['thumbUrl'])->toContain(StorageKeys::variant($bare->id, 1, $bare->name, 'thumb'))
        ->and($rows[$bare->id]['processing'])->not->toBe('pending')
        ->and($rows[$failed->id]['thumbUrl'])->toBeNull();
});
