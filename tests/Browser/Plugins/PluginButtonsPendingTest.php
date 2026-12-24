<?php

declare(strict_types=1);

use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\Plugins\PluginFixtures;

// A plugin's row buttons show they are working from the moment they are pressed (issue 560).

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    PluginFixtures::use('tables');
    app()->instance(Elevation::class, new OperatorElevation);
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/tables', '1.0.0', ['content.read'], [], ['ContentPublished'], null));
    app()->forgetInstance(Elevation::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->actingAs($this->admin)->get('/admin/plugins')->assertOk();
});

afterEach(fn () => PluginFixtures::forget());

it('shows Turn off working at once, and sends nothing on a second click', function (): void {
    $log = sys_get_temp_dir().'/teme-pending-'.bin2hex(random_bytes(4)).'.log';

    // Saving the change takes two seconds, as on a slow server, and each save is noted.
    DB::listen(function ($query) use ($log): void {
        if (str_starts_with($query->sql, 'update "plugins"')) {
            file_put_contents($log, "saved\n", FILE_APPEND);
            sleep(2);
        }
    });

    $page = cmSignIn($this->admin)->resize(1280, 900)->navigate('/admin/plugins');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="plugin-tables"] [data-test="plugin-disable"]\') !== null');

    cmClick($page, '[data-test="plugin-tables"] [data-test="plugin-disable"]');
    // Both read, and the second click made, in one look: two could straddle the end of the save (issue 1307).
    $page->assertScript('(() => { const menu = document.querySelector(\'[data-test="plugin-tables"] [data-test="plugin-menu"]\')?.disabled === true; const button = document.querySelector(\'[data-test="plugin-tables"] [data-test="plugin-disable"]\'); const busy = button?.getAttribute("aria-busy") === "true" && button.querySelector("[data-slot=spinner]") !== null; button?.click(); return menu && busy; })()', true);
    cmWaitUntil($page, 'document.body.innerText.includes("is off. Everything it added")');

    expect(PluginRecord::query()->where('name', 'tests/tables')->value('state'))->toBe('disabled')
        ->and(file($log, FILE_IGNORE_NEW_LINES))->toBe(['saved']);

    @unlink($log);
});
