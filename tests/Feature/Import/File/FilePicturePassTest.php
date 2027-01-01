<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Fields\BuiltInFields;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Jobs\SwapPictures;
use App\Domain\Import\Models\ImportMapEntry;
use App\Domain\Import\Models\ImportMessageRecord;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Operations\Input\StartMediaPassInput;
use App\Domain\Import\Operations\StartMediaPass;
use App\Domain\Import\Phases\SourceRef;
use App\Domain\Import\Queries\ImportMap;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Import\Queries\ImportSources;
use App\Domain\Media\Models\Media;
use App\Domain\Support\Security\DeniedElevation;
use App\Domain\Support\Security\Elevation;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Import\ExportFiles;
use Tests\Fixtures\Import\FakeCompanion;
use Tests\Fixtures\Import\FileImports;

uses(RefreshDatabase::class);

/*
 * The articles first, then the pictures (#716): the import of an export
 * file brings the posts with their pictures shown from the old site, then a
 * picture pass starts by itself, brings every media file and swaps each
 * post's outside pictures for the library's.
 */

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost']);
    Storage::fake('local');
    Storage::fake('media');
    Storage::fake('media-originals');
    Sleep::fake();
    Http::fake(function (Request $request): ?PromiseInterface {
        $url = parse_url($request->url());
        $path = (string) ($url['path'] ?? '/');

        if (($url['host'] ?? '') !== FakeCompanion::HOST) {
            return null;
        }

        if (str_starts_with($path, '/wp-content/uploads/')) {
            if ($this->oldFilesGone ?? false) {
                return Http::response('', 404);
            }

            return str_ends_with($path, '.pdf')
                ? Http::response("%PDF-1.4\n% {$path}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n", 200, ['Content-Type' => 'application/pdf'])
                // Each file its own picture, told apart by the length of its name.
                : Http::response(dlJpeg(600 + strlen($path)), 200, ['Content-Type' => 'image/jpeg']);
        }

        return $path === '/wp-json/teme/v1/redirects' ? Http::response(['api' => 1, 'limit' => 500, 'next' => null, 'items' => []]) : null;
    });
    importFake();
    $this->admin = User::factory()->create()->assignRole('administrator');

    // Post 12 shows the harbour's large size, and has the harbour as its featured image.
    $this->src = 'https://old.example/wp-content/uploads/2024/05/Harbour-1024x683.jpg';
    $this->bytes = (string) preg_replace_callback('~<item>.*?</item>~s', function (array $item): string {
        if (! str_contains($item[0], '<wp:post_id>12</wp:post_id>') || str_contains($item[0], 'attachment')) {
            return $item[0];
        }

        $item[0] = str_replace('<wp:meta_value><![CDATA[41]]></wp:meta_value>', '<wp:meta_value><![CDATA[12]]></wp:meta_value>', $item[0]);

        return (string) preg_replace(
            '~<content:encoded><!\[CDATA\[.*?\]\]></content:encoded>~s',
            '<content:encoded><![CDATA[<!-- wp:image {"id":12} --><figure class="wp-block-image"><img src="'.$this->src.'" alt="Boats" width="1024" height="683" class="wp-image-12"/></figure><!-- /wp:image -->]]></content:encoded>',
            $item[0],
            1,
        );
    }, (string) file_get_contents(ExportFiles::path('companion-site.xml')));
});

/**
 * Post 12's working revision.
 */
function ppPost(): ContentRevision
{
    $post = ImportMapEntry::query()->where('object_type', 'post')->where('object_id', '12')->sole();

    return ContentRevision::query()->findOrFail(DB::table('contents')->where('id', $post->teme_id)->value('working_revision_id'));
}

/**
 * The export with this as post 12's words, this as reusable block 88's, and
 * two more pictures attached to the post: 15, Quay.jpg, and 16, Boatyard.jpg.
 */
function ppExport(string $bytes, string $words, string $block = ''): string
{
    $harbour = '';

    $bytes = (string) preg_replace_callback('~<item>.*?</item>~s', function (array $item) use ($words, $block, &$harbour): string {
        $isFile = str_contains($item[0], '<![CDATA[attachment]]>');

        if ($isFile && str_contains($item[0], '<wp:post_id>12</wp:post_id>')) {
            $harbour = $item[0];
        }

        $new = match (true) {
            $isFile => null,
            str_contains($item[0], '<wp:post_id>12</wp:post_id>') => $words,
            str_contains($item[0], '<wp:post_id>88</wp:post_id>') && $block !== '' => $block,
            default => null,
        };

        return $new === null ? $item[0] : (string) preg_replace_callback('~<content:encoded>.*?</content:encoded>~s', fn (): string => "<content:encoded><![CDATA[{$new}]]></content:encoded>", $item[0], 1);
    }, $bytes);

    $more = '';

    foreach ([15 => 'Quay', 16 => 'Boatyard'] as $id => $name) {
        $copy = str_replace(['<wp:post_id>12<', '<wp:post_parent>7<', 'Harbour-scaled.jpg]]', 'harbour-at-dawn', '/harbour/harbour/'], ["<wp:post_id>{$id}<", '<wp:post_parent>12<', "{$name}.jpg]]", strtolower($name), '/harbour/'.strtolower($name).'/'], $harbour);
        // Its own metadata: WordPress kept no other sizes.
        $more .= preg_replace('~<!\[CDATA\[a:7:.*?\]\]>~s', '<![CDATA[a:3:{s:5:"width";i:800;s:6:"height";i:600;s:4:"file";s:'.strlen("2024/05/{$name}.jpg").':"2024/05/'.$name.'.jpg";}]]>', $copy);
    }

    return str_replace('</channel>', $more.'</channel>', $bytes);
}

/** A gallery block of these pictures, by file name, with this caption. */
function ppGallery(array $files, string $caption = ''): string
{
    $images = implode('', array_map(fn (string $name, int $id): string => '<!-- wp:image {"id":'.$id.'} --><figure class="wp-block-image"><img src="https://old.example/wp-content/uploads/2024/05/'.$name.'.jpg" alt="'.$name.'" class="wp-image-'.$id.'"/></figure><!-- /wp:image -->', $files, array_keys($files)));

    return '<!-- wp:gallery --><figure class="wp-block-gallery has-nested-images">'.$images.($caption === '' ? '' : '<figcaption class="blocks-gallery-caption">'.$caption.'</figcaption>').'</figure><!-- /wp:gallery -->';
}

it('keeps every gallery’s pictures while their files come later, and makes it a gallery once they are here (issues 1455, 1470)', function (): void {
    $this->bytes = ppExport(
        $this->bytes,
        ppGallery([15 => 'Quay', 16 => 'Boatyard'], 'The <strong>yard</strong>')
            .'<!-- wp:shortcode -->[gallery ids="16,15"]<!-- /wp:shortcode -->'
            .'<!-- wp:shortcode -->[gallery]<!-- /wp:shortcode -->'
            .'<!-- wp:block {"ref":88} /-->',
        ppGallery([12 => 'Harbour', 15 => 'Quay'], 'From the block'),
    );
    $this->oldFilesGone = true;
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $this->bytes), ['media' => 'later']);
    $shown = fn (): array => array_map(fn (array $node): string => match ($node['type']) {
        'image' => 'image '.basename((string) ($node['attrs']['source'] ?? 'here')),
        'gallery' => 'gallery',
        default => $node['type'].' '.implode('', array_column($node['content'] ?? [], 'text')),
    }, ppPost()->document['content']);

    // The files don't come yet: the pictures show from the old site, one after the other.
    expect($shown())->toBe([
        'image Quay.jpg', 'image Boatyard.jpg', 'paragraph The yard',
        'image Boatyard.jpg', 'image Quay.jpg',
        'image Quay.jpg', 'image Boatyard.jpg',
        'image Harbour.jpg', 'image Quay.jpg', 'paragraph From the block',
    ]);

    $this->oldFilesGone = false;
    app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id));
    $file = fn (int $id): ?string => app(ImportMap::class)->entry((string) $run->source_id, SourceRef::of('attachment', $id))?->teme_id;
    $content = ppPost()->document['content'];

    expect($shown())->toBe(['gallery', 'gallery', 'gallery', 'gallery'])
        ->and(array_column(array_column($content, 'attrs'), 'mediaIds'))->toBe([
            [$file(15), $file(16)], [$file(16), $file(15)], [$file(15), $file(16)], [$file(12), $file(15)],
        ])
        ->and($content[0]['attrs']['caption']['content'][0]['content'][1])->toEqual(['type' => 'text', 'text' => 'yard', 'marks' => [['type' => 'bold']]])
        ->and($content[3]['attrs']['caption'])->toBe('From the block')
        ->and(ImportMapEntry::query()->where('object_type', 'post')->where('object_id', '12')->sole()->facts['waiting_media'])->toBe([]);
});

it('keeps the pictures in a block Teme can’t convert, from the old site until they come and from another site for good (issues 1469, 1839)', function (): void {
    $html = '<!-- wp:builder/box --><div class="box"><p>Our quay <img src="/wp-content/uploads/2024/05/Quay-300x200.jpg" alt="Quay" class="wp-image-15"></p><p>Theirs <img src="https://photos.friend.example/cat.jpg" alt="A cat"></p></div><!-- /wp:builder/box -->';
    $this->bytes = ppExport($this->bytes, $html);
    $this->oldFilesGone = true;
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $this->bytes), ['media' => 'later']);
    $pictures = function (): array {
        $card = collect(ppPost()->document['content'])->firstWhere('type', 'imported');

        return [$card['attrs']['markup'][0]['children'][1]['attrs'], $card['attrs']['markup'][1]['children'][1]['attrs']];
    };
    $theirs = ['source' => 'https://photos.friend.example/cat.jpg', 'alt' => 'A cat'];

    expect($pictures())->toEqual([['source' => 'https://old.example/wp-content/uploads/2024/05/Quay-300x200.jpg', 'alt' => 'Quay'], $theirs])
        // The admin's policy lets the editor show both.
        ->and(app(ImportSources::class)->pictureHosts())->toBe(['old.example', 'photos.friend.example']);

    $page = addrGet('/'.trim((string) DB::table('paths')->where('target_id', ppPost()->content_id)->where('is_current', true)->value('path'), '/').'/')->assertOk();
    expect($page->getContent())->toContain('<img src="https://photos.friend.example/cat.jpg" alt="A cat"');

    $this->oldFilesGone = false;
    app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id));

    expect($pictures())->toEqual([['mediaId' => app(ImportMap::class)->entry((string) $run->source_id, SourceRef::of('attachment', 15))?->teme_id, 'alt' => 'Quay'], $theirs])
        ->and(ImportMapEntry::query()->where('object_type', 'post')->where('object_id', '12')->sole()->facts['waiting_media'])->toBe([]);
});

it('brings the pictures after the articles by itself, and swaps each post\'s outside pictures for the library\'s (#716)', function (): void {
    $jobs = [];
    Queue::after(function (JobProcessed $event) use (&$jobs): void {
        $jobs[] = $event->job->resolveName();
    });
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $this->bytes), ['media' => 'later'], ['media_lanes' => 2]);
    $pass = ImportRun::query()->where('follows_run_id', $run->id)->sole();
    $harbour = app(ImportMap::class)->entry((string) $run->source_id, SourceRef::of('attachment', 12))?->teme_id;
    $revision = ppPost();
    $card = collect($revision->document['content'])->firstWhere('type', 'image');

    expect($run->fresh()->state)->toBe(ImportRunState::Finished)
        ->and($pass->kind)->toBe(ImportRunKind::MediaPass)
        ->and($pass->state)->toBe(ImportRunState::Finished)
        ->and($pass->options['media_lanes'])->toBe(2)
        ->and(Media::query()->count())->toBe(2)
        ->and($harbour)->not->toBeNull()
        // Swapped as its file came, a page of posts at a time, not only by the second pass after.
        ->and($jobs)->toContain(SwapPictures::class)
        ->and($card['attrs']['mediaId'])->toBe($harbour)
        ->and($card['attrs']['source'] ?? null)->toBeNull()
        ->and($card['attrs']['alt'])->toBe('Boats')
        ->and($revision->fields[BuiltInFields::FEATURED_IMAGE])->toBe(['id' => $harbour, 'alt' => 'Boats moored in a grey harbour', 'decorative' => false])
        ->and(ImportMapEntry::query()->where('object_type', 'post')->where('object_id', '12')->sole()->facts['waiting_media'])->toBe([]);
});

it('gives a post its own social image once that file is here (issue 1478)', function (): void {
    $meta = fn (string $key, string $value): string => "<wp:postmeta><wp:meta_key><![CDATA[{$key}]]></wp:meta_key><wp:meta_value><![CDATA[{$value}]]></wp:meta_value></wp:postmeta>";
    $social = $meta('_yoast_wpseo_opengraph-image-id', '15').$meta('_yoast_wpseo_opengraph-image', 'https://old.example/wp-content/uploads/2024/05/Quay.jpg');
    $bytes = ppExport($this->bytes, '<!-- wp:paragraph --><p>Boats.</p><!-- /wp:paragraph -->');
    $bytes = (string) preg_replace_callback('~<item>.*?</item>~s', fn (array $item): string => str_contains($item[0], '<wp:post_id>12</wp:post_id>') && ! str_contains($item[0], 'attachment')
        ? str_replace('</item>', $social.'</item>', $item[0])
        : $item[0], $bytes);
    $this->oldFilesGone = true;
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $bytes), ['media' => 'later']);

    expect(ppPost()->fields)->not->toHaveKey(BuiltInFields::SOCIAL_IMAGE);

    $this->oldFilesGone = false;
    app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id));
    $quay = app(ImportMap::class)->entry((string) $run->source_id, SourceRef::of('attachment', 15))?->teme_id;

    expect($quay)->not->toBeNull()
        ->and(ppPost()->fields[BuiltInFields::SOCIAL_IMAGE] ?? null)->toBe(['id' => $quay, 'alt' => null, 'decorative' => false])
        ->and(ImportMapEntry::query()->where('object_type', 'post')->where('object_id', '12')->sole()->facts['waiting_media'])->toBe([]);
});

it('starts the picture pass after a person-started import with no password session, as the worker does', function (): void {
    $file = FileImports::ready('companion-site.xml', $this->admin, $this->bytes);
    $run = ImportRun::query()->create([
        'source_id' => $file->source_id,
        'file_id' => $file->id,
        'kind' => ImportRunKind::Full,
        'state' => ImportRunState::Finished,
        'options' => ['pause_ms' => 0],
        'choices' => ['media' => 'later'],
        'started_by' => $this->admin->id,
        'started_at' => now(),
        'high_water_at' => now(),
        'ended_at' => now(),
    ]);
    Queue::fake();
    app()->instance(Elevation::class, new DeniedElevation);

    $started = app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id));

    expect(ImportRun::query()->findOrFail($started['runId'])->kind)->toBe(ImportRunKind::MediaPass)
        ->and(ImportRun::query()->findOrFail($started['runId'])->follows_run_id)->toBe($run->id);
});

it('tries the files again in a pass started by hand, and leaves a post changed here as it is, saying so (#716)', function (): void {
    $this->oldFilesGone = true;
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $this->bytes), ['media' => 'later']);
    $first = ImportRun::query()->where('follows_run_id', $run->id)->sole();

    // The old site answers again; meanwhile a person saved the post here.
    $this->oldFilesGone = false;
    $revision = ppPost();
    docSave(Content::query()->findOrFail($revision->content_id), $this->admin, docWith(...[...$revision->document['content'], docText('Edited here.')]));

    $again = app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id));
    $post = ImportMapEntry::query()->where('object_type', 'post')->where('object_id', '12')->sole();
    $card = collect(ppPost()->document['content'])->firstWhere('type', 'image');

    expect($first->state)->toBe(ImportRunState::Finished)
        ->and(ImportMessageRecord::query()->where('run_id', $first->id)->where('code', 'pictures.left')->pluck('message')->all())->toBe([
            '1 post still shows pictures from old.example, because their files couldn’t be copied here. They stop showing when that site closes: bring the pictures again from the import screen while it’s up.',
        ])
        ->and(ImportRun::query()->findOrFail($again['runId'])->state)->toBe(ImportRunState::Finished)
        ->and(Media::query()->count())->toBe(2)
        ->and($card['attrs']['source'])->toBe($this->src)
        ->and($card['attrs']['mediaId'])->toBeNull()
        ->and(ImportMessageRecord::query()->where('map_id', $post->id)->where('run_id', $again['runId'])->pluck('code')->all())->toBe(['second-pass.pictures-changed-here']);
});

it('refuses a pass after an import that downloaded its pictures, or before it finished (#716)', function (string $media, ImportRunState $state, string $message): void {
    $file = FileImports::ready('companion-site.xml', $this->admin);
    $run = ImportRun::query()->create(['source_id' => $file->source_id, 'file_id' => $file->id, 'kind' => ImportRunKind::Full, 'state' => $state, 'options' => ['pause_ms' => 0], 'choices' => ['media' => $media], 'started_at' => now(), 'high_water_at' => now(),
        ...($state === ImportRunState::Running ? ['phase' => 'content', 'phase_token' => strtolower((string) Str::ulid())] : ['ended_at' => now()])]);

    expect(fn () => app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id)))
        ->toThrow(ValidationException::class, $message)
        ->and(ImportRun::query()->where('follows_run_id', $run->id)->count())->toBe(0);
})->with([
    'downloaded with the articles' => ['download', ImportRunState::Finished, 'Only an import that brought the articles first has pictures to bring after.'],
    'still running' => ['later', ImportRunState::Running, 'The pictures come once the articles’ import has finished.'],
]);

it('shows the picture pass under the import, and brings the pictures again from the screen (#716)', function (): void {
    $this->oldFilesGone = true;
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $this->bytes), ['media' => 'later']);
    $first = ImportRun::query()->where('follows_run_id', $run->id)->sole();

    expect(app(ImportScreen::class)->run((string) $run->id)['picturePass'])->toBe([
        'id' => (string) $first->id, 'state' => 'finished', 'stateLabel' => 'Finished',
        'href' => "/admin/tools/import/{$run->source_id}?run={$first->id}", 'files' => 0, 'total' => 2, 'waiting' => 1, 'again' => true,
    ]);

    $this->oldFilesGone = false;
    $this->actingAs($this->admin)->post("/admin/tools/import/runs/{$run->id}/pictures")->assertRedirect();

    expect(app(ImportScreen::class)->run((string) $run->id)['picturePass'])->toMatchArray(['files' => 2, 'waiting' => 0, 'again' => false])
        ->and(collect(ppPost()->document['content'])->firstWhere('type', 'image')['attrs']['source'])->toBeNull();
});

it('stops counting a post whose outside pictures a person replaced here, and does not offer them again (issue 736)', function (): void {
    $this->oldFilesGone = true;
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $this->bytes), ['media' => 'later']);
    $first = ImportRun::query()->where('follows_run_id', $run->id)->sole();

    // A person replaces the post's pictures here, then the old site answers again.
    $revision = ppPost();
    docSave(Content::query()->findOrFail($revision->content_id), $this->admin, docWith(docText('Written afresh.')), collect((array) $revision->fields)->except(BuiltInFields::FEATURED_IMAGE)->all());
    $this->oldFilesGone = false;
    $again = app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id));
    $post = ImportMapEntry::query()->where('object_type', 'post')->where('object_id', '12')->sole();

    expect($first->state)->toBe(ImportRunState::Finished)
        ->and($post->facts['waiting_media'])->toBe([])
        ->and(ImportMessageRecord::query()->where('map_id', $post->id)->where('run_id', $again['runId'])->pluck('code')->all())->toBe([])
        ->and(app(ImportScreen::class)->run((string) $run->id)['picturePass'])->toMatchArray(['waiting' => 0, 'again' => false]);
});

it('keeps counting a post edited elsewhere that still shows an outside picture, and says so once (issue 736)', function (): void {
    $this->oldFilesGone = true;
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $this->bytes), ['media' => 'later']);

    $this->oldFilesGone = false;
    $revision = ppPost();
    docSave(Content::query()->findOrFail($revision->content_id), $this->admin, docWith(...[...$revision->document['content'], docText('Edited here.')]));
    $again = app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id));
    $post = ImportMapEntry::query()->where('object_type', 'post')->where('object_id', '12')->sole();

    expect($post->facts['waiting_media'])->not->toBe([])
        ->and(ImportMessageRecord::query()->where('map_id', $post->id)->where('run_id', $again['runId'])->pluck('code')->all())->toBe(['second-pass.pictures-changed-here']);
});

it('refuses to bring the pictures again once the export file is gone, and doesn’t offer it (issue 1475)', function (): void {
    $this->oldFilesGone = true;
    $run = FileImports::run(FileImports::ready('companion-site.xml', $this->admin, $this->bytes), ['media' => 'later']);
    $offered = fn (): ?bool => app(ImportScreen::class)->report((string) $run->id)['picturePass']['again'] ?? null;
    $before = ImportRun::query()->count();
    DB::table('import_files')->where('id', $run->file_id)->update(['deleted_at' => now()]);

    expect(fn () => app(StartMediaPass::class)->execute(new StartMediaPassInput((string) $run->id, (string) $this->admin->id)))
        ->toThrow(ValidationException::class, 'Teme no longer has that export file.')
        ->and(ImportRun::query()->count())->toBe($before)
        ->and($offered())->not->toBeTrue();
});
