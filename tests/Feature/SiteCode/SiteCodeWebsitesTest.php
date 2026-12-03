<?php

declare(strict_types=1);

use App\Domain\Site\Policy\PolicyMode;
use App\Domain\SiteCode\Models\SiteCodeEntry;
use App\Domain\SiteCode\Operations\Input\SaveSiteCodeInput;
use App\Domain\SiteCode\Operations\SaveSiteCode;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['teme.theme_paths' => [base_path('tests/Fixtures/themes/good')]]);
    themeActivate('good');
    $this->admin = User::factory()->create()->assignRole('administrator');
});

/**
 * Saves an entry with these websites by kind, as the admin, with the password asked again.
 *
 * @param  array<string, list<string>>  $websites
 */
function scwSave(User $admin, array $websites, ?string $entryId = null): SiteCodeEntry
{
    /** @var array{id: string} $result */
    $result = scElevated(fn (): array => app(SaveSiteCode::class)->execute(new SaveSiteCodeInput($entryId, 'Chat widget', 'body-end', '<div id="chat"></div>', true, (string) $admin->id, [], $websites)));

    return SiteCodeEntry::query()->findOrFail($result['id']);
}

/**
 * The public policy's directives, by name, as the home page sends it.
 *
 * @return array<string, list<string>>
 */
function scwPolicy(): array
{
    $header = (string) addrGet('/')->assertOk()->headers->get((string) PolicyMode::current()->header());
    $directives = [];

    foreach (explode(';', $header) as $directive) {
        $parts = preg_split('/\s+/', trim($directive)) ?: [];
        $directives[(string) array_shift($parts)] = $parts;
    }

    return $directives;
}

it('lets each website an entry names into only the directives of the kinds named for it, and forms only when asked', function (): void {
    scwSave($this->admin, ['connect' => ["chat.example.net\r\n  CHAT.example.net "], 'frame' => ['https://widget.example.net/']]);
    $policy = scwPolicy();

    expect($policy['connect-src'])->toContain('https://chat.example.net')
        ->and($policy['frame-src'])->toContain('https://widget.example.net')
        ->and($policy['frame-src'])->not->toContain('https://chat.example.net')
        ->and($policy['script-src'])->not->toContain('https://chat.example.net')
        ->and($policy['form-action'])->toBe(["'self'"]);

    scwSave($this->admin, ['form' => ['forms.example.net']]);

    expect(scwPolicy()['form-action'])->toContain('https://forms.example.net');
});

it('refuses a new website that is a wide wildcard or a shared host, writing nothing', function (string $host): void {
    expect(fn () => scwSave($this->admin, ['script' => [$host]]))->toThrow(ValidationException::class)
        ->and(SiteCodeEntry::query()->count())->toBe(0);
})->with(['*.com', '*.co.uk', 'cdn.jsdelivr.net', 'https:']);

it('keeps a website an entry already named when it is saved again, though the rules would refuse it now', function (): void {
    $entry = scwSave($this->admin, ['script' => ['widget.example.net']]);
    DB::table('site_code_entries')->where('id', $entry->id)->update(['websites' => json_encode(['script' => ['cdn.jsdelivr.net']])]);

    expect(scwSave($this->admin, ['script' => ['cdn.jsdelivr.net'], 'img' => ['px.example.net']], $entry->id)->websites)
        ->toEqual(['script' => ['cdn.jsdelivr.net'], 'img' => ['px.example.net']]);
});

it('gives an entry\'s hosts declared before the update every kind they joined then, so no entry breaks', function (): void {
    $migration = require database_path('migrations/2027_12_11_110100_add_websites_to_site_code_entries.php');
    $migration->down();

    DB::table('site_code_entries')->insert([
        ['id' => '01jwebsites000000000000001', 'name' => 'Analytics', 'placement' => 'head', 'code' => '<script></script>', 'enabled' => true, 'origins' => json_encode(['plausible.io', '*.example.com']), 'created_at' => now(), 'updated_at' => now()],
        ['id' => '01jwebsites000000000000002', 'name' => 'Banner', 'placement' => 'head', 'code' => '<p></p>', 'enabled' => true, 'origins' => '[]', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $migration->up();
    $websites = SiteCodeEntry::query()->orderBy('id')->get()->map(fn (SiteCodeEntry $entry): array => $entry->websites)->all();

    expect($websites[1])->toBe([])
        ->and(array_keys($websites[0]))->toEqualCanonicalizing(['script', 'style', 'font', 'img', 'media', 'connect', 'frame', 'form'])
        ->and($websites[0]['form'])->toBe(['plausible.io', '*.example.com'])
        ->and(scwPolicy()['form-action'])->toContain('https://plausible.io');
});

it('saves the form\'s websites by kind and puts a refused one under its own kind', function (): void {
    $as = fn () => $this->actingAs($this->admin)->withSession(scConfirmed())->from('/admin/settings/site-code');
    $form = ['name' => 'Chat widget', 'placement' => 'body-end', 'code' => '<div id="chat"></div>', 'on' => '1'];

    $as()->post('/admin/settings/site-code', [...$form, 'websites' => ['connect' => "chat.example.net\n", 'frame' => '', 'form' => 'forms.example.net']])
        ->assertRedirect('/admin/settings/site-code')
        ->assertSessionHasNoErrors();

    expect(SiteCodeEntry::query()->sole()->websites)->toEqual(['connect' => ['chat.example.net'], 'form' => ['forms.example.net']]);

    $as()->post('/admin/settings/site-code', [...$form, 'websites' => ['img' => '*.co.uk']])
        ->assertSessionHasErrors('websites.img');
    expect(SiteCodeEntry::query()->count())->toBe(1);
});
