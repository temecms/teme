<?php

declare(strict_types=1);

use App\Domain\Contents\ImportedContents;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Contents\Operations\CompleteImportedContent;
use App\Domain\Contents\Operations\Input\CompleteImportedContentInput;
use App\Domain\Plugins\Operations\EnablePlugin;
use App\Domain\Plugins\Operations\Input\EnablePluginInput;
use App\Domain\Plugins\PluginLoader;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Fixtures\Plugins\PluginFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // TestCase turns Vite off for PHP tests; the admin in a real browser needs its script.
    $this->withVite();
    $this->seed(RoleSeeder::class);

    // Both browsers are served by one application, inside the test's process,
    // which keeps the signed-in user, the session's data and queued cookies
    // from one request to the next. Each request starts afresh, as on a real
    // server; without this, every request acts as whoever signed in last.
    Event::listen(RequestHandled::class, function (): void {
        app()->forgetScopedInstances();
        auth()->forgetGuards();
        app('session.store')->flush();
        app('cookie')->flushQueuedCookies();
    });

    // Presence takes two autosaves, each two seconds after typing stops.
    pest()->browser()->timeout(15_000);

    $this->ada = User::factory()->create(['name' => 'Ada Obi'])->assignRole('editor');
    $this->bea = User::factory()->create(['name' => 'Bea Eze'])->assignRole('editor');
});

afterEach(function (): void {
    pest()->browser()->timeout(5_000);
});

it('shows two editors each other, and loses neither text when one saves over the other (I-439)', function (): void {
    $article = searchPublished($this->ada, 'Harbour notes', 'The ferry runs at dawn.');
    $edit = '/admin/content/'.$article->id.'/edit';

    // cmSignIn() starts with visit(), which opens its own browser context: two people, two sessions.
    $open = fn (User $person) => cmWaitUntil(
        cmNavigate(cmSignIn($person), $edit),
        "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'",
    );

    $ada = $open($this->ada);
    $bea = $open($this->bea);

    // Presence comes from an autosave: Bea's is in, then Ada's own names her.
    cmWaitUntil($bea, "document.querySelector('.teme-prose') !== null")
        ->type('.teme-prose', 'Bea writes about the tide.')->assertSee('Saved');
    cmWaitUntil($ada, "document.querySelector('.teme-prose') !== null")
        ->type('.teme-prose', 'Ada writes about the ferry.')->assertSee('Bea Eze is also editing.');

    // Bea saves a checkpoint; Ada's next autosave comes back stale.
    cmWaitUntil($bea, "document.querySelector('.teme-prose') !== null")
        ->keys('.teme-prose', 'Control+s');
    cmWaitUntil($ada, "document.querySelector('.teme-prose') !== null")
        ->type('.teme-prose', 'Ada writes about the ferry, and the tide.')
        ->assertSee('Someone else changed this post')
        // Its three buttons and its words stay inside the box (issue 1360).
        ->assertScript(<<<'JS'
            (() => {
                const box = document.querySelector('[role="dialog"]').getBoundingClientRect();

                return [...document.querySelectorAll('[role="dialog"] :is(button, p, h2)')].filter((part) => part.offsetWidth > 0).every((part) => part.getBoundingClientRect().right <= box.right && part.getBoundingClientRect().left >= box.left);
            })()
            JS, true);
    // The button, not the same words in bold in the dialog's explanation.
    cmClick($ada, 'button:has-text("Save mine as a new draft")')
        ->assertPathIsNot($edit);

    $working = fn (string $contentId): string => (string) DB::table('content_revisions')
        ->where('id', Content::query()->whereKey($contentId)->value('working_revision_id'))
        ->value('plain_text');
    $newDraft = Content::query()->whereKeyNot($article->id)->where('status', 'draft')->sole();

    // Neither text is lost: Bea's is the article's working revision, Ada's the new draft.
    expect($working($article->id))->toContain('Bea writes about the tide.')
        ->and($working($newDraft->id))->toContain('Ada writes about the ferry, and the tide.');
});

it('shows a plugin’s warning on the new draft page that Ada’s save as a new draft opens', function (): void {
    PluginFixtures::use(PluginFixtures::copy('warner'));
    $manifest = PluginFixtures::manifest('warner');
    app()->instance(Elevation::class, new OperatorElevation);
    app(EnablePlugin::class)->execute(new EnablePluginInput('tests/warner', $manifest['version'], $manifest['capabilities'], [], $manifest['hooks'], null));
    app()->forgetInstance(Elevation::class);
    app(PluginLoader::class)->load();

    $article = searchPublished($this->ada, 'Harbour notes', 'The ferry runs at dawn.');
    $edit = '/admin/content/'.$article->id.'/edit';

    $open = fn (User $person) => cmWaitUntil(
        cmNavigate(cmSignIn($person), $edit),
        "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'",
    );

    $ada = $open($this->ada);
    $bea = $open($this->bea);

    cmWaitUntil($bea, "document.querySelector('.teme-prose') !== null")
        ->type('.teme-prose', 'Bea writes about the tide.')->assertSee('Saved');
    cmWaitUntil($ada, "document.querySelector('.teme-prose') !== null")
        ->type('.teme-prose', 'Ada writes about the ferry.')->assertSee('Bea Eze is also editing.');

    cmWaitUntil($bea, "document.querySelector('.teme-prose') !== null")
        ->keys('.teme-prose', 'Control+s');
    cmWaitUntil($ada, "document.querySelector('.teme-prose') !== null")
        ->type('.teme-prose', 'Ada writes about the ferry, and the tide.')
        ->assertSee('Someone else changed this post');
    cmClick($ada, 'button:has-text("Save mine as a new draft")')
        ->assertPathIsNot($edit)
        ->assertSee('This ad code looks incomplete.');
});

it('takes the pictures an import brings while the article is open, and goes on saving (issue 1361)', function (): void {
    Storage::fake('media');
    Storage::fake('media-originals');
    $admin = User::factory()->create(['name' => 'Ada Admin'])->assignRole('administrator');
    $media = mediaUpload($admin, mediaJpeg(), 'harbour.jpg');
    $picture = ['id' => (string) Str::ulid(), 'mediaId' => null, 'source' => 'https://old.example.com/harbour.jpg', 'alt' => 'The harbour'];
    $article = lifecycleDraft($admin, 'Harbour notes');
    // Only an import may leave a picture on the old site: written as one would have.
    ContentRevision::query()->whereKey($article->working_revision_id)->update(['document' => json_encode(docWith(docText('The ferry runs.'), ['type' => 'image', 'attrs' => $picture]))]);

    $page = cmWaitUntil(cmNavigate(cmSignIn($admin), '/admin/content/'.$article->id.'/edit'), "document.querySelector('.teme-prose p') !== null");

    app(CompleteImportedContent::class)->execute(new CompleteImportedContentInput(
        (string) $article->id, ImportedContents::fingerprint($article->refresh()), docWith(docText('The ferry runs.'), ['type' => 'image', 'attrs' => [...$picture, 'mediaId' => $media->id, 'source' => null]]), [], (string) $admin->id,
    ));

    $page->click('.teme-prose p >> text="The ferry runs."')->keys('.teme-prose', 'End');
    $page->script("document.execCommand('insertText', false, ' Every day.')");
    cmWaitUntil($page, "document.querySelector('[data-test=\"save-state\"]')?.dataset.state === 'saved'");
    $page->assertDontSee('Someone else changed this post');

    $kept = '';

    // The save sent on top of the pictures follows the one that learned of them.
    for ($tries = 0; $tries < 40 && ! str_contains($kept, 'Every day.'); $tries++) {
        $page->wait(0.25);
        $kept = (string) DB::table('content_autosaves')->where('content_id', $article->id)->value('document');
    }

    expect($kept)->toContain('Every day.')->toContain((string) $media->id)->not->toContain('old.example.com');
    $page->assertDontSee('Someone else changed this post');
});
