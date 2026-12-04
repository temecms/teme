<?php

declare(strict_types=1);

use App\Domain\Media\Jobs\DeleteMediaFiles;
use App\Domain\Media\Jobs\GenerateMediaVariants;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\DeleteMediaPermanently;
use App\Domain\Media\Operations\Input\MediaActionInput;
use App\Domain\Media\Operations\TrashMedia;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Updates\UpdateDrill;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('author');
});

it('makes every image’s sizes when the update meets the work part way, each file once', function (string $way): void {
    $drill = UpdateDrill::onTheQueue();
    $images = [
        mediaUpload($this->author, mediaJpeg(1000, 500), 'One.jpg'),
        mediaUpload($this->author, mediaJpeg(800, 800), 'Two.jpg'),
        mediaUpload($this->author, mediaJpeg(1200, 600), 'Three.jpg'),
    ];

    expect($drill->run($way, 1))->toBeTrue()
        ->and(array_diff($drill->met, [GenerateMediaVariants::class]))->toBe([]);

    $variants = [];

    foreach ($images as $image) {
        $image = Media::query()->findOrFail($image->id);

        expect($image->processing)->toBe('ready');

        foreach ($image->variants as $variant) {
            $variants[] = $variant['path'];
        }
    }

    expect(Storage::disk('media')->allFiles())->toEqualCanonicalizing($variants)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());

it('deletes an image’s files when the update meets the deletion', function (string $way): void {
    $image = mediaUpload($this->author, mediaJpeg(1000, 500), 'Gone.jpg');
    $drill = UpdateDrill::onTheQueue();
    app(TrashMedia::class)->execute(new MediaActionInput($image->id, (string) $this->author->id));
    app(DeleteMediaPermanently::class)->execute(new MediaActionInput($image->id, (string) $this->author->id));

    expect($drill->run($way))->toBeTrue()
        ->and(array_diff($drill->met, [DeleteMediaFiles::class]))->toBe([]);

    expect(Storage::disk('media')->allFiles())->toBe([])
        ->and(Storage::disk('media-originals')->allFiles())->toBe([])
        ->and(DB::table('media')->where('id', $image->id)->exists())->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
})->with(UpdateDrill::ways());
