<?php

declare(strict_types=1);

use App\Domain\Cards\CardMedia;
use App\Domain\Media\Images\ImageEngine;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\RecordMediaVariantsInput;
use App\Domain\Media\Operations\RecordMediaVariants;
use App\Domain\Media\StorageKeys;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/** The bytes of a PNG in one colour; an alpha of 127 is all transparent. */
function colourPng(int $red, int $green, int $blue, int $alpha = 0): string
{
    $image = imagecreatetruecolor(400, 300);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, $red, $green, $blue, $alpha));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('author');
    $this->media = mediaUpload($this->author, mediaJpeg(1600, 900))->refresh();
});

it('reads a picture\'s colour from its bytes', function (): void {
    $engine = app(ImageEngine::class);

    expect($engine->colour(colourPng(200, 40, 20)))->toBe('#c82814')
        ->and($engine->colour(colourPng(200, 40, 20, 127)))->toBeNull()
        ->and($engine->colour('not a picture'))->toBeNull();
});

it('records the colour with an upload\'s copies, and gives it to a page', function (): void {
    expect($this->media->colour)->toMatch('/^#[0-9a-f]{6}$/')
        ->and(app(CardMedia::class)->colourOf($this->media->id))->toBe($this->media->colour);
});

it('records it the first time a copy is made for a reader', function (): void {
    foreach ($this->media->variants as $variant) {
        Storage::disk('media')->delete($variant['path']);
    }

    DB::table('media')->where('id', $this->media->id)->update(['variants' => '{}', 'colour' => null]);

    $this->get('/storage/media/'.StorageKeys::variant($this->media->id, 1, $this->media->name, 'w640', 'webp'))->assertOk();

    expect($this->media->refresh()->colour)->toMatch('/^#[0-9a-f]{6}$/');
});

it('reads the colour of older pictures from the copies they have, once', function (): void {
    $colour = $this->media->colour;
    $gone = mediaUpload($this->author, mediaJpeg(800, 600))->refresh();

    foreach ($gone->variants as $variant) {
        Storage::disk('media')->delete($variant['path']);
    }

    DB::table('media')->update(['colour' => null]);

    $this->artisan('teme:media:colours')->expectsOutputToContain('Read the colour of 2 pictures.')->assertSuccessful();

    expect($this->media->refresh()->colour)->toBe($colour)
        ->and($this->media->variants)->not->toBe([])
        // Its copies are missing from the disk, so it has none to give, and it isn't tried again and again.
        ->and($gone->refresh()->colour)->toBe('')
        ->and(app(CardMedia::class)->colourOf($gone->id))->toBeNull();

    $this->artisan('teme:media:colours')->expectsOutputToContain('Read the colour of 0 pictures.')->assertSuccessful();
});

it('runs that by itself', function (): void {
    expect(collect(Schedule::events())->contains(fn ($event): bool => str_contains((string) $event->command, 'teme:media:colours')))->toBeTrue();
});

it('leaves a known colour alone when more copies are recorded', function (): void {
    DB::table('media')->where('id', $this->media->id)->update(['colour' => '#123456']);

    app(RecordMediaVariants::class)->execute(new RecordMediaVariantsInput($this->media->id, 1, 1, [], null, (string) $this->author->id, null, true));

    expect(Media::find($this->media->id)->colour)->toBe('#123456');
});
