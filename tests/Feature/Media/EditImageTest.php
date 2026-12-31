<?php

/**
 * Tests turning, flipping and cropping an image from its original (issue 79): what each copy
 * then shows, its new size and addresses everywhere it is used, the original kept and
 * brought back, who may, and what is refused.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Media\ImageMarkup;
use App\Domain\Media\MediaCopies;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\EditImage;
use App\Domain\Media\Operations\Input\EditImageInput;
use App\Domain\Media\Operations\Input\MediaActionInput;
use App\Domain\Media\Operations\Input\ReplaceMediaFileInput;
use App\Domain\Media\Operations\ReplaceMediaFile;
use App\Domain\Media\Operations\TrashMedia;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('author');

    // 800 by 400 in four quarters: red and green over blue and white.
    $image = imagecreatetruecolor(800, 400);

    foreach ([[0, 0, 220, 30, 30], [400, 0, 30, 180, 30], [0, 200, 30, 30, 220], [400, 200, 250, 250, 250]] as [$x, $y, $red, $green, $blue]) {
        imagefilledrectangle($image, $x, $y, $x + 399, $y + 199, (int) imagecolorallocate($image, $red, $green, $blue));
    }

    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teme-'.Str::random(12).'.jpg';
    imagejpeg($image, $path, 95);
    $this->media = mediaUpload($this->author, $path)->refresh();

    $this->edit = fn (int $turn = 0, bool $flip = false, ?array $crop = null, array $focal = [50, 50], ?User $as = null): Media => app(EditImage::class)->execute(new EditImageInput($this->media->id, (string) ($as ?? $this->author)->id, $turn, $flip, $crop, ...$focal));

    // The colour in the middle of each quarter of a copy: its top, then its foot.
    $this->quarters = function (string $bytes): string {
        $copy = imagecreatefromstring($bytes);
        $names = [];

        foreach ([[0.25, 0.25], [0.75, 0.25], [0.25, 0.75], [0.75, 0.75]] as [$x, $y]) {
            $colour = imagecolorsforindex($copy, (int) imagecolorat($copy, (int) (imagesx($copy) * $x), (int) (imagesy($copy) * $y)));
            $names[] = match (true) {
                min($colour['red'], $colour['green'], $colour['blue']) > 200 => 'white',
                $colour['red'] > 150 => 'red',
                $colour['green'] > 120 => 'green',
                default => 'blue',
            };
        }

        return implode(' ', $names);
    };
    $this->shown = function (string $key = 'w320'): string {
        $path = MediaCopies::forModel($this->media->refresh())[$key]['path'];
        $this->get('/storage/media/'.$path)->assertOk();

        return ($this->quarters)((string) Storage::disk('media')->get($path));
    };
});

it('makes every copy turned, then flipped, then cropped', function (int $turn, bool $flip, ?array $crop, array $size, string $quarters): void {
    ($this->edit)($turn, $flip, $crop);
    $media = $this->media->refresh();

    expect([$media->width, $media->height])->toBe($size)
        ->and(($this->shown)())->toBe($quarters)
        ->and(MediaCopies::forModel($media)['w320'])->toMatchArray(['width' => min(320, $size[0])]);
})->with([
    'a quarter turn to the right' => [1, false, null, [400, 800], 'blue red white green'],
    'half a turn' => [2, false, null, [800, 400], 'white blue green red'],
    'a quarter turn to the left' => [3, false, null, [400, 800], 'green white red blue'],
    'flipped' => [0, true, null, [800, 400], 'green red white blue'],
    'turned and flipped' => [1, true, null, [400, 800], 'red blue green white'],
    'cropped to its right half' => [0, false, ['x' => 0.5, 'y' => 0, 'w' => 0.5, 'h' => 1], [400, 400], 'green green white white'],
    'turned, flipped, then cropped to its foot' => [1, true, ['x' => 0, 'y' => 0.5, 'w' => 1, 'h' => 0.5], [400, 400], 'green white green white'],
]);

it('gives the picture new addresses wherever it is used, deletes the old copies, and keeps the original', function (): void {
    ($this->shown)();
    $before = MediaCopies::forModel($this->media)['w320']['path'];
    $original = $this->media->original_path;
    ($this->edit)(1, focal: [20, 80]);
    $media = $this->media->refresh();
    $html = app(ImageMarkup::class)->render($media->id, 'content');

    expect($media->file_version)->toBe(2)->and([$media->focal_x, $media->focal_y])->toBe([20, 80])
        ->and($html)->toContain('width="400"')->toContain('height="800"')->toContain('/v2/')->not->toContain('/v1/')
        ->and($media->original_path)->toBe($original);
    Storage::disk('media')->assertMissing($before);
    Storage::disk('media-originals')->assertExists($original);
    $this->get('/storage/media/'.$before)->assertNotFound();

    // Brought back whole; saved as it is, nothing is made again.
    ($this->edit)();
    $media->refresh();
    expect($media->edits)->toBeNull()->and([$media->width, $media->height, $media->file_version])->toBe([800, 400, 3])
        ->and(($this->shown)())->toBe('red green blue white')
        ->and(($this->edit)()->file_version)->toBe(3);
});

it('knows the same crop when it is asked for again, and takes nearly the whole for the whole', function (): void {
    $crop = ['x' => 0.1, 'y' => 0, 'w' => 0.333333, 'h' => 1];
    expect(($this->edit)(0, false, $crop)->file_version)->toBe(2)->and(($this->edit)(0, false, $crop)->file_version)->toBe(2)
        ->and($this->media->refresh()->width)->toBe(267)
        ->and(($this->edit)(0, false, ['x' => 0, 'y' => 0, 'w' => 0.9995, 'h' => 1])->edits)->toBeNull();
});

it('forgets the crop when the file is replaced', function (): void {
    ($this->edit)(1);
    app(ReplaceMediaFile::class)->execute(new ReplaceMediaFileInput($this->media->id, mediaJpeg(640, 480), 'new.jpg', (string) $this->author->id));

    expect($this->media->refresh()->edits)->toBeNull()->and([$this->media->width, $this->media->height])->toBe([640, 480]);
});

it('refuses what a crop can’t be, a file that is not a picture, one in the trash, and someone else’s', function (): void {
    foreach ([[4, null], [-1, null], [0, ['x' => 0]], [0, ['x' => 0, 'y' => 0, 'w' => 0, 'h' => 1]], [0, ['x' => 1.2, 'y' => 0, 'w' => 0.5, 'h' => 1]], [0, 'all of it' => ['x' => 'a', 'y' => 0, 'w' => 1, 'h' => 1]]] as $asked) {
        [$turn, $crop] = array_values($asked);
        expect(fn () => ($this->edit)($turn, false, $crop))->toThrow(ValidationException::class);
    }

    expect(fn () => ($this->edit)(1, as: User::factory()->create()->assignRole('author')))->toThrow(AuthorizationException::class);
    app(TrashMedia::class)->execute(new MediaActionInput($this->media->id, (string) $this->author->id));
    expect(fn () => ($this->edit)(1))->toThrow(ValidationException::class)->and($this->media->refresh()->file_version)->toBe(1);

    $this->media = mediaUpload($this->author, mediaPdf(), 'fares.pdf');
    expect(fn () => ($this->edit)(1))->toThrow(ValidationException::class);
});

it('is saved from Edit image, which is given the picture as it was uploaded', function (): void {
    $this->actingAs($this->author)->getJson(route('media.show', $this->media->id))->assertJsonPath('edits', null);

    $answer = $this->putJson(route('media.edits', $this->media->id), ['turn' => 1, 'flip' => true, 'crop' => ['x' => 0, 'y' => 0, 'w' => 1, 'h' => 0.5], 'focal_x' => 30, 'focal_y' => 70])->assertOk()
        ->assertJsonPath('width', 400)->assertJsonPath('height', 400)->assertJsonPath('focalX', 30)
        ->assertJsonPath('edits.turn', 1)->assertJsonPath('edits.flip', true)->assertJsonPath('edits.crop.h', 0.5)->assertJsonPath('edits.of', [800, 400]);

    $whole = $this->get((string) $answer->json('edits.wholeUrl'))->assertOk()->assertHeader('Content-Type', 'image/webp');
    expect(($this->quarters)((string) $whole->getContent()))->toBe('red green blue white')
        ->and((string) $whole->headers->get('Cache-Control'))->toContain('private');

    $this->putJson(route('media.edits', $this->media->id), ['turn' => 9])->assertUnprocessable()->assertJsonValidationErrors('turn');
    $this->actingAs(User::factory()->create()->assignRole('contributor'))->get(route('media.whole', $this->media->id))->assertForbidden();
});
