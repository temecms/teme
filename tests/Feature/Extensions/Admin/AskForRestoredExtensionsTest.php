<?php

declare(strict_types=1);

use App\Domain\Extensions\Operations\AskForNextRestoredExtension;
use App\Domain\Extensions\Operations\AskForRestoredExtensions;
use App\Domain\Extensions\Operations\Input\AskForNextRestoredExtensionInput;
use App\Domain\Extensions\Operations\Input\AskForRestoredExtensionsInput;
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
    $first = DB::table('extension_requests')->get();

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

it('writes nothing when it isn’t the operator who asks', function (): void {
    extFolder();
    app()->instance(Elevation::class, new DeniedElevation);

    expect(fn () => ($this->ask)())->toThrow(AuthorizationException::class)
        ->and(fn () => app(AskForNextRestoredExtension::class)->execute(new AskForNextRestoredExtensionInput))->toThrow(AuthorizationException::class)
        ->and(DB::table('extension_requests')->count())->toBe(0)
        ->and(DB::table('restored_extensions')->count())->toBe(0);
});
