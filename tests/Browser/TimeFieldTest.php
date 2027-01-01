<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Plugins\Contributions\DeclaredSettings;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Events\LocaleUpdated;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Teme\Contracts\Settings\SettingsReader;
use Tests\Fixtures\Backups\ScreenRecords;
use Tests\Fixtures\Fields\StoredFieldRows;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/*
 * Teme's own time picker (issue 895): one box of hour and minute, with am
 * and pm only in a 12-hour language, in the admin's language whatever the
 * browser's; typed digits move along, and the value stays HH:MM. Saved in
 * each of the four places it is used.
 */
const TF_PREMIERE = '01K9F1E1D0000000000000TF01';

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (CommentsScreenTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    // A plugin's time setting, as TimeSettingTest declares it.
    $declared = [['key' => 'opens', 'type' => 'time', 'label' => 'Window opens', 'description' => 'When the window opens.']];
    app(SettingsRegistry::class)->group(DeclaredSettings::group('courier', 'Courier', 'Sends a digest.', '1.0.0', $declared), 'tests/courier');

    // What the time setting holds now, as the database has it, or null for nothing saved.
    $this->opens = fn (): ?string => DB::table('settings')->where('group_key', 'plugin.courier')->value(DB::raw("overrides->>'opens'"));

    // Saves the settings screen and waits until the database has the change, whatever the admin's language.
    $this->save = function (mixed $page): void {
        $version = fn (): int => (int) DB::table('settings')->where('group_key', 'plugin.courier')->value('version');
        $before = $version();
        $page->click('[data-test="settings-save"]');
        // The toast says it in the admin's language; the server answers while the browser waits.
        cmWaitUntil($page, "document.querySelector('[data-sonner-toast]') !== null");

        for ($tries = 0; $tries < 100 && $version() === $before; $tries++) {
            $page->wait(0.1);
        }
    };

    // Signs in from a browser set to English (US), whose own time box would show 9:30 PM.
    $this->signIn = fn (User $person): mixed => visit('/admin/login')
        ->withLocale('en-US')
        ->type('email', $person->email)
        ->type('password', 'password')
        ->click('[data-test="login-button"]')
        ->assertPathIs('/admin');

    // The box's parts as shown, between their separators: "21 : 30".
    $this->shown = fn (mixed $page, string $box): string => (string) $page->script(<<<JS
        () => [...document.querySelector('{$box}').closest('[data-test="time-field"]').children]
            .flatMap((part) => part.matches('.contents') ? [...part.children] : [part])
            .filter((part) => part.type !== 'hidden')
            .map((part) => part.value ?? part.textContent)
            .join(' ')
            .trim()
        JS);

    // Each part's spinbutton: its value, lowest, highest and the words read out.
    $this->spins = fn (mixed $page): mixed => $page->script("() => [...document.querySelectorAll('[data-test=\"time-field\"] [role=spinbutton]')].map((part) => ['aria-valuenow', 'aria-valuemin', 'aria-valuemax', 'aria-valuetext'].map((name) => part.getAttribute(name)))");

    // Warm the screen before the browser's first visit.
    $this->actingAs($this->admin)->get('/admin/settings/plugin.courier')->assertOk();
});

afterEach(function (): void {
    PluginFixtures::forget();
});

it('shows a 24-hour admin language\'s clock in a browser set to English (US), and passes axe', function (): void {
    cmSettings(['opens' => '21:30'], 'plugin.courier');

    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/plugin.courier');
    cmWaitUntil($page, "document.getElementById('field-opens') !== null");

    expect(($this->shown)($page, '#field-opens'))->toBe('21 : 30')
        ->and($page->script("() => document.querySelector('[data-part=\"dayPeriod\"]')"))->toBeNull()
        ->and($page->script("() => [...document.querySelectorAll('[data-test=\"time-field\"] input:not([type=hidden])')].map((part) => part.getAttribute('aria-label'))"))->toBe(['hour', 'minute'])
        ->and($page->script("() => document.querySelector('[data-test=\"time-field\"]').getAttribute('aria-label')"))->toBe('Window opens')
        ->and(($this->spins)($page))->toBe([['21', '0', '23', '21'], ['30', '0', '59', '30']]);

    cmNoAccessibilityIssues($page, 3);
    $targets = cmSmallTargets($page);

    expect($targets['small'])->toBe([])
        ->and($targets['checked'])->toBeGreaterThan(0);
});

it('leaves the browser its own keys while the cursor is in the box (issue 1708)', function (): void {
    cmSettings(['opens' => '21:30'], 'plugin.courier');
    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/plugin.courier');
    cmWaitUntil($page, "document.getElementById('field-opens') !== null");
    $kept = fn (string $key): bool => (bool) $page->script("() => document.getElementById('field-opens').dispatchEvent(new KeyboardEvent('keydown', { key: '{$key}', bubbles: true, cancelable: true }))");

    expect($kept('F5'))->toBeTrue()
        ->and($kept('F12'))->toBeTrue()
        ->and($kept('x'))->toBeFalse()
        ->and($kept('ArrowUp'))->toBeFalse();
});

it('shows Hindi\'s own am and pm, 12-hour, when the admin is in Hindi', function (): void {
    // The admin's language comes from AdminWords, English for everyone so far; here, Hindi.
    Event::listen(LocaleUpdated::class, function (LocaleUpdated $event): void {
        if ($event->locale === 'en') {
            App::setLocale('hi');
        }
    });
    cmSettings(['opens' => '21:30'], 'plugin.courier');

    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/plugin.courier');
    cmWaitUntil($page, "document.getElementById('field-opens') !== null");

    $words = $page->script("() => ['9', '21'].map((hour) => new Intl.DateTimeFormat('hi', { hour: 'numeric', hourCycle: 'h12', timeZone: 'UTC' }).formatToParts(Date.UTC(2026, 0, 1, Number(hour))).find((part) => part.type === 'dayPeriod').value)");

    expect(($this->shown)($page, '#field-opens'))->toBe("09 : 30 {$words[1]}")
        ->and($words[1])->not->toBe('PM')
        ->and(($this->spins)($page))->toBe([['9', '1', '12', '09'], ['30', '0', '59', '30'], ['1', '0', '1', $words[1]]]);
    cmNoAccessibilityIssues($page, 3);

    // The hour typed again keeps pm: 10:30 pm is 22:30.
    $page->typeSlowly('#field-opens', '10', 20);
    expect(($this->shown)($page, '#field-opens'))->toBe("10 : 30 {$words[1]}");
    ($this->save)($page);
    expect(($this->opens)())->toBe('22:30');

    // A phone's keyboard sends no key, only the letter typed; a tap turns am and pm over.
    $page->type('#field-opens-dayPeriod', mb_substr($words[0], 0, 1));
    expect(($this->shown)($page, '#field-opens'))->toBe("10 : 30 {$words[0]}");
    $page->click('#field-opens-dayPeriod');
    expect(($this->shown)($page, '#field-opens'))->toBe("10 : 30 {$words[1]}");
    $page->click('#field-opens-dayPeriod');
    expect(($this->shown)($page, '#field-opens'))->toBe("10 : 30 {$words[0]}")
        ->and($page->script("() => document.querySelector('input[name=\"values[opens]\"]').value"))->toBe('10:30');

    // Typed: 12:05 am is 00:05.
    $page->keys('#field-opens-dayPeriod', 'Backspace');
    $page->typeSlowly('#field-opens', '1205', 20);
    $page->keys('#field-opens-dayPeriod', 'ArrowDown');
    expect(($this->shown)($page, '#field-opens'))->toBe("12 : 05 {$words[0]}");
    ($this->save)($page);

    expect(($this->opens)())->toBe('00:05');
});

it('moves along as digits are typed, changes a part with Up and Down, and saves HH:MM', function (): void {
    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/plugin.courier');
    cmWaitUntil($page, "document.getElementById('field-opens') !== null");

    // 9 can't start a two-digit hour, so it is 09 and the minute is next.
    $page->typeSlowly('#field-opens', '945', 20);
    expect(($this->shown)($page, '#field-opens'))->toBe('09 : 45')
        ->and($page->script('() => document.activeElement?.dataset.part'))->toBe('minute');

    $page->keys('#field-opens-minute', ['ArrowUp', 'ArrowUp']);
    $page->keys('#field-opens', 'ArrowDown');
    expect(($this->shown)($page, '#field-opens'))->toBe('08 : 47')
        ->and(($this->spins)($page))->toBe([['8', '0', '23', '08'], ['47', '0', '59', '47']]);
    ($this->save)($page);

    expect(($this->opens)())->toBe('08:47')
        ->and(app(SettingsReader::class)->string('plugin.courier', 'opens'))->toBe('08:47');
});

it('saves nothing from a box that is empty or half filled', function (): void {
    cmSettings(['opens' => '09:30'], 'plugin.courier');
    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/plugin.courier');
    cmWaitUntil($page, "document.getElementById('field-opens') !== null");

    // Half filled: the minute emptied.
    $page->keys('#field-opens-minute', 'Backspace');
    expect(($this->shown)($page, '#field-opens'))->toBe('09 :')
        ->and($page->script("() => document.querySelector('input[name=\"values[opens]\"]').value"))->toBe('');
    ($this->save)($page);
    expect(($this->opens)() ?? '')->toBe('');

    // Empty: both parts emptied.
    cmSettings(['opens' => '09:30'], 'plugin.courier');
    $page = cmNavigate($page, '/admin/settings/plugin.courier');
    cmWaitUntil($page, "document.getElementById('field-opens') !== null");
    $page->keys('#field-opens', 'Backspace');
    $page->keys('#field-opens-minute', 'Backspace');
    expect(($this->shown)($page, '#field-opens'))->toBe(':')
        ->and($page->script("() => document.querySelector('input[name=\"values[opens]\"]').value"))->toBe('');
    ($this->save)($page);
    expect(($this->opens)() ?? '')->toBe('');
});

it('saves 12:00 am as 00:00 and 12:00 pm as 12:00 in a 12-hour language', function (string $period, string $stored): void {
    Event::listen(LocaleUpdated::class, function (LocaleUpdated $event): void {
        if ($event->locale === 'en') {
            App::setLocale('hi');
        }
    });

    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/plugin.courier');
    cmWaitUntil($page, "document.getElementById('field-opens') !== null");
    $page->typeSlowly('#field-opens', '1200', 20);
    $page->keys('#field-opens-dayPeriod', $period === 'am' ? 'ArrowDown' : 'ArrowUp');
    ($this->save)($page);

    expect(($this->opens)())->toBe($stored);
})->with(['midnight' => ['am', '00:00'], 'noon' => ['pm', '12:00']]);

it('shows a stored value that isn\'t a time as an empty box, and the form keeps working', function (): void {
    // Written by a plugin or an import, past the setting's own check.
    cmSettings(['opens' => '24:00'], 'plugin.courier');

    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/plugin.courier');
    cmWaitUntil($page, "document.getElementById('field-opens') !== null");

    expect(($this->shown)($page, '#field-opens'))->toBe(':')
        ->and($page->script("() => document.querySelector('input[name=\"values[opens]\"]').value"))->toBe('');

    $page->typeSlowly('#field-opens', '0700', 20);
    ($this->save)($page);

    expect(($this->opens)())->toBe('07:00');
    cmNoJavaScriptErrors($page);
});

it('asks for a required time before it saves, empty or half filled', function (): void {
    $declared = [
        ['key' => 'at', 'type' => 'time', 'label' => 'Stamp at', 'description' => 'When to stamp.', 'required' => true],
        ['key' => 'note', 'type' => 'text', 'label' => 'Note', 'description' => 'A note.'],
    ];
    app(SettingsRegistry::class)->group(DeclaredSettings::group('stamper', 'Stamper', 'Stamps.', '1.0.0', $declared), 'tests/stamper');
    $stored = fn (): ?string => DB::table('settings')->where('group_key', 'plugin.stamper')->value(DB::raw("overrides->>'at'"));
    $invalid = "() => [...document.querySelectorAll('[data-test=\"time-field\"] [role=spinbutton]')].filter((part) => part.validity.valueMissing).map((part) => part.dataset.part)";

    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/plugin.stamper');
    cmWaitUntil($page, "document.getElementById('field-at') !== null");

    // Empty: each part is marked; Save shows Teme's line under the field and takes the cursor there.
    expect($page->script($invalid))->toBe(['hour', 'minute']);
    $page->type('#field-note', 'Stamped');
    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, "document.activeElement?.id === 'field-at'");
    expect($page->script('() => document.activeElement?.id'))->toBe('field-at')
        ->and($stored())->toBeNull();

    // Half filled: the empty part asks.
    $page->typeSlowly('#field-at', '9', 20);
    expect($page->script($invalid))->toBe(['minute']);
    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, "document.activeElement?.id === 'field-at-minute'");
    expect($page->script('() => document.activeElement?.id'))->toBe('field-at-minute')
        ->and($stored())->toBeNull();

    $page->typeSlowly('#field-at-minute', '15', 20);
    expect($page->script($invalid))->toBe([]);
    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, "document.querySelector('[data-sonner-toast]') !== null");

    expect($stored())->toBe('09:15');
});

it('saves a business\'s opening hours as typed', function (): void {
    cmSettings(['publisher_type' => 'Restaurant', 'business_street_address' => '12 Aba Road', 'business_locality' => 'Port Harcourt'], SearchAndSocial::KEY);

    $page = cmNavigate(($this->signIn)($this->admin), '/admin/settings/seo');
    cmWaitUntil($page, "document.getElementById('field-business_hours-monday-opens-0') !== null");
    $page->typeSlowly('#field-business_hours-monday-opens-0', '0830', 20);
    $page->typeSlowly('#field-business_hours-monday-closes-0', '1715', 20);
    $page->click('[data-test="settings-save"]');
    cmWaitUntil($page, "document.body.innerText.includes('Search and social settings saved.')");

    $week = app(SettingsReader::class)->group(SearchAndSocial::KEY)['business_hours'];

    expect($week[0] ?? null)->toEqual(['day' => 'monday', 'hours' => [['opens' => '08:30', 'closes' => '17:15']], 'closed' => false]);
});

it('saves a plugin\'s area time field as typed', function (): void {
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();

    // The ad's form, with a time of day after its name.
    $withStart = function (array $node) use (&$withStart): array {
        $node = array_map(fn (mixed $child): mixed => is_array($child) ? $withStart($child) : $child, $node);

        if (array_is_list($node)) {
            foreach ($node as $index => $child) {
                if (is_array($child) && ($child['key'] ?? null) === 'name' && ($child['required'] ?? false) === true) {
                    array_splice($node, $index + 1, 0, [['key' => 'starts', 'type' => 'time', 'label' => 'Starts at']]);

                    break;
                }
            }
        }

        return $node;
    };
    $manifest = $withStart(PluginFixtures::manifest('placard'));
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
    $editor = User::factory()->create(['name' => 'Eve Editor'])->assignRole('editor');
    $this->actingAs($editor)->get('/admin/plugin/placard')->assertOk();

    $page = cmNavigate(($this->signIn)($editor)->resize(1440, 900), '/admin/plugin/placard/ads');
    $page->click('[data-test="area-table-add"]');
    cmWaitUntil($page, 'document.querySelector(\'[data-test="record-form"]\') !== null');
    $page->type('#field-values-name', 'Morning banner')
        ->type('#field-values-paragraph', '3')
        ->click('[data-field="versions"] [data-test="repeater-add"]')
        ->type('#field-values-versions-0-label', 'Wide');
    $page->typeSlowly('#field-values-starts', '0715', 20);
    expect(($this->shown)($page, '#field-values-starts'))->toBe('07 : 15');
    // The save bar slides in as the form changes; a click mid-slide misses.
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-bar\"]')?.getAnimations().length === 0");
    $page->click('[data-test="save-bar-save"]');
    cmWaitUntil($page, "document.body.innerText.includes('Ad saved.')");

    for ($tries = 0; $tries < 100 && ! DB::table('placard_ads')->where('name', 'Morning banner')->exists(); $tries++) {
        $page->wait(0.1);
    }

    $data = json_decode((string) DB::table('placard_ads')->where('name', 'Morning banner')->value('data'), true);

    expect($data['starts'] ?? null)->toBe('07:15');
    PlacardArea::reset();
});

it('saves the time half of a post\'s date and time on the site\'s clock', function (): void {
    ScreenRecords::settings(['general' => ['timezone' => 'Africa/Lagos']]);
    $editor = User::factory()->create(['name' => 'Eze Editor'])->assignRole('editor');
    StoredFieldRows::movieType();
    StoredFieldRows::store(StoredFieldRows::entry(TF_PREMIERE, 'premiere', ['label' => 'Premiere', 'fieldType' => 'datetime']), 1);
    $movie = lifecycleDraft($editor, 'Story of your life', 'movie');
    $edit = "/admin/content/{$movie->id}/edit";
    $this->actingAs($editor)->get($edit)->assertOk();

    $page = cmEditorSettled(cmNavigate(($this->signIn)($editor)->resize(1440, 900), $edit));
    $page->type('#editor-field-premiere-date', '2016-09-01');
    $page->typeSlowly('#editor-field-premiere-time', '1930', 20);
    expect(($this->shown)($page, '#editor-field-premiere-time'))->toBe('19 : 30');

    $before = Content::query()->findOrFail($movie->id)->working_revision_id;
    $page->click('[aria-label="Movie settings"] button:text-is("Save draft")');
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'");

    for ($tries = 0; $tries < 100 && Content::query()->findOrFail($movie->id)->working_revision_id === $before; $tries++) {
        $page->wait(0.1);
    }

    $fields = (array) ContentRevision::query()->findOrFail(Content::query()->findOrFail($movie->id)->working_revision_id)->fields;

    expect($fields[TF_PREMIERE] ?? null)->toBe('2016-09-01T18:30:00+00:00');
});
