<?php

declare(strict_types=1);

use App\Domain\Plugins\Area\AreaSecrets;
use App\Domain\Plugins\Area\AreaValidator;
use App\Domain\Plugins\Area\PluginAreas;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\Operations\ActOnPluginRecords;
use App\Domain\Plugins\Operations\ChangePluginSecret;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\ActOnPluginRecordsInput;
use App\Domain\Plugins\Operations\Input\ChangePluginSecretInput;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\Operations\Input\SavePluginRecordInput;
use App\Domain\Plugins\Operations\SavePluginRecord;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Plugins\Queries\PluginRecordForm;
use App\Domain\Settings\Models\SettingsGroupRecord;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Plugins\Placard\PlacardArea;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Security\OldKey;
use Tests\Fixtures\Security\SealedSecrets;

uses(RefreshDatabase::class);

foreach (glob(dirname(__DIR__, 3).'/Fixtures/plugins/placard/src/*.php') ?: [] as $file) {
    require_once $file;
}

/** The placard fixture with a secret field, that can be generated, on the ad form. */
function secretPlacard(): void
{
    $withSecret = function (array $node) use (&$withSecret): array {
        $node = array_map(fn (mixed $child): mixed => is_array($child) ? $withSecret($child) : $child, $node);

        if (array_is_list($node)) {
            foreach ($node as $index => $child) {
                if (is_array($child) && ($child['key'] ?? null) === 'terms') {
                    array_splice($node, $index + 1, 0, [
                        ['key' => 'token', 'type' => 'secret', 'label' => 'Endpoint token', 'description' => 'Sent with each call.', 'generate' => 40],
                    ]);

                    break;
                }
            }
        }

        return $node;
    };
    $manifest = $withSecret(PluginFixtures::manifest('placard'));
    PluginFixtures::use(PluginFixtures::copy('placard', $manifest));
    app(PluginRegistry::class)->flush();
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/placard', $manifest['version'], $manifest['capabilities'], [], [], null));
    app(PluginLoader::class)->load();
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    app()->instance(Elevation::class, new OperatorElevation);
    app()->instance(LoadedPlugins::class, new LoadedPlugins);
    PlacardArea::reset();
    $this->editor = User::factory()->create(['name' => 'Eden Editor'])->assignRole('editor');
    secretPlacard();
    $this->plugin = app(PluginAreas::class)->find('placard');
    $this->ad = [
        'name' => 'Sponsor banner',
        'location' => 'after_paragraph',
        'paragraph' => '3',
        'versions' => [['label' => 'Wide', 'code' => '<div>Ad</div>', 'weight' => '2']],
        'types' => ['post'],
        'terms' => [],
        'region' => 'footer',
    ];
    $this->save = fn (array $values, ?string $id = null, ?User $by = null): array => app(SavePluginRecord::class)
        ->execute(new SavePluginRecordInput('placard', 'ad', $id, $values, (string) ($by ?? $this->editor)->id));
    $this->read = fn (string $id): ?string => SettingsGroupRecord::query()->find('plugin.placard')?->secrets['store:'.AreaSecrets::key('ad', 'token', $id)] ?? null;
});

afterEach(function (): void {
    PlacardArea::reset();
    PluginFixtures::forget();
});

it('accepts a secret field with a length to generate, and refuses one in a repeater or with a wrong length', function (): void {
    $validator = app(AreaValidator::class);
    $field = ['key' => 'token', 'type' => 'secret', 'label' => 'Token', 'generate' => 32];

    expect(in_array('secret', AreaValidator::FIELD_TYPES, true))->toBeTrue()
        ->and($validator->fieldErrors($field, [], true))->toBe([])
        ->and($validator->fieldErrors([...$field, 'generate' => 8], [], true))->not->toBe([])
        ->and($validator->fieldErrors([...$field, 'generate' => 129], [], true))->not->toBe([])
        ->and($validator->fieldErrors($field, [], false))->not->toBe([])
        ->and($validator->fieldErrors([...$field, 'default' => 'x'], [], true))->not->toBe([])
        ->and($validator->fieldErrors(['key' => 'name', 'type' => 'text', 'label' => 'Name', 'generate' => 32], [], true))->not->toBe([]);
});

it('stores a set secret encrypted under the record’s key, and the plugin is told only that it is set', function (): void {
    $saved = ($this->save)([...$this->ad, 'token' => ['action' => 'set', 'value' => 'tok-secret-123']]);
    $id = $saved['id'];

    expect(($this->read)($id))->toBe('tok-secret-123')
        ->and(DB::table('settings')->where('group_key', 'plugin.placard')->value('secrets'))->not->toContain('tok-secret-123')
        ->and(json_encode(PlacardArea::$calls))->not->toContain('tok-secret-123')
        ->and(PlacardArea::$calls[0][1][2]['token'])->toBe(['set' => true])
        ->and(AreaSecrets::key('ad', 'token', $id))->toBe("area_ad_token_{$id}");
});

it('reduces a record id to lower-case letters, digits and underscores in the key', function (): void {
    expect(AreaSecrets::key('Ad', 'Token', 'A-1/b'))->toBe('area_ad_token_a_1_b');
});

it('shows a secret as set, with who saved it and when, never its value', function (): void {
    $id = ($this->save)([...$this->ad, 'token' => ['action' => 'set', 'value' => 'tok-secret-123']])['id'];

    $form = app(PluginRecordForm::class)->find($this->plugin, 'ad', $id, (string) $this->editor->id);
    $field = collect($form['sections'])->flatMap(fn (array $section): array => $section['fields'])->firstWhere('key', 'token');

    expect($form['values']['token']['set'])->toBeTrue()
        ->and($form['values']['token']['savedBy'])->toBe('Eden Editor')
        ->and($form['values']['token']['savedAt'])->toBeString()
        ->and($field['type'])->toBe('secret')
        ->and($field['generate'])->toBeTrue()
        ->and(json_encode($form))->not->toContain('tok-secret-123');

    $new = app(PluginRecordForm::class)->find($this->plugin, 'ad', null, (string) $this->editor->id);

    expect($new['values']['token']['set'])->toBeFalse();
});

it('keeps a secret a save doesn’t mention, and replaces it when asked', function (): void {
    $id = ($this->save)([...$this->ad, 'token' => ['action' => 'set', 'value' => 'first']])['id'];

    ($this->save)([...$this->ad, 'name' => 'Renamed'], $id);
    expect(($this->read)($id))->toBe('first')
        ->and(PlacardArea::$calls[array_key_last(PlacardArea::$calls)][1][2]['token'])->toBe(['set' => true]);

    ($this->save)([...$this->ad, 'token' => ['action' => 'set', 'value' => 'second']], $id);
    expect(($this->read)($id))->toBe('second');
});

it('generates a secret of the declared length, once, and the plugin never sees it', function (): void {
    $saved = ($this->save)([...$this->ad, 'token' => ['action' => 'generate']]);
    $made = $saved['generated']['token'];

    expect(strlen($made))->toBe(40)
        ->and(($this->read)($saved['id']))->toBe($made)
        ->and(json_encode(PlacardArea::$calls))->not->toContain($made);

    $again = ($this->save)([...$this->ad, 'token' => ['action' => 'generate']], $saved['id']);

    expect($again['generated']['token'])->not->toBe($made)
        ->and(($this->save)([...$this->ad, 'name' => 'Same'], $saved['id'])['generated'])->toBe([]);
});

it('removes a secret and tells the plugin it is not set', function (): void {
    $id = ($this->save)([...$this->ad, 'token' => ['action' => 'set', 'value' => 'gone-soon']])['id'];

    ($this->save)([...$this->ad, 'token' => ['action' => 'remove']], $id);

    expect(($this->read)($id))->toBeNull()
        ->and(PlacardArea::$calls[array_key_last(PlacardArea::$calls)][1][2]['token'])->toBe(['set' => false])
        ->and(app(PluginRecordForm::class)->find($this->plugin, 'ad', $id, (string) $this->editor->id)['values']['token']['set'])->toBeFalse();
});

it('refuses an empty or oversized secret, and a generate it can’t honour, writing nothing', function (array $token): void {
    expect(fn () => ($this->save)([...$this->ad, 'token' => $token]))->toThrow(ValidationException::class);
    expect(DB::table('placard_ads')->count())->toBe(0)
        ->and(SettingsGroupRecord::query()->find('plugin.placard'))->toBeNull();
})->with([
    'empty' => [['action' => 'set', 'value' => '']],
    'too long' => [['action' => 'set', 'value' => str_repeat('x', 4097)]],
]);

it('never mixes the secrets of two records whose ids reduce to one name (issue 1592)', function (): void {
    $fields = [['key' => 'token', 'type' => 'secret']];
    $by = (string) $this->editor->id;
    $set = fn (string $id, string $value): array => AreaSecrets::apply('placard', 'ad', $id, ['token' => ['action' => 'set', 'value' => $value]], [], $by);
    $isSet = fn (string $id): bool => AreaSecrets::status('placard', 'ad', $id, $fields)['token']['set'];

    $set('news-a', 'first');

    expect(fn () => $set('news_a', 'second'))->toThrow(ValidationException::class, 'Another record’s ID is too much like this one’s')
        ->and(($this->read)('news-a'))->toBe('first')
        ->and([$isSet('news-a'), $isSet('news_a')])->toBe([true, false]);

    // Neither removing nor deleting the other one touches it, and once its own record goes the name is free.
    AreaSecrets::apply('placard', 'ad', 'news_a', ['token' => ['action' => 'remove', 'value' => null]], [], $by);
    AreaSecrets::forget('placard', 'ad', ['news_a'], $fields);
    expect(($this->read)('news-a'))->toBe('first');

    AreaSecrets::forget('placard', 'ad', ['news-a'], $fields);
    $set('news_a', 'second');
    expect(($this->read)('news_a'))->toBe('second')->and($isSet('news_a'))->toBeTrue();
});

it('removes a record’s secrets when the record is deleted', function (): void {
    $id = ($this->save)([...$this->ad, 'token' => ['action' => 'set', 'value' => 'bye']])['id'];
    $other = ($this->save)([...$this->ad, 'name' => 'Other', 'token' => ['action' => 'set', 'value' => 'stay']])['id'];

    app(ActOnPluginRecords::class)->execute(new ActOnPluginRecordsInput('placard', 'ad', 'delete', [$id], true, (string) $this->editor->id));

    expect(($this->read)($id))->toBeNull()
        ->and(($this->read)($other))->toBe('stay')
        ->and(AreaSecrets::status('placard', 'ad', $id, [['key' => 'token', 'type' => 'secret']])['token']['set'])->toBeFalse();
});

it('writes nothing when the person may not use the area', function (): void {
    $nobody = User::factory()->create();

    expect(fn () => ($this->save)([...$this->ad, 'token' => ['action' => 'set', 'value' => 'nope']], null, $nobody))->toThrow(AuthorizationException::class);
    expect(DB::table('placard_ads')->count())->toBe(0)
        ->and(SettingsGroupRecord::query()->find('plugin.placard'))->toBeNull();

    $id = ($this->save)([...$this->ad, 'token' => ['action' => 'set', 'value' => 'mine']])['id'];

    expect(fn () => ($this->save)([...$this->ad, 'token' => ['action' => 'remove']], $id, $nobody))->toThrow(AuthorizationException::class);
    expect(($this->read)($id))->toBe('mine');
});

it('counts area secrets apart from a plugin’s 100 free secrets, with a limit of 2,000 of their own', function (): void {
    $kept = [];

    foreach (range(1, 100) as $number) {
        $kept['store:free_'.$number] = 'v';
    }

    foreach (range(1, AreaSecrets::MOST_KEYS) as $number) {
        $kept['store:area_ad_token_'.$number] = 'v';
    }

    DB::table('settings')->insert(['group_key' => 'plugin.placard', 'overrides' => '{}', 'version' => 0, 'secrets' => Crypt::encryptString((string) json_encode($kept))]);

    expect(AreaSecrets::full('placard', 'area_ad_token_new'))->toBeTrue()
        ->and(AreaSecrets::full('placard', 'area_ad_token_5'))->toBeFalse()
        ->and(AreaSecrets::isAreaKey('store:area_ad_token_5'))->toBeTrue()
        ->and(AreaSecrets::isAreaKey('store:free_1'))->toBeFalse();

    // 100 free keys already: a free secret is refused, though 2,000 area keys do not count against it.
    expect(fn () => app(ChangePluginSecret::class)->execute(new ChangePluginSecretInput('placard', 'one_more', 'v', (string) $this->editor->id)))->toThrow(Exception::class);
});

it('survives a re-encryption of the server’s secrets', function (): void {
    $old = OldKey::make();
    SealedSecrets::settings('plugin.placard', ['store:'.AreaSecrets::key('ad', 'token', '7') => 'keep-me'], $old->encrypter);

    $this->artisan('teme:secrets:reencrypt', ['--key-file' => tap(tempnam(sys_get_temp_dir(), 'teme-key-'), fn (string $path) => file_put_contents($path, "APP_KEY={$old->typed}\n"))])
        ->assertExitCode(0);

    expect(($this->read)('7'))->toBe('keep-me');
});
