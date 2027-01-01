<?php

declare(strict_types=1);

use App\Domain\Backups\BackupDestinationKind;
use App\Domain\Backups\BackupDestinationState;
use App\Domain\Backups\Models\BackupDestination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Backups\BackupRecords;
use Tests\Fixtures\Backups\FixedRecoveryKeys;
use Tests\Fixtures\Backups\ReadyBackups;
use Tests\Fixtures\Backups\TemporaryRepository;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->ready = ReadyBackups::atFolder();
    $this->second = TemporaryRepository::freshFolder();
});

afterEach(function (): void {
    TemporaryRepository::remove($this->ready->folder);
    TemporaryRepository::remove($this->second);
});

it('lists the places, their state and the keys that open them', function (): void {
    $this->artisan('teme:backup:destinations')
        ->expectsTable(['Name', 'Kind', 'Where', 'State', 'Last answered', 'Keys'], [[
            'This server', 'Folder', $this->ready->folder, 'Ready',
            $this->ready->place->last_answered_at?->toDateTimeString() ?? '', 'Recovery key',
        ]])
        ->assertExitCode(0);
});

it('adds, tests and removes a place at the terminal, asking for the recovery key once (I-2402)', function (): void {
    $this->artisan('teme:backup:destinations', ['action' => 'add'])
        ->expectsChoice('Where should backups be kept?', 'A folder on this server', ['A folder on this server', 'S3-compatible storage', 'An SFTP server'])
        ->expectsQuestion('Name this place', 'Second place')
        ->expectsQuestion('Folder', $this->second)
        ->expectsQuestion('Your recovery key, to lock the new place with it too', $this->ready->recoveryKey->value())
        ->expectsOutputToContain('Added Second place.')
        ->assertExitCode(0);

    $this->artisan('teme:backup:destinations', ['action' => 'test', 'place' => 'second place'])
        ->expectsOutputToContain('Second place answered, and Teme’s key opened its backups.')
        ->assertExitCode(0);

    $this->artisan('teme:backup:destinations', ['action' => 'remove', 'place' => 'Second place'])
        ->expectsConfirmation('Teme will stop using Second place. The backups already there stay there, and only a recovery key opens them. Remove it?', 'yes')
        ->expectsOutputToContain('Removed Second place. Its backups are still there.')
        ->assertExitCode(0);

    expect(BackupDestination::query()->where('name', 'Second place')->first()?->state)->toBe(BackupDestinationState::Removed);
});

it('checks a recovery key at the terminal', function (): void {
    $this->artisan('teme:backup:key', ['action' => 'check'])
        ->expectsQuestion('Your recovery key', strtolower($this->ready->recoveryKey->value()))
        ->expectsOutputToContain('It is Recovery key.')
        ->expectsOutputToContain('Opens the backups at This server.')
        ->assertExitCode(0);
});

it('replaces a recovery key at the terminal, typing two groups of the new one back', function (): void {
    FixedRecoveryKeys::bind([2, 6]);

    $this->artisan('teme:backup:key', ['action' => 'replace', 'label' => 'Recovery key'])
        ->expectsConfirmation('Teme will make a new key for Recovery key. The old one keeps working until you’ve typed part of the new one back. Go on?', 'yes')
        ->expectsOutputToContain('  '.FixedRecoveryKeys::KEY)
        ->expectsQuestion('Type group 2 of your recovery key', '2VXD')
        ->expectsQuestion('Type group 6 of your recovery key', 'JF3S')
        ->expectsOutputToContain('Recovery key is replaced: the old key no longer opens the backups.')
        ->assertExitCode(0);
});

it('refuses to show or ask for a key without a person at the terminal', function (string $command, array $arguments): void {
    $this->artisan($command, [...$arguments, '--no-interaction' => true])
        ->expectsOutputToContain('This needs a person at the terminal: it asks for a recovery key or a password.')
        ->assertExitCode(1);
})->with([
    'replacing a key' => ['teme:backup:key', ['action' => 'replace', 'label' => 'Recovery key']],
    'checking a key' => ['teme:backup:key', ['action' => 'check']],
]);

it('refuses an action or a place it doesn’t know', function (): void {
    $this->artisan('teme:backup:destinations', ['action' => 'frobnicate'])->expectsOutputToContain('Choose list, add, change, test or remove.')->assertExitCode(1);
    $this->artisan('teme:backup:destinations', ['action' => 'test', 'place' => 'Nowhere'])->expectsOutputToContain('There’s no place called Nowhere in use.')->assertExitCode(1);
    $this->artisan('teme:backup:key', ['action' => 'frobnicate'])->expectsOutputToContain('Choose check, add, extend or replace.')->assertExitCode(1);
});

it('says what adding or changing a place asks for when no person is at the terminal', function (string $action, string $sentence): void {
    $this->artisan('teme:backup:destinations', ['action' => $action, '--no-interaction' => true])
        ->expectsOutputToContain($sentence)
        ->assertExitCode(1);
})->with([
    'adding' => ['add', 'Adding a place needs a person at the terminal: it asks for a recovery key and for where the place is.'],
    'changing' => ['change', 'Changing a place needs a person at the terminal: it asks for the place’s new details.'],
]);

it('asks which place when changing, testing or removing without a name', function (string $action): void {
    $this->artisan('teme:backup:destinations', ['action' => $action])
        ->expectsOutputToContain("Say which place to {$action}: php artisan teme:backup:destinations {$action} <name>.")
        ->assertExitCode(1);
})->with(['change', 'test', 'remove']);

it('clears an S3 place’s folder and region at the word none, and keeps them at Enter (issue 1733)', function (): void {
    $place = BackupRecords::destination(['name' => 'Bucket', 'kind' => BackupDestinationKind::S3, 'location' => ['endpoint' => 'https://s3.example.com', 'bucket' => 'teme-backups', 'path' => 'site', 'region' => 'eu-1']]);
    $restic = sys_get_temp_dir().'/teme-restic-'.bin2hex(random_bytes(4));
    file_put_contents($restic, "#!/bin/sh\necho '{\"id\":\"{$place->repository_id}\"}'\n");
    chmod($restic, 0o755);
    config(['teme.backups.restic' => $restic]);
    $change = fn (string $folder, string $region) => $this->artisan('teme:backup:destinations', ['action' => 'change', 'place' => 'Bucket'])
        ->expectsQuestion('Name', 'Bucket')
        ->expectsQuestion('Storage address (https://…)', 'https://s3.example.com')
        ->expectsQuestion('Bucket', 'teme-backups')
        ->expectsQuestion('Folder in the bucket (optional; type none to clear it)', $folder)
        ->expectsQuestion('Region (optional; type none to clear it)', $region)
        ->expectsQuestion('Secret access key (leave empty to keep it)', '')
        ->expectsQuestion('Access key ID', 'AKIATEST')
        ->assertExitCode(0)
        ->run();

    try {
        $change('site', 'eu-1');
        expect($place->refresh()->location)->toMatchArray(['path' => 'site', 'region' => 'eu-1']);

        $change('none', 'None');
        expect(array_filter([$place->refresh()->location['path'] ?? '', $place->location['region'] ?? '']))->toBe([]);
    } finally {
        unlink($restic);
    }
});

it('names the prompt that waits for the SFTP public key to be added', function (): void {
    $this->artisan('teme:backup:destinations', ['action' => 'add'])
        ->expectsChoice('Where should backups be kept?', 'An SFTP server', ['A folder on this server', 'S3-compatible storage', 'An SFTP server'])
        ->expectsQuestion('Name this place', 'Off-site storage')
        ->expectsQuestion('Server', 'not a host')
        ->expectsQuestion('Port', '22')
        ->expectsQuestion('User', 'backup')
        ->expectsQuestion('Folder on the server', '/backups')
        ->expectsQuestion('Press Enter once the key is added', '')
        ->expectsOutputToContain('Give the server’s name or IP address')
        ->assertExitCode(1);
});
