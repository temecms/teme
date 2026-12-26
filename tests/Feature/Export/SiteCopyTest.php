<?php

/**
 * Tools › Export (issue 1372): who may take a copy of the site, what it
 * holds, where its download goes, and when it leaves the server.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Export\Operations\ExportSite;
use App\Domain\Export\Operations\Input\ExportSiteInput;
use App\Domain\Export\SiteCopies\MakeSiteCopy;
use App\Domain\Export\SiteCopies\SiteCopies;
use App\Domain\Jobs\JobState;
use App\Domain\Jobs\Models\TrackedJob;
use App\Domain\Jobs\Operations\CancelJob;
use App\Domain\Jobs\Operations\Input\CancelJobInput;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
    Queue::fake();
    $this->admin = User::factory()->create(['email' => 'ada@example.com'])->assignRole('administrator');
    $this->fresh = fn (User $person) => $this->actingAs($person)->withSession(['auth.password_confirmed_at' => time()]);
    $this->ask = fn (string $part = 'everything') => ($this->fresh)($this->admin)->from('/admin/tools')->post('/admin/tools/export', ['part' => $part]);
    $this->make = function (): string {
        $id = (string) TrackedJob::query()->latest('created_at')->value('id');
        app()->call([new MakeSiteCopy($id, (string) $this->admin->id), 'handle']);

        return $id;
    };
    $this->names = function (string $id): array {
        $zip = new ZipArchive;
        $zip->open((string) app(SiteCopies::class)->path($id));
        $names = array_map(fn (int $at): string => (string) $zip->getNameIndex($at), range(0, $zip->numFiles - 1));
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->close();
        sort($names);

        return [$names, $manifest];
    };
});

it('is for whoever may take a copy, an administrator, and asks for the password', function (): void {
    foreach (['editor', 'author'] as $role) {
        $person = User::factory()->create()->assignRole($role);
        ($this->fresh)($person)->post('/admin/tools/export', ['part' => 'everything'])->assertForbidden();
        ($this->fresh)($person)->get('/admin/tools/export/sizes')->assertForbidden();
        ($this->fresh)($person)->get('/admin/tools/export/01jb2zq8v3k7n4w5x6y7z8a9bc/download')->assertForbidden();
    }

    // With no password lately, it is asked for in place, and nothing starts.
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => 0])->post('/admin/tools/export', ['part' => 'everything'], ['X-Teme-Ask-In-Place' => '1', 'X-Inertia' => 'true'])->assertStatus(423);
    expect(TrackedJob::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('makes everything into one ZIP in the background, and sends its download to the inbox', function (): void {
    ($this->ask)()->assertRedirect('/admin/tools');
    Queue::assertPushed(MakeSiteCopy::class, fn (MakeSiteCopy $job): bool => $job->queue === 'long' && $job->connection === 'database-long');

    $id = ($this->make)();
    [$names, $manifest] = ($this->names)($id);

    expect($names)->toContain('manifest.json', 'people.ndjson', 'contents.ndjson', 'media.ndjson', 'settings.ndjson', 'teme-types.json')
        ->and($manifest['format'])->toBe('teme-export')
        ->and(TrackedJob::query()->find($id)->state)->toBe(JobState::Finished)
        // Only the ZIP is left, readable by Teme's user alone.
        ->and(array_map(basename(...), glob(app(SiteCopies::class)->folder().'/*')))->toBe(["{$id}.zip"])
        ->and(substr(sprintf('%o', fileperms((string) app(SiteCopies::class)->path($id))), -3))->toBe('600');

    $item = DB::table('inbox_items')->where('user_id', $this->admin->id)->sole();
    expect($item->kind)->toBe('site-copy.ready')->and(json_encode($item))->toContain('tools.export.download');

    ($this->fresh)($this->admin)->get("/admin/tools/export/{$id}/download")->assertOk()->assertHeader('content-type', 'application/zip')
        ->assertHeader('cache-control', 'no-store, private');
    expect(DB::table('security_events')->where('type', 'export.downloaded')->count())->toBe(1);
});

it('leaves everything but the writing out when only that was asked for, and says so inside', function (): void {
    ($this->ask)('writing');
    [$names, $manifest] = ($this->names)(($this->make)());

    expect($names)->toBe(['bylines.ndjson', 'contents.ndjson', 'manifest.json', 'teme-types.json', 'terms.ndjson'])
        ->and(collect($manifest['left_out'])->pluck('why'))->toContain('This copy was asked for with only the writing in it.');
});

it('never lets a person write an export anywhere but in the copies’ own folder', function (): void {
    foreach ([sys_get_temp_dir().'/teme-copy-elsewhere', app(SiteCopies::class)->folder().'/../elsewhere', app(SiteCopies::class)->folder()] as $folder) {
        expect(fn () => app(ExportSite::class)->execute(new ExportSiteInput($folder, actorId: (string) $this->admin->id)))->toThrow(AuthorizationException::class)
            ->and(file_exists(sys_get_temp_dir().'/teme-copy-elsewhere'))->toBeFalse();
    }
});

it('makes one copy at a time', function (): void {
    ($this->ask)();
    ($this->ask)()->assertInertiaFlash('toast.type', 'error');

    expect(TrackedJob::query()->where('kind', 'site-copy')->count())->toBe(1);
});

it('stops when it was cancelled, leaving nothing', function (): void {
    ($this->ask)();
    app(CancelJob::class)->execute(new CancelJobInput((string) TrackedJob::query()->value('id'), (string) $this->admin->id));
    ($this->make)();

    expect(glob(app(SiteCopies::class)->folder().'/*'))->toBe([])
        ->and(DB::table('inbox_items')->where('kind', 'site-copy.ready')->count())->toBe(0);
});

it('takes a copy off the server after seven days, and says so to a late download', function (): void {
    ($this->ask)();
    $id = ($this->make)();
    $path = (string) app(SiteCopies::class)->path($id);

    touch($path, now()->subDays(6)->getTimestamp());
    $this->artisan('teme:site-copies:prune')->assertSuccessful();
    expect(is_file($path))->toBeTrue();

    // What a run that was cut off left goes after a day.
    $left = app(SiteCopies::class)->folder().'/.half.partial-1';
    mkdir($left);
    file_put_contents($left.'/people.ndjson', '{}');
    touch($left, now()->subDays(2)->getTimestamp());
    touch($path, now()->subDays(8)->getTimestamp());
    ($this->fresh)($this->admin)->get("/admin/tools/export/{$id}/download")->assertRedirect('/admin/tools');
    $this->artisan('teme:site-copies:prune')->assertSuccessful();
    expect(is_file($path))->toBeFalse()->and(is_dir($left))->toBeFalse();
});

it('opens the question at Export’s own address, and weighs both choices', function (): void {
    ($this->fresh)($this->admin)->get('/admin/tools/export')->assertRedirect('/admin/tools?copy=1');

    $sizes = ($this->fresh)($this->admin)->get('/admin/tools/export/sizes')->assertOk()->json();
    expect($sizes['everything'])->toBeGreaterThanOrEqual($sizes['writing']);
});
