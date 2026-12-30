<?php

declare(strict_types=1);

use App\Domain\Support\Security\Elevation;
use App\Domain\Updates\CheckForUpdates;
use App\Domain\Updates\Operations\Input\RecordReleaseWordsInput;
use App\Domain\Updates\Operations\RecordReleaseWords;
use App\Domain\Updates\WhatsNew\WhatsNew;
use App\Domain\Updates\WhatsNew\WordsFormat;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// What a release says of itself (issue 1918): written in a folder, carried by the release as one file, downloaded by the site, then part of the Teme installed.

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    config([
        'teme.version' => '0.1.0-rc.13', 'teme.tagged' => true, 'teme.updates.channel' => null, 'teme.updates.check' => true,
        'teme.updates.token' => 'github_pat_read_only', 'teme.updates.whats_new' => base_path('tests/Fixtures/Updates/whats-new'),
    ]);
    updOperator();

    $this->file = function (string $version = '0.1.0-rc.14'): string {
        $read = WordsFormat::inFolder(WhatsNew::folder('0.1.0-rc.14')) ?? throw new RuntimeException('No fixture.');

        return WordsFormat::file($version, $read['words'], $read['pictures']);
    };
    $this->asset = 'https://api.github.com/repos/temecms/teme/releases/assets/14';
    $this->storage = 'https://release-assets.githubusercontent.com/teme/whats-new.json?signed=1';
    $this->list = fn (array $overrides = []): array => [updItem('0.1.0-rc.14', ['assets' => [['name' => 'other.txt', 'url' => 'https://api.github.com/repos/temecms/teme/releases/assets/1'], ['name' => WordsFormat::FILE, 'url' => $this->asset]], ...$overrides]), updItem('0.1.0-rc.13')];
    $this->fake = function (mixed $storage, ?array $list = null): void {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.github.com/repos/temecms/teme/releases?*' => Http::response($list ?? ($this->list)(), 200),
            $this->asset => Http::response(null, 302, ['Location' => $this->storage]),
            'https://release-assets.githubusercontent.com/*' => $storage,
        ]);
    };
    $this->row = fn (string $version = '0.1.0-rc.14'): ?object => DB::table('teme_release_words')->where('version', $version)->first();
});

it('downloads a newer release’s words once, on this server, the token to GitHub’s API alone', function (): void {
    ($this->fake)(Http::response(($this->file)(), 200));

    app(CheckForUpdates::class)->run();
    app(CheckForUpdates::class)->run();

    // Two looks at the list, and the file asked for once.
    Http::assertSentCount(4);
    Http::assertSent(fn (Request $request): bool => $request->url() === $this->asset && $request->header('Authorization') === ['Bearer github_pat_read_only']);
    Http::assertSent(fn (Request $request): bool => $request->url() === $this->storage && ! $request->hasHeader('Authorization'));

    expect(($this->row)()->tries)->toBe(0)
        // The page's words are read without the pictures.
        ->and((string) ($this->row)()->words)->not->toContain('base64')->not->toContain('"data"');
});

it('shows them on Tools › Updates, each picture from this site, and where each thing will be', function (): void {
    ($this->fake)(Http::response(($this->file)(), 200));
    app(CheckForUpdates::class)->run();
    app()->forgetInstance(Elevation::class);

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('newer.0.changes', null)
        ->where('newer.0.said.highlights.0.title', 'Give your older posts another day')
        ->where('newer.0.said.highlights.0.where', 'Structure › Regions')
        ->where('newer.0.said.highlights.0.show', null)
        ->where('newer.0.said.highlights.0.picture', ['src' => '/admin/tools/updates/whats-new/0.1.0-rc.14/0', 'alt' => 'Featured posts, with Latest, Random and Chosen to choose from', 'width' => 320, 'height' => 160])
        ->where('newer.0.said.highlights.1.picture', null)
        ->has('newer.0.said.small', 5));

    $picture = $this->actingAs($this->admin)->get('/admin/tools/updates/whats-new/0.1.0-rc.14/0')->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($picture->getContent())->toBe(file_get_contents(WhatsNew::folder('0.1.0-rc.14').'/regions.png'));

    foreach (['0.1.0-rc.14/1', '0.1.0-rc.15/0', 'nothing/0'] as $none) {
        $this->actingAs($this->admin)->get("/admin/tools/updates/whats-new/{$none}")->assertNotFound();
    }

    $this->actingAs(User::factory()->create()->assignRole('editor'))->get('/admin/tools/updates/whats-new/0.1.0-rc.14/0')->assertForbidden();
});

it('keeps the same words after the update, from the Teme installed, each with the screen it opens', function (): void {
    config(['teme.version' => '0.1.0-rc.14']);
    updFake(Http::response(($this->list)(), 200));
    app(CheckForUpdates::class)->run();
    app()->forgetInstance(Elevation::class);
    Http::assertSentCount(1);

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('newer', 0)
        ->where('current.version', '0.1.0-rc.14')
        ->where('current.said.highlights.0.show', '/admin/regions')
        ->where('current.said.highlights.1.show', '/admin/navigation')
        ->where('current.changes', null));
    $this->actingAs($this->admin)->get('/admin/tools/updates/whats-new/0.1.0-rc.14/0')->assertOk()->assertHeader('Content-Type', 'image/png');
});

it('shows the changelog’s words for a release that says nothing of itself', function (): void {
    updFake(Http::response([updItem('0.1.0-rc.14', ['body' => "What it is about (#12).\n\n### Fixed\n\n- **Copy works.** It says so too (#34, #35)."]), updItem('0.1.0-rc.13')], 200));
    app(CheckForUpdates::class)->run();
    app()->forgetInstance(Elevation::class);

    $this->actingAs($this->admin)->get('/admin/tools/updates')->assertInertia(fn (Assert $page) => $page
        ->where('newer.0.said', null)
        ->where('newer.0.changes', ['intro' => 'What it is about.', 'groups' => [['heading' => 'Fixed', 'items' => [['title' => 'Copy works', 'words' => 'It says so too.']]]]]));
});

it('keeps nothing of a file that breaks a rule, tries five times, and never follows another address', function (Closure $answer): void {
    ($this->fake)($answer->call($this));

    foreach (range(1, 7) as $_) {
        app(CheckForUpdates::class)->run();
    }

    expect(($this->row)()->words)->toBeNull()->and(($this->row)()->tries)->toBe(WhatsNew::MOST_TRIES);
})->with([
    'not JSON' => [fn () => Http::response('<html>', 200)],
    'another version’s' => [fn () => Http::response(($this->file)('0.1.0-rc.15'), 200)],
    'a later format' => [fn () => Http::response(str_replace('"format":1', '"format":2', ($this->file)()), 200)],
    'a picture that isn’t one' => [fn () => Http::response((string) preg_replace('/"data":"[^"]+"/', '"data":"'.base64_encode('<svg onload="alert(1)"/>').'"', ($this->file)()), 200)],
    'too large' => [fn () => Http::response(str_repeat(' ', WordsFormat::MOST_BYTES).($this->file)(), 200)],
    'gone' => [fn () => Http::response(null, 404)],
]);

it('follows GitHub’s storage alone, and takes an address only from this repository’s files', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://api.github.com/repos/temecms/teme/releases?*' => Http::response(($this->list)(), 200),
        $this->asset => Http::response(null, 302, ['Location' => 'https://evil.example/whats-new.json']),
    ]);
    app(CheckForUpdates::class)->run();

    expect(($this->row)()->tries)->toBe(1);
});

it('takes no address that isn’t one of this repository’s files', function (string $address): void {
    updFake(Http::response(($this->list)(['assets' => [['name' => WordsFormat::FILE, 'url' => $address]]]), 200));
    app(CheckForUpdates::class)->run();

    expect(($this->row)())->toBeNull();
})->with(['https://evil.example/14', 'https://api.github.com/repos/other/teme/releases/assets/14', 'https://api.github.com/repos/temecms/teme/releases/assets/14/../../x']);

it('reads a file put in the place of another, and forgets a release once it runs', function (): void {
    ($this->fake)(Http::response(($this->file)(), 200));
    app(CheckForUpdates::class)->run();
    expect(($this->row)()->words)->not->toBeNull();

    $this->asset = 'https://api.github.com/repos/temecms/teme/releases/assets/15';
    Http::swap(new Factory);
    ($this->fake)(Http::response(null, 404));
    app(CheckForUpdates::class)->run();
    expect(($this->row)()->words)->toBeNull()->and(($this->row)()->source)->toBe($this->asset);

    config(['teme.version' => '0.1.0-rc.14']);
    app(CheckForUpdates::class)->run();
    expect(($this->row)())->toBeNull();
});

it('lets the operator alone record them, and writes nothing for anyone else', function (): void {
    app()->forgetInstance(Elevation::class);
    DB::table('teme_release_words')->insert(['version' => '0.1.0-rc.14', 'source' => $this->asset]);

    expect(fn () => app(RecordReleaseWords::class)->execute(new RecordReleaseWordsInput('0.1.0-rc.14', ($this->file)(), (string) $this->admin->id)))->toThrow(AuthorizationException::class)
        ->and(($this->row)()->words)->toBeNull();
});

it('writes the release’s file from its folder, and stops the release at what is wrong', function (): void {
    $run = fn (string $version, string $file, string $folder) => Process::path(base_path())->run([PHP_BINARY, 'scripts/whats-new.php', $version, $file, $folder]);
    $file = tempnam(sys_get_temp_dir(), 'teme-whats-new');
    $fixtures = 'tests/Fixtures/Updates/whats-new';

    expect($run('0.1.0-rc.14', $file, $fixtures)->exitCode())->toBe(0)
        ->and(WordsFormat::fromFile('0.1.0-rc.14', (string) file_get_contents($file))['words']['small'] ?? [])->toHaveCount(5)
        ->and($run('0.1.0-rc.99', $file, $fixtures)->output())->toContain('has no words of its own');

    $broken = sys_get_temp_dir().'/teme-whats-new-'.bin2hex(random_bytes(4));
    mkdir("{$broken}/9.9.9", recursive: true);
    file_put_contents("{$broken}/9.9.9/words.json", json_encode(['highlights' => [['title' => 'A title', 'words' => 'Words.', 'opens' => 'regions.index', 'picture' => ['file' => 'gone.png']]], 'small' => ['']]));
    $stopped = $run('9.9.9', $file, $broken);
    unlink($file);
    unlink("{$broken}/9.9.9/words.json");
    rmdir("{$broken}/9.9.9");
    rmdir($broken);

    expect($stopped->exitCode())->toBe(1)
        ->and($stopped->errorOutput())->toContain('Highlight 1 needs where, of at most 60 characters.')
        ->toContain('Highlight 1’s picture needs alt')
        ->toContain('Highlight 1’s picture is missing.')
        ->toContain('Smaller change 1 must be a line of at most 200 characters.');
});

it('says nothing wrong in what this Teme’s releases say, and names a screen for each highlight', function (): void {
    $problems = [];

    foreach (glob(resource_path('whats-new/*'), GLOB_ONLYDIR) ?: [] as $folder) {
        $read = WordsFormat::inFolder($folder);
        $version = basename($folder);
        $problems = [...$problems, ...array_map(fn (string $problem): string => "{$version}: {$problem}", $read['problems'] ?? ['It has no words.json.'])];

        foreach ($read['words']['highlights'] ?? [] as $highlight) {
            if (WhatsNew::address($highlight['opens']) === null) {
                $problems[] = "{$version}: “{$highlight['title']}” opens no screen: {$highlight['opens']}";
            }
        }
    }

    expect($problems)->toBe([])
        ->and(WhatsNew::address('regions.index'))->toBe('/admin/regions')
        // A page with something to fill in, a form's address and no page at all.
        ->and(WhatsNew::address('content.edit'))->toBeNull()
        ->and(WhatsNew::address('tools.updates.check'))->toBeNull()
        ->and(WhatsNew::address('nothing'))->toBeNull();
});
