<?php

declare(strict_types=1);

use App\Domain\Preferences\Operations\Input\UpdatePreferencesInput;
use App\Domain\Preferences\Operations\UpdatePreferences;
use App\Domain\Support\Security\Elevation;
use App\Domain\Updates\CheckForUpdates;
use App\Domain\Updates\Updater\PlatformCheck;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    $this->editor = User::factory()->create()->assignRole('editor');
    config([
        'teme.version' => '0.1.0-rc.13', 'teme.tagged' => true,
        'teme.updates.channel' => null, 'teme.updates.check' => true, 'teme.updates.token' => 'github_pat_read_only',
    ]);
    updOperator();
    $this->check = function (array $items): void {
        updOperator();
        Http::swap(new Factory);
        updFake(Http::response($items, 200));
        app(CheckForUpdates::class)->run();
        app()->forgetInstance(Elevation::class);
    };
    $this->hide = function (User $user, string $version): void {
        app(UpdatePreferences::class)->execute(new UpdatePreferencesInput(['updates.hidden_version' => $version], (string) $user->id));
        $user->refresh();
    };
    $this->bell = fn (User $user): int => DB::table('inbox_items')->where('user_id', $user->id)->where('kind', 'updates.available')->count();
});

it('shows the Home notice to an administrator and not to an editor', function (): void {
    ($this->check)([updItem('0.1.0-rc.14', ['body' => "Faster lists.\n\n- Something"]), updItem('0.1.0-rc.13')]);

    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page->component('dashboard')
        ->where('updateNotice.version', '0.1.0-rc.14')
        ->where('updateNotice.security', false)
        ->where('updateNotice.summary', 'Faster lists.')
        ->where('updateNotice.url', route('tools.updates.index')));

    $this->actingAs($this->editor)->get('/admin')->assertInertia(fn (Assert $page) => $page->component('dashboard')->where('updateNotice', null));
});

it('hides the notice until a newer release comes', function (): void {
    ($this->check)([updItem('0.1.0-rc.14'), updItem('0.1.0-rc.13')]);
    ($this->hide)($this->admin, '0.1.0-rc.14');

    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('updateNotice', null));

    ($this->check)([updItem('0.1.0-rc.15'), updItem('0.1.0-rc.14'), updItem('0.1.0-rc.13')]);

    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('updateNotice.version', '0.1.0-rc.15'));
});

it('keeps showing a security release, whatever was hidden', function (): void {
    $security = "Fixes.\n\n<!-- teme-release {\"format\":1,\"security\":true,\"maintenance\":false} -->";
    ($this->check)([updItem('0.1.0-rc.14', ['body' => $security]), updItem('0.1.0-rc.13')]);
    ($this->hide)($this->admin, '0.1.0-rc.14');

    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page
        ->where('updateNotice.version', '0.1.0-rc.14')
        ->where('updateNotice.security', true));
});

it('sends one Inbox entry per person and release, once, to those who may update', function (): void {
    $items = [updItem('0.1.0-rc.14'), updItem('0.1.0-rc.13')];
    ($this->check)($items);
    ($this->check)($items);
    // The next hourly check finds the same list again, and nothing is sent twice.

    expect(($this->bell)($this->admin))->toBe(1)->and(($this->bell)($this->editor))->toBe(0);

    ($this->check)([updItem('0.1.0-rc.15'), ...$items]);

    expect(($this->bell)($this->admin))->toBe(2);
    expect(DB::table('inbox_items')->where('user_id', $this->admin->id)->where('kind', 'updates.available')->get()->map(fn (object $row): string => json_decode((string) $row->body, true)['title'])->sort()->values()->all())
        ->toBe(['Teme 0.1.0-rc.14 is available', 'Teme 0.1.0-rc.15 is available']);
});

it('says a security release fixes a security problem in the bell', function (): void {
    $security = "Fixes.\n\n<!-- teme-release {\"format\":1,\"security\":true,\"maintenance\":false} -->";
    ($this->check)([updItem('0.1.0-rc.14', ['body' => $security]), updItem('0.1.0-rc.13')]);

    expect(json_decode((string) DB::table('inbox_items')->where('user_id', $this->admin->id)->value('body'), true)['text'])->toBe('It fixes a security problem. Update soon.');
});

it('counts the releases waiting for an administrator and for no one else', function (): void {
    ($this->check)([updItem('0.1.0-rc.15'), updItem('0.1.0-rc.14'), updItem('0.1.0-rc.13')]);

    $this->actingAs($this->admin)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('updatesWaiting', 2));
    $this->actingAs($this->editor)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('updatesWaiting', 0));
});

it('shows the banner on Tools › Updates when the updater recorded why it can’t run', function (): void {
    ($this->check)([updItem('0.1.0-rc.14'), updItem('0.1.0-rc.13')]);
    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertInertia(fn (Assert $page) => $page->where('cannotRun', null));

    cache()->put(PlatformCheck::KEY, ['refusal' => 'Teme has no Dokploy API key. Add it in Settings › Updates.', 'checkedAt' => now()->toIso8601String()], now()->addDay());

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertInertia(fn (Assert $page) => $page
        ->where('cannotRun', 'Teme has no Dokploy API key. Add it in Settings › Updates.'));
});

it('writes nothing when hiding is refused to someone suspended', function (): void {
    $this->admin->forceFill(['suspended_at' => now()])->save();

    expect(fn () => ($this->hide)($this->admin, '0.1.0-rc.14'))->toThrow(AuthorizationException::class);
    expect($this->admin->fresh()->preferences ?? [])->toBe([]);
});
