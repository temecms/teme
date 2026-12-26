<?php

declare(strict_types=1);

use App\Domain\Notices\NoticeMail;
use App\Domain\Notices\NoticeRegistry;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Preferences\PreferenceRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\AssertionFailedError;
use Teme\Contracts\Notices\NoticeMessage;
use Teme\Testing\InteractsWithTeme;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class, InteractsWithTeme::class);

foreach (['placard', 'hub', 'linkfinder', 'contributor'] as $fixture) {
    foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/'.$fixture.'/src/*.php') ?: [] as $file) {
        require_once $file;
    }
}

beforeEach(function (): void {
    config(['teme.version' => PluginFixtures::TEME]);
    PlacardArea::reset();
});

afterEach(fn () => PluginFixtures::forget());

it('agrees to the hosts its settings name when the plugin is enabled with agreeHosts, as the dialog does', function (): void {
    $plugin = $this->plugin(PluginFixtures::path('hub'))->enable(agreeHosts: true);

    $consent = PluginRecord::query()->where('name', 'tests/hub')->sole()->consent;

    expect($consent['settingHosts'])->toBe(['hub.example.com'])
        ->and($plugin->name)->toBe('tests/hub');
});

it('records no host agreement when the plugin is enabled without it', function (): void {
    $this->plugin(PluginFixtures::path('hub'))->enable();

    expect(PluginRecord::query()->where('name', 'tests/hub')->sole()->consent['settingHosts'] ?? [])->toBe([]);
});

it('refuses a new host in the settings unless the change agrees to it', function (): void {
    $plugin = $this->plugin(PluginFixtures::path('hub'))->enable(agreeHosts: true);

    expect(fn () => $plugin->changeSettings(['hub_url' => 'https://other.example.net/']))
        ->toThrow(AssertionFailedError::class, 'Agree to let');

    $plugin->changeSettings(['hub_url' => 'https://other.example.net/'], agreeHosts: true);

    expect(PluginRecord::query()->where('name', 'tests/hub')->sole()->consent['settingHosts'])->toContain('other.example.net');
});

it('reads a plugin’s area through core’s own context, rows and figures cleaned as the admin cleans them', function (): void {
    $editor = $this->person('editor');
    $area = $this->plugin(PluginFixtures::path('placard'))->enable()->area();
    DB::table('placard_ads')->insert(['name' => 'Sponsor banner', 'status' => 'active', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);

    $rows = $area->rows('ad', as: $editor);
    $figures = $area->figures('overview', 'totals', as: $editor);

    expect($rows['total'])->toBe(1)
        ->and($rows['rows'][0]['cells'])->not->toBeEmpty()
        ->and(array_keys($figures))->toBe(['impressions', 'ctr']);

    $context = PlacardArea::$calls[array_key_last(PlacardArea::$calls)][1][2];

    expect($context->personId)->toBe((string) $editor->id)
        ->and($context->permissions)->toContain('manage');
});

it('saves, reads back and acts on a record through the Operations, as this person', function (): void {
    $editor = $this->person('editor');
    $area = $this->plugin(PluginFixtures::path('placard'))->enable()->area();

    $saved = $area->save('ad', null, ['name' => 'Winter sale', 'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => '1']]], $editor);

    expect($area->values('ad', $saved['id'], $editor)['name'] ?? null)->toBe('Winter sale');

    $area->act('ad', 'disable', [$saved['id']], $editor);

    expect(DB::table('placard_ads')->where('id', (int) $saved['id'])->value('status'))->toBe('paused');
});

it('refuses an area write by someone without its permission, and writes nothing', function (): void {
    $area = $this->plugin(PluginFixtures::path('placard'))->enable()->area();
    $subscriber = $this->person('contributor');

    expect(fn () => $area->save('ad', null, ['name' => 'Nope', 'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => '1']]], $subscriber))->toThrow(AssertionFailedError::class, 'was refused');

    expect(DB::table('placard_ads')->count())->toBe(0);
});

it('fails the test when the plugin has no such table or its area isn’t running', function (): void {
    $area = $this->plugin(PluginFixtures::path('placard'))->enable()->area();

    expect(fn () => $area->rows('nothing'))->toThrow(AssertionFailedError::class, 'declares no table of "nothing"');
    expect(fn () => $this->plugin(PluginFixtures::path('hub'))->area()->rows('x'))->toThrow(AssertionFailedError::class, 'has no area');
});

it('reads an editor panel on an item through the editor’s own reader', function (): void {
    $editor = $this->person('editor');
    $item = $this->publish('A post to link from', by: $editor);
    $panel = $this->plugin(PluginFixtures::path('linkfinder'))->enable()->panel('links');

    $view = $panel->view($item, $editor);

    expect($view['status'])->toBe('No links suggested yet.')
        ->and($view['failed'])->toBeNull();
});

it('fails the test when the panel isn’t shown to that person on that item', function (): void {
    $item = $this->publish('A post to link from');
    $panel = $this->plugin(PluginFixtures::path('linkfinder'))->enable()->panel('links');

    expect(fn () => $panel->view($item, $this->person('contributor')))->toThrow(AssertionFailedError::class, 'isn\'t shown');
});

it('shows the status checks of the plugin as the status line draws them', function (): void {
    $plugin = $this->plugin(PluginFixtures::path('contributor'))->enable();

    $banners = $plugin->statusChecks();

    expect($banners)->toHaveCount(1)
        ->and($banners[0]['level'])->toBe('warning')
        ->and($banners[0]['message'])->toBe('Contributor needs its token.')
        ->and($banners[0]['key'])->toBe('plugin-contributor');
});

it('shows no banner when the plugin has nothing to say, or none of its own', function (): void {
    expect($this->plugin(PluginFixtures::path('hub'))->enable()->statusChecks())->toBe([]);
});

it('sends a plugin’s own notice in the test that enables it, and not once it is disabled (issue 1772)', function (): void {
    Notification::fake();
    config(['teme.version' => PluginFixtures::TEME]);
    $admin = $this->person('administrator');
    // Something reads the kinds before the plugin is there, as a hook or a page would.
    app(PreferenceRegistry::class)->all();
    app(NoticeRegistry::class)->listed();

    $relay = $this->plugin(PluginFixtures::path('relay'))->enable($admin);
    $plugin = app(LoadedPlugins::class)->running()['tests/relay'];
    $plugin->notices->sendToAudience('queue_stalled', new NoticeMessage('The queue stopped', ['Nothing ran.']));

    Notification::assertSentTimes(NoticeMail::class, 1);

    $relay->disable($admin);
    expect(array_filter(app(NoticeRegistry::class)->listed(), fn ($kind): bool => str_contains($kind->key, 'relay')))->toBe([]);
});
