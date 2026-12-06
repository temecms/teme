<?php

declare(strict_types=1);

use App\Domain\Plugins\CodeScan;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Support\Security\DeniedElevation;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);

    $this->input = fn (string $folder, ?string $actorId = null): EnablePluginInput => new EnablePluginInput(
        name: 'tests/'.$folder,
        version: '1.0.0',
        capabilities: ['content.read'],
        hosts: [],
        hooks: ['ContentPublished'],
        actorId: $actorId,
    );
    $this->written = fn (): int => PluginRecord::query()->count() + DB::table('security_events')->where('type', 'plugin.enabled')->count();
});

afterEach(fn () => PluginFixtures::forget());

it('refuses a plugin that declares workerSafe while its code breaks a rule, naming the first finding, and writes nothing', function (): void {
    PluginFixtures::use(PluginFixtures::copy('careless', ['workerSafe' => true]));

    expect(fn () => app(EnablePlugin::class)->execute(($this->input)('careless')))
        ->toThrow(ValidationException::class, 'It declares workerSafe, but src/Careless.php, line 30, breaks a worker-safety rule. It changes $this->title after the constructor. (and 23 more)');
    expect(($this->written)())->toBe(0);
});

it('enables the same plugin as today when it doesn’t declare workerSafe, keeping none of its findings', function (): void {
    PluginFixtures::use('careless');

    app(EnablePlugin::class)->execute(($this->input)('careless'));
    $record = PluginRecord::query()->where('name', 'tests/careless')->sole();

    expect($record->state)->toBe(PluginRecord::ENABLED)
        ->and($record->worker_safe)->toBeFalse()
        ->and($record->worker_scan)->toBeNull()
        ->and(json_encode($record->getAttributes()))->not->toContain('static');
});

it('enables a clean plugin that declares workerSafe, recording the declaration and the scan’s version', function (): void {
    PluginFixtures::use('careful');

    app(EnablePlugin::class)->execute(($this->input)('careful'));
    $record = PluginRecord::query()->where('name', 'tests/careful')->sole();

    expect($record->state)->toBe(PluginRecord::ENABLED)
        ->and($record->worker_safe)->toBeTrue()
        ->and($record->worker_scan)->toBe(CodeScan::WORKER_SCAN);
});

it('records again at each enable, so a version that stops declaring drops the record', function (): void {
    $copy = PluginFixtures::copy('careful');
    PluginFixtures::use($copy);
    app(EnablePlugin::class)->execute(($this->input)('careful'));

    file_put_contents($copy.'/teme-plugin.json', (string) json_encode([...PluginFixtures::manifest('careful'), 'workerSafe' => false]));
    PluginFixtures::use($copy);
    app(EnablePlugin::class)->execute(($this->input)('careful'));
    $record = PluginRecord::query()->where('name', 'tests/careful')->sole();

    expect($record->worker_safe)->toBeFalse()
        ->and($record->worker_scan)->toBeNull();
});

it('still writes nothing when someone without plugins.manage enables a plugin that declares workerSafe', function (?string $role): void {
    PluginFixtures::use('careful');
    $actorId = $role === null ? null : (string) User::factory()->create()->assignRole($role)->id;
    $role === null && app()->instance(Elevation::class, new DeniedElevation);

    expect(fn () => app(EnablePlugin::class)->execute(($this->input)('careful', $actorId)))->toThrow(AuthorizationException::class);
    expect(($this->written)())->toBe(0);
})->with(['editor', 'nobody at the shell' => null]);

it('refuses a workerSafe that isn’t true or false', function (): void {
    PluginFixtures::use(PluginFixtures::copy('careful', ['workerSafe' => 'yes']));

    expect(fn () => app(EnablePlugin::class)->execute(($this->input)('careful')))
        ->toThrow(ValidationException::class, 'workerSafe must be true or false.');
    expect(($this->written)())->toBe(0);
});
