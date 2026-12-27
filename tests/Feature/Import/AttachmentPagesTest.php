<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Phases\Check\CheckStep;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Import\Phases\Media\MediaParentsStep;
use App\Domain\Import\Phases\SecondPass\PassTargets;
use App\Domain\Import\Planning\ImportChoices;
use App\Domain\Import\Planning\SiteAnalysis;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Import\Source\SourcePage;
use App\Domain\Import\Source\SourceReader;
use App\Domain\Media\MediaUrls;
use App\Domain\Media\Models\Media;
use App\Domain\Redirects\Models\Redirect;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Import\ImportRecords;
use Tests\Fixtures\Import\OldSite;
use Tests\Fixtures\Languages\Languages;
use Tests\Fixtures\Languages\LanguageSite;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost']);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->importer = User::factory()->create()->assignRole('administrator');
    [$this->source, $this->run, $this->token] = OldSite::running('pages');
    $this->post = addrPublished($this->importer, 'Harbour news');
});

/**
 * An imported attachment of the source, uploaded for WordPress's post 7,
 * whose page was at this path; its media item.
 */
function apAttachment(string $sourceId, string $runId, User $actor, int $id, string $page, int $parent = 7): Media
{
    $media = mediaUpload($actor, mediaJpeg(100 + $id, 100), "photo-{$id}.jpg");
    ImportRecords::entry($sourceId, $runId, 'attachment', (string) $id, 'created', [
        'teme_type' => 'media',
        'teme_id' => $media->id,
        'facts' => json_encode(['duplicate' => false, 'parent' => $parent, 'page_path' => $page], JSON_THROW_ON_ERROR),
    ]);

    return $media;
}

/**
 * WordPress's post $id as the posts phase leaves it: imported as $item.
 */
function apPost(string $sourceId, string $runId, int $id, Content $item): void
{
    ImportRecords::entry($sourceId, $runId, 'post', (string) $id, 'created', ['teme_type' => 'content', 'teme_id' => $item->id]);
}

/**
 * The address check run to its end as the operator, with these choices; its
 * messages, recorded as the run's own.
 *
 * @param  array<string, mixed>  $choices
 *
 * @return list<ImportMessage>
 */
function apCheck(string $sourceId, string $runId, string $token, OldSite $site, array $choices): array
{
    return scElevated(fn (): array => OldSite::walk(app(CheckStep::class), new ImportContext($runId, $sourceId, ImportRunKind::Full, JobActor::operator(), null, 0, $choices), $site, $token));
}

/**
 * The media step run to its end as the operator, with these choices; the
 * words of the run's messages.
 *
 * @param  array<string, mixed>  $choices
 *
 * @return list<string>
 */
function apRun(string $sourceId, string $runId, array $choices): array
{
    $reader = new class implements SourceReader
    {
        public function page(string $list, array $query, int $afterId, int $limit): SourcePage
        {
            throw new LogicException('The step reads nothing from the old site.');
        }

        public function whole(string $list, array $query = []): array
        {
            throw new LogicException('The step reads nothing from the old site.');
        }
    };

    return scElevated(function () use ($sourceId, $runId, $choices, $reader): array {
        $context = new ImportContext($runId, $sourceId, ImportRunKind::Full, JobActor::operator(), null, 0, $choices);
        $words = [];
        $cursor = null;

        do {
            $result = app(MediaParentsStep::class)->run($context, $reader, $cursor);
            $words = [...$words, ...array_map(fn ($message): string => $message->message, $result->messages)];
            $cursor = $result->cursor;
        } while ($cursor !== null);

        return $words;
    });
}

it('sends an old attachment page on from under a language’s prefix, which no redirect can start at, as the import chose', function (string $choice): void {
    Languages::set(['fr']);
    apPost($this->source, $this->run, 7, $this->post);
    $media = apAttachment($this->source, $this->run, $this->importer, 12, 'fr/harbour-news/photo-12');
    DB::table('import_runs')->where('id', $this->run)->update(['choices' => json_encode(['attachment_pages' => $choice])]);

    // Said nowhere: the rule answers it, so the step makes no redirect and refuses none.
    expect(apRun($this->source, $this->run, ['attachment_pages' => $choice]))->toBe([])
        ->and(Redirect::query()->count())->toBe(0);

    $answer = addrGet('/fr/harbour-news/photo-12/');
    $expected = $choice === 'file' ? MediaUrls::largest($media->fresh()?->variants ?? [], (string) $media->id) : 'http://localhost/harbour-news/';

    expect($answer->status())->toBe(301)
        ->and($answer->headers->get('Location'))->toBe($expected);
})->with(['the file' => 'file', 'the post' => 'post']);

it('sends an old attachment page to its file when it was uploaded for no post, whatever was chosen', function (): void {
    $media = apAttachment($this->source, $this->run, $this->importer, 12, 'harbour-news/photo-12');
    DB::table('import_map')->where('teme_id', $media->id)->update(['facts' => json_encode(['duplicate' => false, 'parent' => 0, 'page_path' => 'fr/photo-12'])]);
    Languages::set(['fr']);
    DB::table('import_runs')->where('id', $this->run)->update(['choices' => json_encode(['attachment_pages' => 'post'])]);

    expect(addrGet('/fr/photo-12/')->headers->get('Location'))->toBe(MediaUrls::largest($media->fresh()?->variants ?? [], (string) $media->id));
});

it('leaves an address that is no old attachment page, and a live page, alone', function (): void {
    Languages::set(['fr']);
    apAttachment($this->source, $this->run, $this->importer, 12, 'fr/harbour-news/photo-12');

    expect(addrGet('/fr/harbour-news/photo-99/')->status())->toBe(404)
        ->and(addrGet('/harbour-news/')->status())->toBe(200);
});

it('writes no redirect for any page, and follows the latest import’s choice, a person’s own redirect first (issue 1860)', function (): void {
    apPost($this->source, $this->run, 7, $this->post);
    $media = apAttachment($this->source, $this->run, $this->importer, 12, 'photo-12');
    $file = MediaUrls::largest($media->fresh()?->variants ?? [], (string) $media->id);
    $chosen = function (string $choice): array {
        DB::table('import_runs')->where('id', $this->run)->update(['choices' => json_encode(['attachment_pages' => $choice])]);
        $said = apRun($this->source, $this->run, ['attachment_pages' => $choice]);
        $answer = addrGet('/photo-12/');

        return [$said, Redirect::query()->where('origin', 'import')->count(), $answer->status(), $answer->headers->get('Location')];
    };

    expect($chosen('file'))->toBe([[], 0, 301, $file])
        // The file is still recorded as uploaded for the post: only where the page leads is chosen.
        ->and($media->fresh()?->uploaded_for)->toBe($this->post->id)
        ->and($chosen('post'))->toBe([[], 0, 301, 'http://localhost/harbour-news/'])
        ->and($chosen('none'))->toBe([[], 0, 404, null]);

    rdSaved('/photo-12/', '/harbour-news/');

    expect($chosen('file'))->toBe([[], 0, 301, 'http://localhost/harbour-news/']);
});

it('shows one line for each site’s old attachment pages on Tools › Redirects, and switches them all as one (issue 1860)', function (): void {
    apAttachment($this->source, $this->run, $this->importer, 12, 'photo-12');
    apAttachment($this->source, $this->run, $this->importer, 13, 'photo-13');
    DB::table('import_runs')->where('id', $this->run)->update(['choices' => json_encode(['attachment_pages' => 'file'])]);
    $lines = fn (string $query = ''): array => $this->actingAs($this->importer)->get("/admin/tools/redirects{$query}")->assertOk()->viewData('page')['props']['attachmentPages'];
    $line = ['source' => $this->source, 'host' => 'old.example', 'count' => 2, 'to' => 'file', 'on' => true];

    expect($lines())->toBe([$line])
        // A search looks through the redirects themselves.
        ->and($lines('?search=photo'))->toBe([]);

    $this->actingAs(User::factory()->create()->assignRole('author'))->post("/admin/tools/redirects/attachment-pages/{$this->source}", ['on' => false])->assertForbidden();
    $this->actingAs($this->importer)->post("/admin/tools/redirects/attachment-pages/{$this->source}", ['on' => false])->assertRedirect();

    expect($lines())->toBe([[...$line, 'on' => false]])
        ->and(addrGet('/photo-12/')->status())->toBe(404);

    $this->actingAs($this->importer)->post("/admin/tools/redirects/attachment-pages/{$this->source}", ['on' => true]);

    expect(addrGet('/photo-12/')->status())->toBe(301);
});

it('takes in the redirects an earlier release wrote, but none a person changed (issue 1860)', function (): void {
    apPost($this->source, $this->run, 7, $this->post);
    $migration = require database_path('migrations/2027_12_31_101800_answer_old_attachment_pages_by_one_rule.php');
    $migration->down();
    $row = function (int $id, array $changed = [], string $kind = 'content'): void {
        $media = apAttachment($this->source, $this->run, $this->importer, $id, "photo-{$id}");
        Redirect::query()->create(['source' => "photo-{$id}", 'kind' => 'exact', 'status' => 301, 'target_kind' => $kind, 'target' => $kind === 'media' ? $media->id : $this->post->id, 'note' => '', 'origin' => 'import', 'enabled' => true, ...$changed]);
    };

    $row(12);
    $row(13, kind: 'media');
    $row(14, ['enabled' => false]);
    $row(15, ['target_kind' => 'address', 'target' => '/elsewhere/', 'target_path' => 'elsewhere']);
    $row(16, ['note' => 'Keep this one.']);
    $row(17, ['status' => 302]);
    $row(18, ['origin' => 'manual']);
    // Brought by the old site's own redirect plugin, for no attachment page.
    Redirect::query()->create(['source' => 'old-news', 'kind' => 'exact', 'status' => 301, 'target_kind' => 'content', 'target' => $this->post->id, 'note' => '', 'origin' => 'import', 'enabled' => true]);

    $migration->up();

    expect(Redirect::query()->orderBy('source')->pluck('source')->all())->toBe(['old-news', 'photo-14', 'photo-15', 'photo-16', 'photo-17', 'photo-18'])
        ->and(addrGet('/photo-12/')->headers->get('Location'))->toBe('http://localhost/harbour-news/')
        ->and(addrGet('/photo-14/')->status())->toBe(301);
});

it('offers the default of the SEO plugin the old site used: Yoast SEO the file, Rank Math the post, any other or none the file', function (string $plugin, string $expected): void {
    $report = ['sections' => ['seo' => ['plugins' => [$plugin => '1.0']]]];
    $form = app(ImportChoices::class)->form(SiteAnalysis::fromReport($report), (string) $this->importer->id);

    expect($form['attachmentPages'])->toBe($expected)
        ->and(app(ImportChoices::class)->form(SiteAnalysis::noReport(), (string) $this->importer->id)['attachmentPages'])->toBe('file');
})->with([['yoast', 'file'], ['rank_math', 'post'], ['aioseo', 'file'], ['seopress', 'file']]);

it('checks the choice against the three it offers, and keeps it with the run’s other choices', function (): void {
    $analysis = SiteAnalysis::noReport();
    $input = ['owner' => (string) $this->importer->id, 'roles' => [], 'outside_images' => []];
    $choices = app(ImportChoices::class);

    expect($choices->validated([...$input, 'attachment_pages' => 'file'], $analysis)['choices']['attachment_pages'])->toBe('file')
        ->and($choices->validated([...$input, 'attachment_pages' => 'post'], $analysis)['choices']['attachment_pages'])->toBe('post')
        ->and($choices->validated([...$input, 'attachment_pages' => 'none'], $analysis)['choices']['attachment_pages'])->toBe('none')
        ->and($choices->validated($input, $analysis)['choices']['attachment_pages'])->toBe('file');

    expect(fn () => $choices->validated([...$input, 'attachment_pages' => 'home'], $analysis))->toThrow(ValidationException::class);
});

it('counts the attachment pages it sends on in one line, and holds none of them up', function (): void {
    Languages::set(['fr']);
    [$source, $run, $token] = [$this->source, $this->run, $this->token];
    apPost($source, $run, 7, $this->post);
    apAttachment($source, $run, $this->importer, 12, 'fr/harbour-news/photo-12');
    apAttachment($source, $run, $this->importer, 13, 'fr/harbour-news/photo-13');
    $site = (new OldSite)->urls('attachment_page', [
        ['id' => 12, 'url' => OldSite::HOME.'/fr/harbour-news/photo-12/'],
        ['id' => 13, 'url' => OldSite::HOME.'/fr/harbour-news/photo-13/'],
        ['id' => 14, 'url' => OldSite::HOME.'/fr/harbour-news/photo-14/'],
    ]);

    DB::table('import_runs')->where('id', $run)->update(['choices' => json_encode(['attachment_pages' => 'post'])]);
    $said = apCheck($source, $run, $token, $site, ['attachment_pages' => 'post']);

    // Two are handled and counted; the third has no media item here, so it stays what it was.
    expect(array_map(fn ($message): array => [$message->code, $message->message], $said))->toBe([
        ['check.not-found', '/fr/harbour-news/photo-14/, an attachment page on the old site, answers “not found” here. Bring what it showed, or add a redirect for it in Tools › Redirects.'],
        ['check.attachment-pages', '2 old attachment pages now redirect to their posts, or to the file when a page has none.'],
    ]);
});

it('says ready to switch once every old attachment page is handled', function (): void {
    Languages::set(['fr']);
    [$source, $run, $token] = [$this->source, $this->run, $this->token];
    apPost($source, $run, 7, $this->post);
    apAttachment($source, $run, $this->importer, 12, 'fr/harbour-news/photo-12');
    $site = (new OldSite)->urls('attachment_page', [['id' => 12, 'url' => OldSite::HOME.'/fr/harbour-news/photo-12/']]);

    DB::table('import_runs')->where('id', $run)->update(['choices' => json_encode(['attachment_pages' => 'file'])]);
    apCheck($source, $run, $token, $site, ['attachment_pages' => 'file']);
    DB::table('import_runs')->where('id', $run)->update(['state' => 'finished', 'phase' => null, 'phase_token' => null, 'ended_at' => now()]);

    expect(DB::table('import_messages')->where('run_id', $run)->pluck('message', 'code')->all())->toBe(['check.attachment-pages' => '1 old attachment page now redirects to its file in the media library.'])
        ->and(app(ImportScreen::class)->report($run)['ready'])->toBeTrue();
});

it('sends a page under a language’s prefix to the post of its own language, not the media’s Uploaded for', function (): void {
    $site = LanguageSite::build();
    apPost($this->source, $this->run, 7, Content::query()->findOrFail($site->post));
    apPost($this->source, $this->run, 8, Content::query()->findOrFail($site->postFr));
    $french = apAttachment($this->source, $this->run, $this->importer, 12, 'fr/bonjour/photo-12', 8);
    $english = apAttachment($this->source, $this->run, $this->importer, 13, 'hello/photo-13', 7);
    DB::table('media')->whereIn('id', [$french->id, $english->id])->update(['uploaded_for' => $site->post]);
    DB::table('import_runs')->where('id', $this->run)->update(['choices' => json_encode(['attachment_pages' => 'post'])]);

    $fr = (string) addrGet('/fr/bonjour/photo-12/')->headers->get('Location');
    $en = (string) addrGet('/hello/photo-13/')->headers->get('Location');

    expect($fr)->toStartWith('http://localhost/fr/')
        ->and($en)->not->toBe('')
        ->and($en)->not->toContain('/fr/')
        ->and($fr)->not->toBe($en);
});

it('asks nothing of the old attachment pages the person chose not to keep (issue 1860)', function (): void {
    [$source, $run, $token] = [$this->source, $this->run, $this->token];
    apAttachment($source, $run, $this->importer, 12, 'photo-12');
    DB::table('import_runs')->where('id', $run)->update(['choices' => json_encode(['attachment_pages' => 'none'])]);

    expect(apCheck($source, $run, $token, (new OldSite)->urls('attachment_page', [['id' => 12, 'url' => OldSite::HOME.'/photo-12/']]), ['attachment_pages' => 'none']))->toBe([]);
});

it('links to a media item or its post by ID where an article linked to an old attachment page (issue 1860)', function (): void {
    apPost($this->source, $this->run, 7, $this->post);
    $media = apAttachment($this->source, $this->run, $this->importer, 12, 'photo-12');
    $leads = function (string $choice): ?array {
        DB::table('import_runs')->where('id', $this->run)->update(['choices' => json_encode(['attachment_pages' => $choice])]);

        return (new PassTargets($this->source))->page('/photo-12');
    };

    expect($leads('post'))->toBe(['kind' => 'content', 'id' => $this->post->id])
        ->and($leads('file'))->toBe(['kind' => 'media', 'id' => $media->id])
        ->and((new PassTargets($this->source))->page('/photo-99'))->toBeNull();
});
