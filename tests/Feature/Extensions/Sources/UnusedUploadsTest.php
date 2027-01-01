<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * An archive as Add plugin stores it, chosen this many hours ago; its ID.
 */
function unusedUpload(string $package, int $hours = 30): string
{
    $id = strtolower((string) Str::ulid());
    DB::table('extension_uploads')->insert([
        'id' => $id, 'file_name' => 'x.zip', 'size' => 3, 'sha256' => str_repeat('a', 64), 'package' => $package, 'version' => '1.0.0', 'bytes' => 'zip', 'created_at' => now()->subHours($hours),
    ]);

    return $id;
}

it('removes an archive chosen a day ago and never installed, and keeps those still wanted (issue 1581)', function (): void {
    unusedUpload('acme/left');
    unusedUpload('acme/today', 2);
    $ended = unusedUpload('acme/ended');
    $open = unusedUpload('acme/open');
    $restoring = unusedUpload('acme/restoring');

    foreach ([[$ended, 'done'], [$open, 'waiting']] as [$upload, $status]) {
        DB::table('extension_requests')->insert([
            'id' => strtolower((string) Str::ulid()), 'action' => 'install', 'kind' => 'plugin', 'package' => 'acme/x', 'source_kind' => 'upload', 'upload_id' => $upload, 'status' => $status, 'requested_at' => now(),
        ]);
    }

    DB::table('restored_extensions')->insert([
        'id' => strtolower((string) Str::ulid()), 'run_id' => '01jolderrun00000000000000', 'package' => 'acme/restoring', 'kind' => 'plugin', 'action' => 'install',
        'constraint' => '1.0.0', 'source_kind' => 'upload', 'upload_id' => $restoring, 'state' => 'pending', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->artisan('teme:extensions:prune-uploads')->expectsOutputToContain('Removed 2 unused uploads.')->assertSuccessful();

    expect(DB::table('extension_uploads')->pluck('package')->all())->toEqualCanonicalizing(['acme/today', 'acme/open', 'acme/restoring']);
});

it('runs every day', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'teme:extensions:prune-uploads'));

    expect($event?->expression)->toBe('0 0 * * *');
});
