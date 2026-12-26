<?php

declare(strict_types=1);

use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Plugins\Drafter\Drafter;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once dirname(__DIR__, 2).'/Fixtures/plugins/drafter/src/Drafter.php';

uses(RefreshDatabase::class);

/*
 * The spots of the editor a plugin's page may fill (issue 1362): who is
 * offered them, what they are told, and what a manifest may say.
 */
beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    // Enabled the way an administrator enables it, so the loader starts it in the browser's server.
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PluginFixtures::use('drafter');
    $manifest = app(PluginRegistry::class)->find('tests/drafter')?->manifest;
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/drafter', $manifest?->version() ?? '', $manifest?->capabilities() ?? [], [], [], null));
    app(PluginLoader::class)->load();

    Drafter::$asked = [];
    $this->author = User::factory()->create()->assignRole('author');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->post = lifecycleDraft($this->editor, 'Harbour news');
});

afterEach(fn () => PluginFixtures::forget());

it('offers whoever writes the panes, the field’s control and the picker’s tab, each with its files', function (): void {
    $this->actingAs($this->editor)->get(route('content.edit', $this->post->id))->assertInertia(fn (Assert $page) => $page
        ->has('spots.panes', 2)
        ->where('spots.panes.0.label', 'Improve this draft')
        ->where('spots.panes.0.plugin', 'Drafter')
        ->where('spots.fields.0.field', 'networks'));

    $spots = $this->getJson(route('media.picker', ['kinds' => ['image']]))->assertOk()->json('spots');
    expect($spots)->toHaveCount(1)->and($spots[0]['label'])->toBe('Drafter photos')
        ->and($this->get($spots[0]['script'])->assertOk()->headers->get('Content-Type'))->toContain('text/javascript');
});

it('tells the plugin which item is open, and refuses one the person may not edit', function (): void {
    $data = route('plugins.page.data', ['drafter', 'improve']);
    $act = route('plugins.page.act', ['drafter', 'photos', 'bring']);

    $this->actingAs($this->editor)->getJson($data.'?item='.$this->post->id)->assertOk()->assertJsonPath('data.suggestion.to', 'The ferry leaves at nine.');
    $this->postJson($act.'?item='.$this->post->id)->assertOk()->assertJsonPath('accepted', true);
    expect(Drafter::$asked)->toBe([['improve', $this->post->id], ['photos.bring', $this->post->id]]);

    // Another person's draft is not an author's to edit.
    $this->actingAs($this->author)->getJson($data.'?item='.$this->post->id)->assertForbidden();
    $this->postJson($act.'?item='.$this->post->id)->assertForbidden();
    $this->getJson($data)->assertOk();
});

it('draws a spot only where it belongs, never as a page of its own', function (): void {
    $this->actingAs($this->editor)->get(route('plugins.page', ['drafter', 'improve']))->assertNotFound();
});

it('refuses a field’s control that names no field of the plugin’s own, and a place that isn’t one', function (): void {
    $manifest = PluginFixtures::manifest('drafter');
    $manifest['contributes']['pages'][1]['field'] = 'nowhere';
    $manifest['contributes']['pages'][2]['place'] = 'sidebar';
    PluginFixtures::use(PluginFixtures::copy('drafter', $manifest));

    expect(app(PluginRegistry::class)->find('tests/drafter')?->problems)
        ->toContain('The page schedule must name the field it draws, one of those in contributes.searchSection.')
        ->toContain('The page photos must sit in content, tools, settings, editor, editor-field, picker, home, list, media, settings-page, screen, any-screen, form-field, form-preview.');
});
