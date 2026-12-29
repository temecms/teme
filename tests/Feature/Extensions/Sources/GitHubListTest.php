<?php

declare(strict_types=1);

use App\Domain\Extensions\Installer\ComposerResult;
use App\Domain\Extensions\Installer\ComposerRunner;
use App\Domain\Extensions\Installer\ProjectFile;
use App\Domain\Extensions\Models\ExtensionSourceRecord;
use App\Domain\Extensions\Sources\ExtensionRequest;
use App\Domain\Extensions\Sources\GitHubList;
use App\Domain\Extensions\Sources\GitHubRefused;
use App\Domain\Extensions\Sources\GitHubTags;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Fixtures\Extensions\ExtensionsFolder;
use Tests\Fixtures\Extensions\GitHubAnswers;

uses(RefreshDatabase::class);

/*
 * Packages from an address on GitHub, listed by Teme so that Composer asks
 * GitHub's API nothing (issue 1835).
 */
beforeEach(function (): void {
    config(['teme.version' => '0.5.0']);
    app()->instance(Elevation::class, new OperatorElevation);
    $this->folder = ExtensionsFolder::make();
    $this->list = app(GitHubList::class);
    /** A release whose lock holds these packages, as Composer locked them from their repositories on GitHub. */
    $this->release = function (array $packages, array $repositories, array $require = []): string {
        $id = strtolower((string) Str::ulid());
        $path = $this->folder->store->create($id);
        (new ProjectFile)->write($path, (new ProjectFile)->compose(['require' => $require], ExtensionsFolder::pins(), $repositories, false, array_fill_keys(array_keys($require), 'git')));
        file_put_contents($path.'/composer.lock', json_encode([
            'content-hash' => str_repeat('0', 32), 'packages' => array_values($packages), 'packages-dev' => [], 'aliases' => [],
            'minimum-stability' => 'stable', 'stability-flags' => (object) [], 'prefer-stable' => true, 'prefer-lowest' => false,
            'platform' => (object) [], 'platform-dev' => (object) [], 'plugin-api-version' => '2.6.0',
        ]));

        return $id;
    };
    $this->locked = fn (string $name, string $version, string $type = 'teme-plugin'): array => [
        'name' => $name, 'version' => $version, 'type' => $type, 'require' => (object) [], 'notification-url' => 'https://packagist.org/downloads/',
        'dist' => ['type' => 'zip', 'url' => "https://api.github.com/repos/{$name}/zipball/".GitHubAnswers::commit($version), 'reference' => GitHubAnswers::commit($version), 'shasum' => ''],
    ];
    $this->listed = fn (): array => array_map(array_keys(...), json_decode((string) file_get_contents($this->folder->root.'/github/packages.json'), true)['packages']);
    $this->vcs = fn (string $name): array => ['type' => 'vcs', 'url' => "https://github.com/{$name}.git"];
    $this->entry = ['type' => 'composer', 'url' => GitHubList::repositoryUrl($this->folder->root)];
});

afterEach(function (): void {
    $this->folder->delete();
});

/** The files a package has at each of its tags, and its tags. */
function ghPackage(string $name, array $tags, array $composer = []): array
{
    $answers = [GitHubAnswers::address($name) => Http::response(GitHubAnswers::tags($tags))];

    foreach ($tags as $tag) {
        $answers["https://raw.githubusercontent.com/{$name}/".GitHubAnswers::commit($tag).'/composer.json'] = Http::response(['name' => $name, 'type' => 'teme-plugin', 'autoload' => ['psr-4' => ['Acme\\' => 'src/']], 'scripts' => ['x' => 'y'], ...$composer]);
    }

    return $answers;
}

it('reads a repository’s tags as Git does, an annotated one by its commit', function (): void {
    Http::fake([GitHubAnswers::address('acme/tips') => Http::response(GitHubAnswers::tags(['v1.0.0', 'v1.1.0']))]);

    expect(app(GitHubTags::class)->of('acme/tips'))->toBe(['v1.0.0' => GitHubAnswers::commit('v1.0.0'), 'v1.1.0' => GitHubAnswers::commit('v1.1.0')]);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Git-Protocol', 'version=2') && $request->body() === "0014command=ls-refs\n00010009peel\n001aref-prefix refs/tags/\n0000");
});

it('chooses the newest versions a constraint allows, and an unstable one only when asked for', function (): void {
    $tags = ['latest', '2.0.0-beta1', 'v1.9.0', 'v1.10.0', '0.9'];

    expect(GitHubTags::newest($tags))->toBe(['v1.10.0'])
        ->and(GitHubTags::newest($tags, 5, '^1.0'))->toBe(['v1.10.0', 'v1.9.0'])
        ->and(GitHubTags::newest($tags, 5, '2.0.0-beta1'))->toBe(['2.0.0-beta1'])
        ->and(GitHubTags::newest(['one', 'two']))->toBe([]);
});

it('lists the package asked for and what is installed, asking only about the first and never GitHub’s API', function (): void {
    Http::fake([...ghPackage('acme/tips', ['v1.0.0', 'v1.1.0', 'v2.0.0']), '*' => Http::response('', 404)]);
    $release = $this->folder->store->path(($this->release)([($this->locked)('acme/other', 'v3.0.0'), ($this->locked)('acme/shelf', '1.0.0')], [($this->vcs)('acme/other'), ($this->vcs)('acme/gone')]));

    $project = $this->list->fit((new ProjectFile)->read($release), $release, $this->folder->root, [], 'https://github.com/acme/tips', '^1.0');

    // In place of the repositories, before Packagist's switch; one nothing comes from any more is dropped.
    expect($project['repositories'])->toBe([$this->entry, ['packagist.org' => false]])
        ->and($project['extra']['teme']['github'])->toEqualCanonicalizing(['https://github.com/acme/other', 'https://github.com/acme/tips'])
        ->and(($this->listed)())->toBe(['acme/other' => ['v3.0.0'], 'acme/tips' => ['v1.1.0', 'v1.0.0', 'v2.0.0']]);

    $entry = json_decode((string) file_get_contents($this->folder->root.'/github/packages.json'), true)['packages']['acme/tips']['v1.1.0'];
    $commit = GitHubAnswers::commit('v1.1.0');
    expect($entry)->toMatchArray(['version' => 'v1.1.0', 'autoload' => ['psr-4' => ['Acme\\' => 'src/']]])->not->toHaveKey('scripts')
        ->and($entry['dist'])->toMatchArray(['url' => "https://codeload.github.com/acme/tips/legacy.zip/{$commit}", 'reference' => $commit]);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.github.com') || str_contains($request->url(), 'acme/other'));
});

it('reads a version’s file once, and again when its tag moved', function (): void {
    Http::fake([...ghPackage('acme/tips', ['v1.0.0']), '*' => Http::response('', 404)]);
    $release = $this->folder->store->path(($this->release)([], []));
    $fit = fn (): array => $this->list->fit((new ProjectFile)->read($release), $release, $this->folder->root, [], 'https://github.com/acme/tips', '*');

    $fit();
    $fit();

    Http::assertSentCount(3);
});

it('leaves the repositories to Composer while a GitHub token is saved, and takes them back without it', function (): void {
    Http::fake();
    $auth = ['github-oauth' => ['github.com' => 'the-token']];
    $release = $this->folder->store->path(($this->release)([($this->locked)('acme/other', 'v3.0.0')], [($this->vcs)('acme/other')]));
    $without = $this->list->fit((new ProjectFile)->read($release), $release, $this->folder->root, []);
    $with = $this->list->fit($without, $release, $this->folder->root, $auth);

    expect($without['repositories'][0])->toBe($this->entry)
        ->and($with['repositories'])->toBe([['type' => 'vcs', 'url' => 'https://github.com/acme/other'], ['packagist.org' => false]])
        ->and($this->list->fit($with, $release, $this->folder->root, [])['repositories'][0])->toBe($this->entry);
    Http::assertNothingSent();
});

it('leaves a branch, and a repository anywhere else, to Composer', function (): void {
    Http::fake();
    $elsewhere = ['type' => 'vcs', 'url' => 'https://gitlab.com/acme/plugin.git'];
    $release = $this->folder->store->path(($this->release)([], [$elsewhere]));

    expect($this->list->fit((new ProjectFile)->read($release), $release, $this->folder->root, [])['repositories'])->toBe([$elsewhere, ['packagist.org' => false]])
        ->and($this->list->fit((new ProjectFile)->read($release), $release, $this->folder->root, [], 'https://github.com/acme/tips', 'dev-main')['repositories'])
        ->toBe([$elsewhere, ['type' => 'vcs', 'url' => 'https://github.com/acme/tips'], ['packagist.org' => false]]);
    Http::assertNothingSent();
});

it('finds a renamed repository’s files under its new name', function (): void {
    Http::fake([
        GitHubAnswers::address('acme/old') => Http::response(GitHubAnswers::tags(['v1.0.0'])),
        'https://github.com/acme/old' => Http::response('', 301, ['Location' => 'https://github.com/acme/new']),
        ...ghPackage('acme/new', ['v1.0.0']),
        '*' => Http::response('', 404),
    ]);
    $release = $this->folder->store->path(($this->release)([], []));

    $project = $this->list->fit((new ProjectFile)->read($release), $release, $this->folder->root, [], 'https://github.com/acme/old', '^1.0');

    expect(($this->listed)())->toBe(['acme/new' => ['v1.0.0']])
        ->and($project['extra']['teme']['github'])->toBe(['https://github.com/acme/old', 'https://github.com/acme/new']);
});

it('skips an installed package’s repository that is gone when all are asked, and stops when GitHub answers no more', function (): void {
    $answer = 401;
    Http::fake(function (Request $request) use (&$answer) {
        return Http::response('', $answer);
    });
    $release = $this->folder->store->path(($this->release)([($this->locked)('acme/other', 'v3.0.0')], [($this->vcs)('acme/other')]));
    $all = fn (): array => $this->list->fit((new ProjectFile)->read($release), $release, $this->folder->root, [], every: true);

    $all();
    expect(($this->listed)())->toBe(['acme/other' => ['v3.0.0']]);

    $answer = 429;
    expect($all)->toThrow(GitHubRefused::class, 'Try again in an hour.');
});

it('gives Composer the list when a plugin is installed from GitHub, and says it plainly when GitHub still refuses', function (): void {
    Http::fake([...ghPackage('acme/tips', ['v1.0.0']), '*' => Http::response('', 404)]);
    $composer = new class('composer', $this->folder->root) extends ComposerRunner
    {
        /** @var array<string, mixed>|null */
        public ?array $project = null;

        public function change(ExtensionRequest $request, string $release, #[SensitiveParameter] array $auth = [], array $blocking = []): ComposerResult
        {
            $this->project = (new ProjectFile)->read($release);

            return new ComposerResult(100, 'Could not authenticate against github.com: GitHub API limit (60 calls/hr) is exhausted, could not fetch https://api.github.com/repos/acme/lib.');
        }
    };
    $source = ExtensionSourceRecord::query()->create(['kind' => 'git', 'label' => 'Tips', 'url' => 'https://github.com/acme/tips']);
    $id = strtolower((string) Str::ulid());
    DB::table('extension_requests')->insert(['id' => $id, 'action' => 'install', 'kind' => 'plugin', 'package' => 'acme/tips', 'constraint' => '^1.0', 'source_kind' => 'git', 'source_id' => $source->id, 'status' => 'requested', 'requested_at' => now()]);
    $runner = $this->folder->runner(composer: $composer);

    for ($pass = 0; $pass < 6; $pass++) {
        $runner->tick();
    }

    expect($composer->project['repositories'] ?? null)->toBe([$this->entry, ['packagist.org' => false]])
        ->and(DB::table('extension_requests')->where('id', $id)->first())->status->toBe('failed')
        ->error->toBe('GitHub has had too many questions from this server and answers no more for now. Try again in an hour.');
});

it('finds a newer version of a plugin installed before the list was, without writing to the release that runs', function (): void {
    Http::fake([...ghPackage('acme/tips', ['v1.0.0', 'v1.1.0']), '*' => Http::response('', 404)]);
    $id = ($this->release)([($this->locked)('acme/tips', 'v1.0.0')], [($this->vcs)('acme/tips')], ['acme/tips' => '^1.0']);
    $this->folder->stamp($id);
    $this->folder->store->swap($id);
    $before = file_get_contents($this->folder->store->path($id).'/composer.json');

    $this->folder->runner()->tick();

    expect(DB::table('extension_update_checks')->value('error'))->toBeNull()
        ->and(DB::table('extension_updates')->sole())->toMatchObject(['package' => 'acme/tips', 'installed' => 'v1.0.0', 'latest' => 'v1.1.0', 'blocked' => null])
        ->and(file_get_contents($this->folder->store->path($id).'/composer.json'))->toBe($before);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.github.com'));
})->group('composer');
