<?php

declare(strict_types=1);

use App\Domain\ManageApi\Apps\AppAccess;
use App\Domain\ManageApi\ManageApiSettings;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\ManageApi\ManageApiFixture;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $this->writer = User::factory()->create(['name' => 'Wyn Writer'])->assignRole('author');
    $this->confirmed = ['auth.password_confirmed_at' => now()->getTimestamp()];
});

it('shows the switch, the limits and what is connected, never a secret', function (): void {
    ManageApiFixture::key($this->writer, ['site.read'], 'Stopped');
    DB::table('api_keys')->update(['revoked_at' => now()]);
    $secret = ManageApiFixture::key($this->writer, AppAccess::abilitiesOf(['read', 'draft', 'media']), 'Importer');

    $this->actingAs($this->admin)->get(route('settings.management-api'))
        ->assertOk()
        ->assertDontSee($secret)
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/management-api')
            ->where('values.enabled', false)
            ->where('values.changes_per_hour', 200)
            ->where('address', url('/mcp'))
            ->has('limits', 2)
            ->has('connections', 1)
            ->where('connections.0.name', 'Importer')
            ->where('connections.0.person', 'Wyn Writer')
            ->where('connections.0.start', substr($secret, 0, 12))
            ->where('connections.0.may', ['read', 'draft', 'media'])
            ->where('connections.0.only', null)
            ->where('connections.0.changes', 0));
});

it('offers whoever is looking, and accounts with a role before readers’, on a site of more than five hundred (issue 1620)', function (): void {
    User::factory()->count(501)->create(['name' => 'Aaron Reader', 'password' => 'not-hashed-again']);

    $labels = [];
    $this->actingAs($this->admin)->get(route('settings.management-api'))->assertInertia(function (Assert $page) use (&$labels): void {
        $labels = array_column($page->toArray()['props']['people'], 'label');
    });

    expect($labels)->toHaveCount(500)->toContain('Ada Admin', 'Wyn Writer')
        ->and(array_slice($labels, -1))->toBe(['Wyn Writer']);

    // With more than five hundred who have one, the person looking is there still.
    DB::statement("INSERT INTO model_has_roles (role_id, model_type, model_id) SELECT (SELECT id FROM roles WHERE name = 'author'), ?, id FROM users WHERE name = 'Aaron Reader'", [(new User)->getMorphClass()]);
    $this->admin->forceFill(['name' => 'Zed Admin'])->save();

    $this->actingAs($this->admin)->get(route('settings.management-api'))->assertInertia(fn (Assert $page) => $page->has('people', 501)->where('people.500.value', (string) $this->admin->id));
});

it('says exactly what a token from before 5.0 may do, which no tick does', function (): void {
    ManageApiFixture::key($this->writer, ['site.read', 'content.write'], 'Importer');

    $this->actingAs($this->admin)->get(route('settings.management-api'))->assertInertia(fn (Assert $page) => $page
        ->where('connections.0.may', [])
        ->where('connections.0.only', ['Read the site: whose token it is, terms and people', 'Create drafts']));
});

it('changes what a connected one may do from its next request, after the password', function (): void {
    ManageApiFixture::on();
    $secret = ManageApiFixture::key($this->admin, AppAccess::abilitiesOf(['read']), 'Importer');
    $id = (string) DB::table('api_keys')->value('id');
    $change = fn (array $may, array $session) => $this->actingAs($this->admin)->withSession($session)
        ->patch(route('settings.management-api.keys.change', $id), ['may' => $may], ['X-Inertia' => 'true', 'X-Teme-Ask-In-Place' => '1']);

    $change(['read', 'draft'], [])->assertStatus(423);
    $change([], $this->confirmed)->assertSessionHasErrors('may');
    $change(['read', 'draft'], $this->confirmed)->assertSessionHasNoErrors()->assertRedirect(route('settings.management-api'));

    $this->postJson('/api/manage/v1/items', ['type' => 'post', 'title' => 'New', 'html' => '<p>x</p>'], ManageApiFixture::headers($secret))->assertCreated();
    expect(DB::table('security_events')->where('type', 'api_key.changed')->count())->toBe(1);

    DB::table('api_keys')->update(['revoked_at' => now()]);
    $change(['read'], $this->confirmed)->assertSessionHasErrors('may');
});

it('lists what one did, twenty at a time, and undoes a line of it', function (): void {
    ManageApiFixture::on(1000);
    $secret = ManageApiFixture::key($this->admin, AppAccess::abilitiesOf(['read', 'draft']), 'Importer');
    $id = (string) DB::table('api_keys')->value('id');

    foreach (range(1, 21) as $number) {
        $this->postJson('/api/manage/v1/items', ['type' => 'post', 'title' => "Post {$number}", 'html' => '<p>x</p>'], ManageApiFixture::headers($secret))->assertCreated();
    }

    $list = fn (?string $after = null) => $this->actingAs($this->admin)->getJson(route('settings.management-api.keys.changes', ['key' => $id, ...($after === null ? [] : ['after' => $after])]))->assertOk();
    $first = $list();
    expect($first->json('changes'))->toHaveCount(20)
        ->and($first->json('changes.0'))->toMatchArray(['text' => 'Wrote the draft “Post 21”', 'undone' => false, 'undoable' => true])
        ->and($list($first->json('next'))->json('changes.*.text'))->toBe(['Wrote the draft “Post 1”'])
        ->and($list($first->json('next'))->json('next'))->toBeNull();

    $undo = fn () => $this->actingAs($this->admin)->postJson(route('settings.management-api.changes.undo', $first->json('changes.0.id')));
    $undo()->assertOk()->assertJsonPath('undone', 'Wrote the draft “Post 21”');
    $undo()->assertUnprocessable()->assertJsonValidationErrors('change');

    expect($list()->json('changes.0.undone'))->toBeTrue();
    $this->actingAs($this->admin)->get(route('settings.management-api'))->assertInertia(fn (Assert $page) => $page->where('connections.0.changes', 20));

    $editor = User::factory()->create()->assignRole('editor');
    $this->actingAs($editor)->getJson(route('settings.management-api.keys.changes', $id))->assertForbidden();
    $this->actingAs($editor)->postJson(route('settings.management-api.changes.undo', $first->json('changes.1.id')))->assertForbidden();
});

it('refuses the screen and every change to an editor', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    $this->actingAs($editor)->get(route('settings.management-api'))->assertForbidden();
    $this->actingAs($editor)->withSession($this->confirmed)
        ->postJson(route('settings.management-api.keys.store'), ['name' => 'Mine', 'user_id' => (string) $editor->id, 'may' => ['read']])
        ->assertForbidden();

    expect(DB::table('api_keys')->count())->toBe(0);
});

it('makes a key and answers its secret once, as JSON that is never stored', function (): void {
    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->postJson(route('settings.management-api.keys.store'), ['name' => 'Importer', 'user_id' => (string) $this->writer->id, 'may' => ['read', 'draft']])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('name', 'Importer')
        ->assertJson(fn ($json) => $json->where('secret', fn (string $secret): bool => (bool) preg_match('/^teme_[0-9A-Za-z]{40}$/', $secret))->etc());

    expect(DB::table('api_keys')->where('name', 'Importer')->value('user_id'))->toBe($this->writer->id);
});

it('answers 423 and makes nothing without a fresh password', function (): void {
    $this->actingAs($this->admin)
        ->postJson(route('settings.management-api.keys.store'), ['name' => 'Importer', 'user_id' => (string) $this->writer->id, 'may' => ['read']])
        ->assertStatus(423);

    expect(DB::table('api_keys')->count())->toBe(0);
});

it('answers a refused key with the field it is about', function (): void {
    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->postJson(route('settings.management-api.keys.store'), ['name' => '', 'user_id' => (string) $this->writer->id, 'may' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'abilities']);

    expect(DB::table('api_keys')->count())->toBe(0);
});

it('revokes a key', function (): void {
    ManageApiFixture::key($this->writer, ['site.read'], 'Importer');
    $id = (string) DB::table('api_keys')->value('id');

    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->delete(route('settings.management-api.keys.destroy', $id))
        ->assertRedirect(route('settings.management-api'));

    expect(DB::table('api_keys')->whereNotNull('revoked_at')->count())->toBe(1);
});

it('turns the API on and sets its limits through the settings', function (): void {
    $version = (int) DB::table('settings')->where('group_key', ManageApiSettings::KEY)->value('version');

    $this->actingAs($this->admin)->withSession($this->confirmed)
        ->put(route('settings.management-api.update'), ['values' => ['enabled' => true, 'per_minute' => 120, 'changes_per_hour' => 50, 'other' => 'x'], 'expected_version' => $version])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('settings.management-api'));

    expect(ManageApiSettings::on())->toBeTrue()
        ->and(ManageApiSettings::perMinute())->toBe(120)
        ->and(ManageApiSettings::changesPerHour())->toBe(50);
});
