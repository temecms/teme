<?php

declare(strict_types=1);

use App\Domain\Media\ImageMarkup;
use App\Domain\Media\Images\ImageEdits;
use App\Domain\Media\Images\ImageEngine;
use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\MediaCopyFormat;
use App\Domain\Media\MediaVariants;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\RecordMediaVariantsInput;
use App\Domain\Media\Operations\RecordMediaVariants;
use App\Domain\Media\StorageKeys;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * An engine that counts the copies it makes, around the real one.
 */
function countingEngine(): object
{
    $real = app(ImageEngine::class);
    $counter = new class($real) implements ImageEngine
    {
        public int $copies = 0;

        public function __construct(private readonly ImageEngine $real) {}

        public function canDecode(string $mimeType): bool
        {
            return $this->real->canDecode($mimeType);
        }

        public function canEncode(string $format): bool
        {
            return $this->real->canEncode($format);
        }

        public function inspect(string $path): ?array
        {
            return $this->real->inspect($path);
        }

        public function variants(string $source, array $widths, int $thumbnail, int $focalX, int $focalY, string $directory, array $share = [], string $format = 'webp', ?ImageEdits $edits = null): array
        {
            return $this->real->variants($source, $widths, $thumbnail, $focalX, $focalY, $directory, $share, $format, $edits);
        }

        public function copy(string $source, string $key, ?array $size, int $thumbnail, int $focalX, int $focalY, string $directory, string $format = 'webp', ?ImageEdits $edits = null): array
        {
            $this->copies++;

            return $this->real->copy($source, $key, $size, $thumbnail, $focalX, $focalY, $directory, $format, $edits);
        }

        public function reencode(string $bytes, int $longestSide, int $quality): ?array
        {
            return $this->real->reencode($bytes, $longestSide, $quality);
        }

        public function colour(string $bytes): ?string
        {
            return $this->real->colour($bytes);
        }
    };
    app()->instance(ImageEngine::class, $counter);

    return $counter;
}

/** An uploaded picture with none of its copies, as an import leaves it. */
function copiesBare(User $author, int $width = 1600, int $height = 900): Media
{
    $media = mediaUpload($author, mediaJpeg($width, $height))->refresh();

    foreach ($media->variants as $variant) {
        Storage::disk('media')->delete($variant['path']);
    }

    DB::table('media')->where('id', $media->id)->update(['variants' => '{}']);

    return $media->refresh();
}

function copyAddress(Media $media, string $key, string $extension = 'webp'): string
{
    return '/storage/media/'.StorageKeys::variant($media->id, $media->file_version, $media->name, $key, $extension);
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('author');
});

it('names every size of an item that has no copies, at the address each will be made at', function (): void {
    $media = copiesBare($this->author);

    $copies = MediaCopies::forModel($media);

    expect(array_keys($copies))->toEqualCanonicalizing(['w320', 'w640', 'w960', 'w1280', 'w1600', 'thumb'])
        ->and($copies['w640']['path'])->toBe(StorageKeys::variant($media->id, 1, $media->name, 'w640'))
        ->and($copies['w640'])->toMatchArray(['width' => 640, 'height' => 360])
        ->and($copies['thumb'])->toMatchArray(['width' => 300, 'height' => 300]);

    Storage::disk('media')->assertMissing($copies['w640']['path']);
});

it('draws a page\'s image with every size in its srcset before any copy exists', function (): void {
    $media = copiesBare($this->author);

    $html = app(ImageMarkup::class)->render($media->id, 'content');

    $disk = Storage::disk('media');

    expect($html)->toContain($disk->url(StorageKeys::variant($media->id, 1, $media->name, 'w320')).' 320w')
        ->and($html)->toContain($disk->url(StorageKeys::variant($media->id, 1, $media->name, 'w1600')).' 1600w')
        ->and($html)->toContain('src="');
});

it('makes a copy the first time it is asked for, records it, and answers with the file', function (): void {
    $media = copiesBare($this->author);
    $engine = countingEngine();

    $first = $this->get(copyAddress($media, 'w640'));

    $first->assertOk()
        ->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
    Storage::disk('media')->assertExists(StorageKeys::variant($media->id, 1, $media->name, 'w640'));
    expect($media->refresh()->variants['w640'])->toMatchArray(['width' => 640, 'height' => 360])
        ->and($engine->copies)->toBe(1);

    // The second request finds the file and makes nothing.
    $this->get(copyAddress($media, 'w640'))->assertOk();

    expect($engine->copies)->toBe(1)
        ->and(array_keys($media->refresh()->variants))->toBe(['w640']);
});

it('makes one file when a second reader asks while the first is making it', function (): void {
    $media = copiesBare($this->author);
    $engine = countingEngine();
    Queue::fake();
    config(['media.copy_lock_wait' => 0]);

    $held = Cache::lock("media-copy:{$media->id}:1:w640", 30);
    expect($held->get())->toBeTrue();

    // Nobody waits for the maker: the reader is told to come back, and one make is queued.
    $this->get(copyAddress($media, 'w640'))->assertStatus(503)->assertHeader('Cache-Control', 'no-store, private');
    Queue::assertPushed(GenerateMediaVariants::class, 1);
    Queue::assertPushed(GenerateMediaVariants::class, fn (GenerateMediaVariants $job): bool => $job->keys === ['w640'] && $job->fileVersion === 1);
    expect($engine->copies)->toBe(0);

    // Asking again while it waits queues nothing more.
    $this->get(copyAddress($media, 'w640'))->assertStatus(503);
    Queue::assertPushed(GenerateMediaVariants::class, 1);

    $held->release();
    $this->get(copyAddress($media, 'w640'))->assertOk();
    $this->get(copyAddress($media, 'w640'))->assertOk();

    expect($engine->copies)->toBe(1);
});

it('answers a copy too big to make while the reader waits by queuing it, and redirects to the widest copy that exists', function (): void {
    $media = copiesBare($this->author);
    config(['media.copy_budget_megapixels' => 0.5]);
    Queue::fake();

    // No copy exists: a short wait, and the make is queued.
    $this->get(copyAddress($media, 'w640'))->assertStatus(503);
    Queue::assertPushed(GenerateMediaVariants::class, fn (GenerateMediaVariants $job): bool => $job->keys === ['w640']);

    // With a width on disk, the reader is sent to it, and nothing is cached.
    config(['media.copy_budget_megapixels' => 24]);
    $this->get(copyAddress($media, 'w320'))->assertOk();
    config(['media.copy_budget_megapixels' => 0.5]);

    $this->get(copyAddress($media, 'w1280'))
        ->assertRedirect(Storage::disk('media')->url(StorageKeys::variant($media->id, 1, $media->name, 'w320')))
        ->assertHeader('Cache-Control', 'no-store, private');
    Storage::disk('media')->assertMissing(StorageKeys::variant($media->id, 1, $media->name, 'w1280'));
});

it('answers 404 for an unknown item, an old version, an unknown size or a format that is not one', function (string $case): void {
    $media = copiesBare($this->author);
    Queue::fake();

    $path = match ($case) {
        'unknown item' => '/storage/media/01ARZ3NDEKTSV4RRFFQ69G5FAV/v1/'.$media->name.'-w640.webp',
        'old version' => '/storage/media/'.$media->id.'/v2/'.$media->name.'-w640.webp',
        'unknown size' => copyAddress($media, 'w700'),
        'wider than the original' => copyAddress($media, 'w2560'),
        'unknown format' => copyAddress($media, 'w640', 'gif'),
        'the original\'s own name' => '/storage/media/'.$media->id.'/v1/'.$media->name.'.jpg',
        'another name' => '/storage/media/'.$media->id.'/v1/other-w640.webp',
    };

    $this->get($path)->assertNotFound();
    expect(Storage::disk('media')->allFiles())->toBe([])
        ->and($media->refresh()->variants)->toBe([]);
    Queue::assertNothingPushed();
})->with(['unknown item', 'old version', 'unknown size', 'wider than the original', 'unknown format', 'the original\'s own name', 'another name']);

it('answers 404 for an original that cannot be decoded, and records the failure once', function (): void {
    $media = copiesBare($this->author);
    Storage::disk('media-originals')->put($media->original_path, 'not an image at all');
    $engine = countingEngine();

    $this->get(copyAddress($media, 'w640'))->assertNotFound();

    expect($media->refresh()->processing)->toBe('failed')
        ->and($media->processing_error)->not->toBeNull();

    // Nothing reads it again until someone retries.
    $this->get(copyAddress($media, 'w640'))->assertNotFound();
    $this->get(copyAddress($media, 'thumb'))->assertNotFound();
    expect($engine->copies)->toBe(1);
});

it('does not make a copy for an item in the trash', function (): void {
    $media = copiesBare($this->author);
    DB::table('media')->where('id', $media->id)->update(['deleted_at' => now()]);

    $this->get(copyAddress($media, 'w640'))->assertNotFound();

    Storage::disk('media')->assertMissing(StorageKeys::variant($media->id, 1, $media->name, 'w640'));
});

it('names and makes copies in the format the site chooses', function (): void {
    $media = copiesBare($this->author);

    cmSettings(['copy_format' => 'original'], 'media');

    $path = copyAddress($media, 'w640', 'jpg');
    expect(MediaCopies::forModel($media)['w640']['path'])->toEndWith('-w640.jpg')
        ->and(MediaCopyFormat::extensionFor('png'))->toBe('png')
        ->and(MediaCopyFormat::extensionFor('gif'))->toBe('webp');

    $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    Storage::disk('media')->assertExists(StorageKeys::variant($media->id, 1, $media->name, 'w640', 'jpg'));

    // Icons stay PNG whatever the format.
    expect(MediaVariants::extensionOf('icon-32', 'jpg'))->toBe('png');
});

it('keeps a copy made in an older format at its own address when the format changes', function (): void {
    $media = copiesBare($this->author);
    $this->get(copyAddress($media, 'w640'))->assertOk();

    cmSettings(['copy_format' => 'original'], 'media');

    $copies = MediaCopies::forModel($media->refresh());
    expect($copies['w640']['path'])->toEndWith('-w640.webp')
        ->and($copies['w320']['path'])->toEndWith('-w320.jpg');
});

it('keeps making copies on the queue where the files are served from another address', function (): void {
    config(['filesystems.disks.media.url' => 'https://cdn.example.test/media']);
    Queue::fake();

    $media = mediaUpload($this->author, mediaJpeg(1600, 900))->refresh();

    expect(MediaCopies::onDemand())->toBeFalse()
        ->and($media->processing)->toBe('pending')
        ->and($media->variant_set)->toBe(0)
        // Nothing is named that the queue has not recorded.
        ->and(MediaCopies::forModel($media))->toBe([]);
    Queue::assertPushed(GenerateMediaVariants::class, fn (GenerateMediaVariants $job): bool => $job->keys === null);
});

it('records a copy made on request only for the operator, and refuses anyone else, writing nothing', function (): void {
    $media = copiesBare($this->author);
    $other = User::factory()->create()->assignRole('author');
    $entry = ['w640' => ['path' => StorageKeys::variant($media->id, 1, $media->name, 'w640'), 'width' => 640, 'height' => 360, 'bytes' => 1]];

    expect(fn () => app(RecordMediaVariants::class)->execute(new RecordMediaVariantsInput($media->id, 1, MediaVariants::SET, $entry, null, null, null, true)))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(RecordMediaVariants::class)->execute(new RecordMediaVariantsInput($media->id, 1, MediaVariants::SET, $entry, null, (string) $other->id, null, true)))
        ->toThrow(AuthorizationException::class)
        ->and($media->refresh()->variants)->toBe([]);

    app(RecordMediaVariants::class)->execute(new RecordMediaVariantsInput($media->id, 1, MediaVariants::SET, $entry, null, (string) $this->author->id, null, true));

    expect(array_keys($media->refresh()->variants))->toBe(['w640']);
});

it('adds a copy to the ones recorded instead of replacing them, and obsoletes nothing', function (): void {
    $media = mediaUpload($this->author, mediaJpeg(1600, 900))->refresh();
    $before = array_keys($media->variants);
    $entry = ['w640' => ['path' => StorageKeys::variant($media->id, 1, $media->name, 'w640'), 'width' => 640, 'height' => 360, 'bytes' => 1]];

    $result = app(RecordMediaVariants::class)->execute(new RecordMediaVariantsInput($media->id, 1, MediaVariants::SET, $entry, null, (string) $this->author->id, null, true));

    expect($result->obsoletePaths)->toBe([])
        ->and(array_keys($media->refresh()->variants))->toEqualCanonicalizing([...$before, 'w640']);
});

it('answers 503 and leaves the picture alone when the disk fails, and makes the copy once it works again (issue 1503)', function (): void {
    $media = copiesBare($this->author);
    $public = Storage::disk('media');
    $broken = Mockery::mock($public)->makePartial();
    $broken->shouldReceive('put')->andThrow(new RuntimeException('No space left on device.'));
    Storage::set('media', $broken);
    Exceptions::fake();

    $this->get(copyAddress($media, 'w640'))->assertStatus(503);
    $this->get(copyAddress($media, 'thumb'))->assertStatus(503);

    expect($media->refresh()->processing)->not->toBe('failed');
    Exceptions::assertReportedCount(1);

    Storage::set('media', $public);
    $this->get(copyAddress($media, 'w640'))->assertOk();
});
