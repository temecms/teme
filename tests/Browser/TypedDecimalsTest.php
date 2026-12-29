<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Teme\Testing\InteractsWithTeme;
use Tests\Fixtures\Plugins\PluginFixtures;

/*
 * A number typed one key at a time, 1.05 among them, stays as it is typed in
 * every number box a plugin or a theme has (issue 1924).
 */

uses(RefreshDatabase::class, InteractsWithTeme::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Each request starts afresh, as on a real server (TwoEditorsTest).
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // Made once a test's plugin is enabled, as enabling one sets the site up first.
    $this->person = fn (): User => User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');

    $this->typed = function (mixed $page, string $field): mixed {
        cmWaitUntil($page, "document.querySelector('{$field}') !== null");
        $page->page()->locator($field)->press('Control+a');

        foreach (['1', '.', '0', '5'] as $key) {
            $page->page()->locator($field)->press($key);
        }

        return $page->assertValue($field, '1.05');
    };
});

afterEach(fn () => PluginFixtures::forget());

it('takes 1.05 in a plugin’s Search and social tab', function (): void {
    config(['teme.version' => PluginFixtures::TEME]);
    $this->plugin(PluginFixtures::path('seokit'))->enable();
    $admin = ($this->person)();
    $post = lifecycleDraft($admin, 'Harbour news');
    $edit = "/admin/content/{$post->id}/edit";
    $this->actingAs($admin)->get($edit)->assertOk();

    $page = cmOpenSearch(cmEditorSettled(cmNavigate(cmSignIn($admin), $edit)));
    $page->click('[data-test="search-section"] [role="tab"]:text-is("SEO Kit")');

    ($this->typed)($page, '#editor-plugin_seokit-score')
        ->assertScript("document.querySelector('#editor-plugin_seokit-score').validity.valid", true);
});

it('takes 1.05 in the form of a plugin’s record', function (): void {
    config(['teme.version' => PluginFixtures::TEME]);
    $contributes = PluginFixtures::manifest('placard')['contributes'];
    $contributes['area']['records'][0]['sections'][0]['fields'][] = ['key' => 'rate', 'type' => 'number', 'label' => 'Rate', 'min' => 0, 'max' => 20];
    $this->plugin(PluginFixtures::copy('placard', ['contributes' => $contributes]))->enable();
    $admin = ($this->person)();
    $form = '/admin/plugin/placard/records/ad/new';
    $this->actingAs($admin)->get($form)->assertOk();

    ($this->typed)(cmNavigate(cmSignIn($admin)->resize(1280, 900), $form), '#field-values-rate')
        ->assertScript("document.querySelector('#field-values-rate').validity.valid", true);
});

it('shows 1.05 as typed in a theme’s settings, whose numbers are whole ones, never 15', function (): void {
    $parent = sys_get_temp_dir().'/teme-numbers-'.bin2hex(random_bytes(4));
    File::copyDirectory(base_path('tests/Fixtures/themes/good'), "{$parent}/good");
    $manifest = json_decode((string) file_get_contents("{$parent}/good/teme-theme.json"), true);
    $manifest['requires'] = ['teme' => '>=0.1'];
    $manifest['settings'][] = ['key' => 'columns', 'type' => 'number', 'label' => 'Columns', 'fieldset' => 'content', 'min' => 1, 'max' => 20, 'default' => 3];
    file_put_contents("{$parent}/good/teme-theme.json", json_encode($manifest, JSON_UNESCAPED_SLASHES));
    config(['teme.theme_paths' => ["{$parent}/good"]]);
    themeActivate('good');

    try {
        $page = cmNavigate(cmSignIn(($this->person)())->resize(1280, 900), '/admin/themes/good/settings');
        cmWaitUntil($page, 'document.querySelector(\'[data-group="theme-settings-content"]\') !== null');
        $page->click('[data-group="theme-settings-content"]');

        ($this->typed)($page, '#design-columns')
            ->assertScript("document.querySelector('#design-columns').validity.stepMismatch", true);
    } finally {
        File::deleteDirectory($parent);
    }
});
