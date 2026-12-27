<?php

declare(strict_types=1);

use App\Domain\Notices\NoticeMail;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\Operations\SavePluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Site\Insertions\Scripts\PluginScript;
use App\Domain\Site\Insertions\Websites\PluginWebsite;
use App\Domain\Site\Insertions\Websites\PluginWebsites;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Teme\Contracts\Admin\Saved;
use Teme\Contracts\Content\WriteRefused;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * Inline scripts in a code field that may hold them (docs/plans/plugin-sockets-2.md,
 * A-T9, and the decided Q2): a save asks for each one's approval inside its
 * transaction; the form says which wait; a person who may change site code
 * approves one there, with the password; a plugin never approves its own.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->admin = User::factory()->create()->assignRole('administrator');

    PluginFixtures::use('placard');
    $manifest = app(PluginRegistry::class)->find('tests/placard')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest?->version() ?? '1.0.0', $manifest?->capabilities() ?? [], $manifest?->hosts() ?? [], $manifest?->hooks() ?? [], null));
    app(PluginLoader::class)->load();

    $this->unit = '<ins class="adsbygoogle"></ins><script>(adsbygoogle = window.adsbygoogle || []).push({});</script>';
    $this->ad = fn (string $code): array => [
        'name' => 'Sponsor banner',
        'location' => 'between_items',
        'versions' => [['label' => 'Wide', 'code' => $code, 'weight' => '1']],
        'types' => [],
        'terms' => [],
    ];
    $this->save = fn (string $code, ?string $id = null): array => app(SavePluginRecord::class)->execute(new SavePluginRecordInput('placard', 'ad', $id, ($this->ad)($code), (string) $this->editor->id));
    $this->waiting = fn (): array => PluginScript::query()->where('plugin_code', 'placard')->where('state', PluginScript::WAITING)->pluck('script')->all();
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('asks once for each inline script a saved code field holds, and not again when it is saved again', function (): void {
    $saved = ($this->save)($this->unit);

    expect(($this->waiting)())->toBe(['(adsbygoogle = window.adsbygoogle || []).push({});'])
        ->and(PluginScript::query()->sole()->name)->toBe('Ad: Ad code');

    ($this->save)($this->unit, $saved['id']);

    expect(PluginScript::query()->count())->toBe(1);
});

it('asks for nothing when the save is refused', function (): void {
    PlacardArea::$on['save'] = fn (): Saved => throw new WriteRefused('An ad with this name already runs.');

    expect(fn () => ($this->save)($this->unit))->toThrow(ValidationException::class)
        ->and(PluginScript::query()->count())->toBe(0);
});

it('asks for a code setting’s scripts when a plugin’s settings are saved', function (): void {
    $version = (int) DB::table('settings')->where('group_key', 'plugin.placard')->value('version');
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.placard', ['fallback' => '<script>window.fallback = 1;</script>'], [], [], $version, (string) $this->admin->id));

    expect(($this->waiting)())->toBe(['window.fallback = 1;']);
});

it('names a code setting’s script in words that translate', function (): void {
    app('translator')->addLines(['*.Settings: :label' => 'Ajustes: :label'], 'es');
    app()->setLocale('es');
    $version = (int) DB::table('settings')->where('group_key', 'plugin.placard')->value('version');
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.placard', ['fallback' => '<script>window.fallback = 1;</script>'], [], [], $version, (string) $this->admin->id));

    expect(PluginScript::query()->sole()->name)->toBe('Ajustes: Fallback code');
});

it('says under the field which scripts wait, and offers approval only to a person who may change site code', function (): void {
    $saved = ($this->save)($this->unit);
    $script = PluginScript::query()->sole();
    $form = fn (User $person) => $this->actingAs($person)->get(route('plugins.area.edit', ['code' => 'placard', 'record' => 'ad', 'id' => $saved['id']]));

    $form($this->editor)->assertInertia(fn (Assert $page) => $page
        ->where('scripts.waiting', ['values.versions.0.code' => [['id' => (string) $script->id, 'script' => '(adsbygoogle = window.adsbygoogle || []).push({});', 'state' => 'waiting', 'requestedBy' => $this->editor->name, 'decidedBy' => null]]])
        ->where('scripts.approver', false));
    $form($this->admin)->assertInertia(fn (Assert $page) => $page->where('scripts.approver', true));
});

it('tells the people who may approve when a save asks for a new script, once, linking to where it was written', function (): void {
    Notification::fake();
    $saved = ($this->save)($this->unit);
    ($this->save)($this->unit, $saved['id']);

    Notification::assertSentTo($this->admin, NoticeMail::class, fn (NoticeMail $mail): bool => $mail->kind === 'site_code.script_waiting'
        && $mail->message->actionRoute === 'plugins.area.show'
        && $mail->message->actionParameters === ['code' => 'placard']);
    Notification::assertSentTimes(NoticeMail::class, 1);
    Notification::assertNotSentTo($this->editor, NoticeMail::class);
});

it('tells the people who may approve about a code setting’s new script, linking to the plugin’s settings', function (): void {
    Notification::fake();
    $other = User::factory()->create()->assignRole('administrator');
    $version = (int) DB::table('settings')->where('group_key', 'plugin.placard')->value('version');
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.placard', ['fallback' => '<script>window.fallback = 1;</script>'], [], [], $version, (string) $this->admin->id));

    Notification::assertSentTo($other, NoticeMail::class, fn (NoticeMail $mail): bool => $mail->message->actionRoute === 'settings.show'
        && $mail->message->actionParameters === ['group' => 'plugin.placard']);
    Notification::assertNotSentTo($this->admin, NoticeMail::class);
});

it('says under a code setting which scripts wait on the plugin’s settings page', function (): void {
    $version = (int) DB::table('settings')->where('group_key', 'plugin.placard')->value('version');
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.placard', ['fallback' => '<script>window.fallback = 1;</script>'], [], [], $version, (string) $this->admin->id));
    $script = PluginScript::query()->sole();

    $this->actingAs($this->admin)->get(route('plugins.area.settings', ['code' => 'placard']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pluginScripts.code', 'placard')
            ->where('pluginScripts.waiting', ['values.fallback' => [['id' => (string) $script->id, 'script' => 'window.fallback = 1;', 'state' => 'waiting', 'requestedBy' => $this->admin->name, 'decidedBy' => null]]])
            ->where('pluginScripts.approver', true));
});

it('says on the ad\'s box which addresses its code loads from can never be allowed, plain http:// or a port, and suggests none of them', function (): void {
    $saved = ($this->save)('<script src="http://tag.adnet.example/t.js"></script><iframe src="https://show.adnet.example:8443/f"></iframe><img src="//pix.adnet.example/p.gif" alt=""><img src="HTTP://Tag.adnet.example/t2.gif" alt="">');

    $this->actingAs($this->admin)->get(route('plugins.area.edit', ['code' => 'placard', 'record' => 'ad', 'id' => $saved['id']]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scripts.websites.unusable', ['values.versions.0.code' => ['http://tag.adnet.example', 'https://show.adnet.example:8443']]));

    expect(PluginWebsite::query()->where('plugin_code', 'placard')->pluck('host')->all())->toBe(['pix.adnet.example']);

    $version = (int) DB::table('settings')->where('group_key', 'plugin.placard')->value('version');
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.placard', ['fallback' => '<script src="http://tag.adnet.example/f.js"></script>'], [], [], $version, (string) $this->admin->id));

    $this->actingAs($this->admin)->get(route('plugins.area.settings', ['code' => 'placard']))
        ->assertInertia(fn (Assert $page) => $page->where('pluginScripts.websites.unusable', ['values.fallback' => ['http://tag.adnet.example']]));
});

/*
 * One decision for what a code field waits for (issue 1875): its scripts and
 * its websites together, all or none.
 */
describe('a decision under the code', function (): void {
    beforeEach(function (): void {
        // As in a browser: the password counts only when it was typed.
        app()->forgetInstance(Elevation::class);
        ($this->save)('<iframe src="https://show.adnet.example/f"></iframe>'.$this->unit);
        $this->script = PluginScript::query()->sole();
        $this->website = PluginWebsite::query()->sole();
        $this->states = fn (): array => [$this->script->fresh()?->state, $this->website->fresh()?->state];
        $this->decide = fn (User $person, bool $approve, array $session = [], array $more = []) => $this->actingAs($person)->withSession($session)
            ->withHeader('X-Teme-Ask-In-Place', '1')->from('/admin/plugin/placard')
            ->post(route('plugins.area.code', ['code' => 'placard']), ['approve' => $approve, 'scripts' => [(string) $this->script->id], 'websites' => [(string) $this->website->id], ...$more]);
    });

    it('approves the script and the website for a person who may change site code, with the password', function (): void {
        ($this->decide)($this->admin, true, scConfirmed())->assertRedirect('/admin/plugin/placard')->assertInertiaFlash('toast.type', 'success');

        expect(($this->states)())->toBe(['approved', 'allowed']);
    });

    it('refuses both without asking for the password, and approves them after all', function (): void {
        ($this->decide)($this->admin, false)->assertInertiaFlash('toast.type', 'success');
        expect(($this->states)())->toBe(['refused', 'refused']);

        ($this->decide)($this->admin, true, scConfirmed())->assertInertiaFlash('toast.type', 'success');
        expect(($this->states)())->toBe(['approved', 'allowed']);
    });

    it('changes nothing for an editor, without the password, or while the host switched site code off', function (string $who): void {
        if ($who === 'host') {
            config(['teme.disallow_site_code' => true]);
        }

        $answer = ($this->decide)($who === 'editor' ? $this->editor : $this->admin, true, $who === 'no password' ? [] : scConfirmed());
        $who === 'no password' ? $answer->assertStatus(423) : $answer->assertInertiaFlash('toast.type', 'error');

        expect(($this->states)())->toBe(['waiting', 'waiting']);
    })->with(['editor', 'no password', 'host']);

    it('decides on nothing when one of them is another plugin’s', function (): void {
        $other = $this->script->replicate();
        $other->plugin_code = 'billboard';
        $other->save();

        ($this->decide)($this->admin, true, scConfirmed(), ['scripts' => [(string) $this->script->id, (string) $other->id]])->assertInertiaFlash('toast.type', 'error');

        expect(($this->states)())->toBe(['waiting', 'waiting'])->and($other->fresh()?->state)->toBe('waiting');
    });
});

/*
 * Saving is approving, for a person who may change site code (issue 1877):
 * they can put any script on every page already, so asking them to approve
 * their own protected nothing.
 */
describe('saving your own code', function (): void {
    beforeEach(function (): void {
        app()->forgetInstance(Elevation::class);
        $this->code = '<iframe src="https://show.adnet.example/f"></iframe>'.$this->unit;
        $this->press = fn (User $person, string $code, ?string $id = null, bool $typed = true) => $this->actingAs($person)->withSession($typed ? scConfirmed() : ['auth.password_confirmed_at' => 0])
            ->withHeader('X-Teme-Ask-In-Place', '1')
            ->post(route('plugins.area.save', array_filter(['code' => 'placard', 'record' => 'ad', 'id' => $id])), ['values' => ($this->ad)($code)]);
        $this->scripts = fn (): array => PluginScript::query()->orderBy('id')->pluck('state', 'script')->all();
        $this->websites = fn (): array => PluginWebsite::query()->orderBy('host')->pluck('state', 'host')->all();
        $this->own = '(adsbygoogle = window.adsbygoogle || []).push({});';
        $this->id = fn (): string => (string) DB::table('placard_ads')->value('id');
    });

    it('approves its script and allows its websites, and tells nobody to approve them', function (): void {
        Notification::fake();
        User::factory()->create()->assignRole('administrator');

        ($this->press)($this->admin, $this->code)->assertInertiaFlash('toast.message', 'Saved. Its scripts and the websites it names are allowed.');

        expect(($this->scripts)())->toBe([$this->own => 'approved'])
            ->and(($this->websites)())->toBe(['show.adnet.example' => 'allowed'])
            ->and(PluginScript::query()->sole()->decided_by)->toBe($this->admin->id)
            ->and(DB::table('security_events')->whereIn('type', ['plugin_script.approved', 'plugin_website.allowed'])->count())->toBe(2);
        Notification::assertNothingSent();
    });

    it('asks for the password first, and saves nothing until it is typed', function (): void {
        ($this->press)($this->admin, $this->code, typed: false)->assertStatus(423);

        expect(DB::table('placard_ads')->count())->toBe(0)->and(PluginScript::query()->count())->toBe(0)->and(PluginWebsite::query()->count())->toBe(0);
    });

    it('asks for no password when the save brings no script and no website', function (): void {
        ($this->press)($this->admin, '<b>Our own offer</b>', typed: false)->assertInertiaFlash('toast.message', 'Saved.');
        ($this->press)($this->admin, $this->code, ($this->id)());
        ($this->press)($this->admin, $this->code.'<p>More words</p>', ($this->id)(), typed: false)->assertInertiaFlash('toast.message', 'Saved.');

        expect(DB::table('placard_ads')->count())->toBe(1);
    });

    it('leaves an editor’s waiting, and asks them for no password', function (): void {
        ($this->press)($this->editor, $this->code, typed: false)->assertInertiaFlash('toast.message', 'Saved.');

        expect(($this->scripts)())->toBe([$this->own => 'waiting'])->and(($this->websites)())->toBe(['show.adnet.example' => 'waiting']);
    });

    it('approves only what this save brings, never what someone else left waiting', function (): void {
        ($this->press)($this->editor, $this->code);
        ($this->press)($this->admin, $this->code.'<script>window.mine = 1;</script><img src="https://pix.adnet.example/p.gif" alt="">', ($this->id)());

        expect(($this->scripts)())->toBe([$this->own => 'waiting', 'window.mine = 1;' => 'approved'])
            ->and(($this->websites)())->toBe(['pix.adnet.example' => 'allowed', 'show.adnet.example' => 'waiting']);
    });

    it('keeps what was refused refused', function (): void {
        ($this->press)($this->editor, $this->code);
        PluginScript::query()->update(['state' => 'refused']);
        PluginWebsite::query()->update(['state' => 'refused']);
        PluginWebsites::forget();

        ($this->press)($this->admin, $this->code)->assertInertiaFlash('toast.message', 'Saved.');

        expect(($this->scripts)())->toBe([$this->own => 'refused'])->and(($this->websites)())->toBe(['show.adnet.example' => 'refused']);
    });

    it('approves nothing for a save that isn’t the form’s, such as an import, nor while the host switched site code off', function (): void {
        app()->instance(Elevation::class, new OperatorElevation);
        app(SavePluginRecord::class)->execute(new SavePluginRecordInput('placard', 'ad', null, ($this->ad)($this->code), (string) $this->admin->id));
        expect(($this->scripts)())->toBe([$this->own => 'waiting']);
        app()->forgetInstance(Elevation::class);

        config(['teme.disallow_site_code' => true]);
        ($this->press)($this->admin, '<script>window.off = 1;</script>', typed: false);
        expect(($this->scripts)())->toBe([$this->own => 'waiting', 'window.off = 1;' => 'waiting']);
    });

    it('does the same for a plugin’s code setting', function (): void {
        $version = fn (): int => (int) DB::table('settings')->where('group_key', 'plugin.placard')->value('version');
        $put = fn (bool $typed) => $this->actingAs($this->admin)->withSession($typed ? scConfirmed() : ['auth.password_confirmed_at' => 0])->withHeader('X-Teme-Ask-In-Place', '1')
            ->put(route('settings.update', ['group' => 'plugin.placard']), ['values' => ['fallback' => $this->code], 'expected_version' => $version()]);

        $put(false)->assertStatus(423);
        expect(PluginScript::query()->count())->toBe(0);

        $put(true)->assertSessionHasNoErrors();
        expect(($this->scripts)())->toBe([$this->own => 'approved'])->and(($this->websites)())->toBe(['show.adnet.example' => 'allowed']);
    });
});
