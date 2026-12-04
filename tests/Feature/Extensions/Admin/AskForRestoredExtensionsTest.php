<?php

declare(strict_types=1);

use App\Domain\Extensions\Operations\AskForNextRestoredExtension;
use App\Domain\Extensions\Operations\AskForRestoredExtensions;
use App\Domain\Extensions\Operations\Input\AskForNextRestoredExtensionInput;
use App\Domain\Extensions\Operations\Input\AskForRestoredExtensionsInput;
use App\Domain\Extensions\RestoredExtensionQueue;
use App\Domain\Status\Checks\ExtensionsFromBackup;
use App\Domain\Support\Security\DeniedElevation;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

require_once __DIR__.'/support.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    // What the old server's folder held: two packages asked for, one source that can't be used again, one dependency.
    $this->project = [
        'require' => ['acme/hello' => '^1.0', 'acme/skin' => '^2.0', 'acme/private' => '*'],
        'extra' => ['teme' => ['sources' => ['acme/hello' => 'packagist', 'acme/skin' => 'packagist', 'acme/private' => 'upload']]],
    ];
    $this->lock = ['packages' => [
        ['name' => 'acme/hello', 'version' => '1.4.2', 'type' => 'teme-plugin'],
        ['name' => 'acme/skin', 'version' => '2.0.1', 'type' => 'teme-theme'],
        ['name' => 'acme/private', 'version' => '3.0.0', 'type' => 'teme-plugin'],
        ['name' => 'acme/helper', 'version' => '1.0.0', 'type' => 'library'],
    ]];
    $this->ask = fn (): array => app(AskForRestoredExtensions::class)->execute(new AskForRestoredExtensionsInput('01jrestoredrun0000000000000', $this->project, $this->lock));
});

afterEach(function (): void {
    $root = config('teme.extensions.path');

    if (is_string($root) && str_contains($root, 'teme-ext-admin-')) {
        File::deleteDirectory($root);
    }
});

it('asks for the backup’s plugins and themes one at a time, each at its locked version, and runs nothing (issue 643)', function (): void {
    $root = extFolder();
    Process::fake();

    $result = ($this->ask)();
    $first = DB::table('extension_requests')->where('status', 'requested')->get();

    // Only one request may be open: the first is asked for, the next waits its turn.
    expect($result['asked'])->toBe(['acme/hello', 'acme/skin'])
        ->and($first->pluck('package')->all())->toBe(['acme/hello'])
        ->and($first[0]->action)->toBe('install')
        ->and($first[0]->kind)->toBe('plugin')
        ->and($first[0]->constraint)->toBe('1.4.2')
        ->and($first[0]->source_kind)->toBe('packagist')
        ->and($first[0]->status)->toBe('requested')
        ->and(DB::table('restored_extensions')->where('state', 'pending')->pluck('package')->all())->toBe(['acme/skin']);

    // Nothing is asked while that one is open; when it ends, the installer's pass asks for the next.
    expect(app(AskForNextRestoredExtension::class)->execute(new AskForNextRestoredExtensionInput))->toBeNull();
    DB::table('extension_requests')->update(['status' => 'done', 'finished_at' => now()]);
    $next = app(AskForNextRestoredExtension::class)->execute(new AskForNextRestoredExtensionInput);
    $skin = DB::table('extension_requests')->where('id', $next)->first();

    expect($skin->package)->toBe('acme/skin')
        ->and($skin->kind)->toBe('theme')
        ->and($skin->constraint)->toBe('2.0.1')
        ->and(app(AskForNextRestoredExtension::class)->execute(new AskForNextRestoredExtensionInput))->toBeNull()
        // The web process wrote no code and ran no Composer: the installer does that, when it runs.
        ->and(array_values(array_diff(scandir($root) ?: [], ['.', '..'])))->toBe(['current', 'releases'])
        ->and(glob($root.'/releases/*/vendor/acme'))->toBe([]);

    Process::assertNothingRan();
});

it('records a package it can’t ask for as failed, saying why, and Status lists it', function (): void {
    extFolder();

    $result = ($this->ask)();
    $failed = DB::table('restored_extensions')->where('package', 'acme/private')->first();
    $banner = app(ExtensionsFromBackup::class)->banner();

    expect($result['refused'])->toHaveKey('acme/private')
        ->and($failed->state)->toBe('failed')
        ->and($failed->error)->toBe('That upload is gone. Upload the archive again.')
        ->and($failed->run_id)->toBe('01jrestoredrun0000000000000')
        ->and($banner?->level)->toBe('warning')
        ->and($banner?->message)->toContain('acme/private')->not->toContain('acme/hello');
});

it('lists a package the installer couldn’t fetch, until it is installed or asked for again', function (): void {
    extFolder();
    ($this->ask)();
    $hello = DB::table('extension_requests')->where('package', 'acme/hello')->value('id');

    expect(app(ExtensionsFromBackup::class)->banner()?->message)->not->toContain('acme/hello');

    DB::table('extension_requests')->where('id', $hello)->update(['status' => 'failed', 'error' => 'Composer couldn’t find acme/hello.', 'finished_at' => now()]);

    expect(app(ExtensionsFromBackup::class)->banner()?->message)->toContain('acme/hello', 'acme/private');

    extRequestRow('requested', ['package' => 'acme/hello', 'requested_at' => now()->addSecond()]);

    expect(app(ExtensionsFromBackup::class)->banner()?->message)->not->toContain('acme/hello')->toContain('acme/private');
});

it('keeps what the server has at the version the backup lists, and asks again only for what differs', function (): void {
    extFolder(['acme/hello' => ['type' => 'teme-plugin', 'version' => '1.4.2'], 'acme/skin' => ['type' => 'teme-theme', 'version' => '1.0.0']]);

    $result = ($this->ask)();

    expect($result['kept'])->toBe(1)
        ->and($result['asked'])->toBe(['acme/skin'])
        ->and(DB::table('extension_requests')->where('package', 'acme/skin')->value('action'))->toBe('update');
});

it('writes nothing when it isn’t the operator who asks, and leaves what waits as it is', function (): void {
    extFolder();
    $waiting = strtolower((string) Str::ulid());
    DB::table('restored_extensions')->insert([
        'id' => $waiting, 'run_id' => '01jolderrun00000000000000', 'package' => 'acme/waiting', 'kind' => 'plugin', 'action' => 'install',
        'constraint' => '1.0.0', 'source_kind' => 'packagist', 'state' => 'pending', 'created_at' => now(), 'updated_at' => now(),
    ]);
    app()->instance(Elevation::class, new DeniedElevation);

    expect(fn () => ($this->ask)())->toThrow(AuthorizationException::class)
        ->and(fn () => app(AskForNextRestoredExtension::class)->execute(new AskForNextRestoredExtensionInput))->toThrow(AuthorizationException::class)
        ->and(DB::table('extension_requests')->count())->toBe(0)
        ->and(DB::table('restored_extensions')->pluck('state', 'package')->all())->toBe(['acme/waiting' => 'pending']);
});

it('never asks Packagist for a package from another source: the installer’s own record of the source wins over an update row', function (): void {
    extFolder();
    $source = strtolower((string) Str::ulid());
    DB::table('extension_sources')->insert(['id' => $source, 'kind' => 'git', 'label' => 'Acme', 'url' => 'https://git.example.com/acme/hello.git', 'created_at' => now(), 'updated_at' => now()]);
    extRequestRow('done', ['package' => 'acme/hello', 'action' => 'install', 'source_kind' => 'git', 'source_id' => $source, 'requested_at' => now()->subDays(3)]);
    // An older Teme's update, wrongly recorded as Packagist.
    extRequestRow('done', ['package' => 'acme/hello', 'action' => 'update', 'source_kind' => 'packagist', 'requested_at' => now()->subDay()]);
    $this->project['extra']['teme']['sources']['acme/hello'] = 'git';

    ($this->ask)();
    $row = DB::table('restored_extensions')->where('package', 'acme/hello')->first();

    expect($row->source_kind)->toBe('git')
        ->and($row->source_id)->toBe($source)
        ->and(DB::table('extension_requests')->where('package', 'acme/hello')->where('status', 'requested')->value('source_kind'))->toBe('git');
});

it('records a failed row, not a Packagist request, when the saved source of a package is missing', function (): void {
    extFolder();
    extRequestRow('done', ['package' => 'acme/hello', 'action' => 'update', 'source_kind' => 'packagist']);
    $this->project['extra']['teme']['sources']['acme/hello'] = 'git';

    ($this->ask)();
    $row = DB::table('restored_extensions')->where('package', 'acme/hello')->first();

    expect($row->source_kind)->toBe('git')
        ->and($row->state)->toBe('failed')
        ->and($row->error)->toBe('Choose a saved source, or add one.')
        ->and(DB::table('extension_requests')->where('package', 'acme/hello')->where('status', 'requested')->exists())->toBeFalse();
});

it('records a failed row when nothing says which source a package came from', function (): void {
    extFolder();
    unset($this->project['extra']['teme']['sources']['acme/hello']);

    ($this->ask)();
    $row = DB::table('restored_extensions')->where('package', 'acme/hello')->first();

    expect($row->state)->toBe('failed')
        ->and($row->source_kind)->toBeNull()
        ->and($row->error)->toBe('Teme doesn’t know which source acme/hello came from. Install it again from its source.');
});

it('replaces what an earlier restore left, which comes back inside the restored database', function (): void {
    extFolder();
    DB::table('restored_extensions')->insert([
        'id' => strtolower((string) Str::ulid()), 'run_id' => '01jolderrun00000000000000', 'package' => 'acme/stale', 'kind' => 'plugin', 'action' => 'install',
        'constraint' => '1.0.0', 'source_kind' => 'packagist', 'state' => 'pending', 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);

    ($this->ask)();

    expect(DB::table('restored_extensions')->where('package', 'acme/stale')->exists())->toBeFalse();
});

it('lists a refused package on Install requests with its reason, and the warning clears once it is installed', function (): void {
    extFolder();
    ($this->ask)();
    $failed = DB::table('extension_requests')->where('package', 'acme/private')->first();

    expect($failed->status)->toBe('failed')
        ->and($failed->error)->toBe('That upload is gone. Upload the archive again.')
        ->and($failed->finished_at)->not->toBeNull()
        ->and(DB::table('restored_extensions')->where('package', 'acme/private')->value('request_id'))->toBe($failed->id)
        ->and(app(ExtensionsFromBackup::class)->banner()?->message)->toContain('acme/private');

    // Installed again, by hand.
    extRequestRow('done', ['package' => 'acme/private', 'requested_at' => now()->addSecond()]);

    expect(app(ExtensionsFromBackup::class)->banner()?->message ?? '')->not->toContain('acme/private');
});

it('counts a cancelled request as a package that didn’t come back, and a newer restore clears the list', function (): void {
    extFolder();
    ($this->ask)();
    DB::table('extension_requests')->where('package', 'acme/hello')->where('status', 'requested')->update(['status' => 'cancelled', 'finished_at' => now()]);

    expect(app(ExtensionsFromBackup::class)->banner()?->message)->toContain('acme/hello', 'acme/private');

    // A newer restore of another backup whose list holds nothing that fails.
    app(AskForRestoredExtensions::class)->execute(new AskForRestoredExtensionsInput('01jnewerrun00000000000000', [], []));

    expect(app(ExtensionsFromBackup::class)->banner())->toBeNull();
});

it('uses this server’s Install row over a wrong "packagist" an older Teme wrote into the backup', function (): void {
    extFolder();
    $source = strtolower((string) Str::ulid());
    DB::table('extension_sources')->insert(['id' => $source, 'kind' => 'git', 'label' => 'Acme', 'url' => 'https://git.example.com/acme/hello.git', 'created_at' => now(), 'updated_at' => now()]);
    extRequestRow('done', ['package' => 'acme/hello', 'action' => 'install', 'source_kind' => 'git', 'source_id' => $source]);
    $this->project['extra']['teme']['sources']['acme/hello'] = 'packagist';

    ($this->ask)();
    $row = DB::table('restored_extensions')->where('package', 'acme/hello')->first();

    expect($row->source_kind)->toBe('git')
        ->and($row->source_id)->toBe($source)
        ->and(DB::table('extension_requests')->where('package', 'acme/hello')->where('status', 'requested')->value('source_kind'))->toBe('git');
});

it('keeps the installer going when the table isn’t there', function (): void {
    Schema::drop('restored_extensions');

    expect(RestoredExtensionQueue::hasPending())->toBeFalse();
});
