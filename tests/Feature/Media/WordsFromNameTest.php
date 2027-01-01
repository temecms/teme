<?php

declare(strict_types=1);

use App\Domain\Import\ImportMode;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\ImportRunState;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Models\ImportSource;
use App\Domain\Media\WordsFromName;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// A new picture's title and alt text started from its file name, where the site asks for it (issue 590).

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('author');
    $this->upload = fn (string $name): array => mediaUpload($this->author, mediaJpeg(80, 60), $name, allowDuplicate: true)->only(['title', 'alt']);
});

it('reads the words a file name holds', function (string $name, ?string $words): void {
    expect(WordsFromName::of($name))->toBe($words);
})->with([
    'hyphens' => ['harbour-at-dawn.jpg', 'Harbour at dawn'],
    'underscores and capitals kept' => ['Lagos_Island_ferry.JPG', 'Lagos Island ferry'],
    'a size' => ['harbour-at-dawn-1024x768.jpg', 'Harbour at dawn'],
    'WordPress’s scaled and edited marks' => ['harbour-at-dawn-e1612345678901-scaled.jpg', 'Harbour at dawn'],
    'a copy’s number' => ['harbour at dawn (2).jpg', 'Harbour at dawn'],
    'a count at the end' => ['market-day-03.png', 'Market day'],
    'a year inside' => ['expo-2027-opening.jpg', 'Expo 2027 opening'],
    'a year at the end' => ['expo-2027.jpg', 'Expo 2027'],
    'accents' => ['fête-du-port.jpg', 'Fête du port'],
    'another script' => ['港の夜明け.jpg', '港の夜明け'],
    'an accented first letter' => ['école.jpg', 'École'],
    'dots' => ['harbour.at.dawn.jpg', 'Harbour at dawn'],
    'a camera’s name' => ['IMG_2041.jpg', null],
    'another camera’s name' => ['DSC-0099.jpg', null],
    'a phone’s name' => ['PXL_20271231_101500123.jpg', null],
    'a screenshot' => ['Screenshot 2027-12-31 at 10.15.00.png', null],
    'a message’s picture' => ['WhatsApp Image 2027-12-31 at 10.15.00.jpeg', null],
    'numbers alone' => ['20271231.jpg', null],
    'a random code' => ['a8f3e9c2-77b1.jpg', null],
]);

it('starts a new picture’s title and alt text from its name when the site asks for it', function (): void {
    cmSettings(['words_from_name' => true], 'media');

    expect(($this->upload)('harbour-at-dawn-1024x768.jpg'))->toBe(['title' => 'Harbour at dawn', 'alt' => 'Harbour at dawn'])
        ->and(($this->upload)('IMG_2041.jpg'))->toBe(['title' => 'IMG_2041', 'alt' => null]);
});

it('leaves them as they were unless the site asks', function (): void {
    expect(($this->upload)('harbour-at-dawn-1024x768.jpg'))->toBe(['title' => 'harbour-at-dawn-1024x768', 'alt' => null]);
});

it('leaves an import’s pictures and files that aren’t pictures alone', function (): void {
    cmSettings(['words_from_name' => true], 'media');
    $source = ImportSource::query()->create([
        'address' => 'https://old.example', 'api_root' => 'https://old.example/wp-json/', 'user_name' => 'ada',
        'credential' => 'abcd EFGH 1234 ijkl MNOP 5678', 'plugin_version' => '0.2.0', 'api_version' => 1, 'probed_at' => now(),
    ]);
    $run = ImportRun::query()->create([
        'source_id' => $source->id, 'kind' => ImportRunKind::Full, 'state' => ImportRunState::Running, 'phase' => 'media',
        'phase_token' => strtolower((string) Str::ulid()), 'high_water_at' => now(), 'started_at' => now(),
    ]);

    expect(mediaUpload($this->author, mediaPdf(), 'annual-report.pdf')->only(['title', 'alt']))->toBe(['title' => 'annual-report', 'alt' => null])
        ->and(app(ImportMode::class)->during($run->id, fn (): array => ($this->upload)('harbour-at-dawn.jpg')))->toBe(['title' => 'harbour-at-dawn', 'alt' => null]);
});
