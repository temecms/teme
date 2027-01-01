<?php

declare(strict_types=1);

use App\Domain\Media\Models\Media;
use App\Domain\Plugins\Doors\CurrentJobActor;
use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Support\Security\JobActor;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Teme\Contracts\Content\ReadRefused;
use Teme\Contracts\Media\MediaItem;
use Teme\Contracts\Media\MediaQuery;
use Teme\Contracts\Media\MediaReader;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    $this->author = User::factory()->create()->assignRole('author');
    $this->doors = fn (array $capabilities = ['media.read']): array => app(PluginDoors::class)->for('tests/librarian', 'librarian', $capabilities, []);
    $this->reader = fn (): MediaReader => ($this->doors)()[MediaReader::class];

    // Three files, a day apart, the oldest first.
    $this->files = [];

    foreach ([['Harbour.jpg', mediaJpeg(40, 30)], ['Timetable.pdf', mediaPdf()], ['Lighthouse.jpg', mediaJpeg(50, 30)]] as $day => [$name, $path]) {
        $file = mediaUpload($this->author, $path, $name);
        $when = now()->subDays(3 - $day)->toDateTimeString();
        DB::table('media')->where('id', $file->id)->update(['created_at' => $when, 'updated_at' => $when]);
        $this->files[$name] = $file->refresh();
    }

    app(CurrentJobActor::class)->set(JobActor::person($this->author->id));
    $this->names = fn (MediaQuery $query): array => array_map(fn (MediaItem $item): string => $item->file->filename, ($this->reader)()->list($query, (string) $this->author->id)->items);
});

afterEach(fn () => app(CurrentJobActor::class)->clear());

it('lists the library’s files newest first, in pages whose cursors chain to the end (issue 1411)', function (): void {
    $first = ($this->reader)()->list(new MediaQuery(limit: 2), (string) $this->author->id);
    $second = ($this->reader)()->list(new MediaQuery(after: $first->next, limit: 2), (string) $this->author->id);

    expect(array_map(fn (MediaItem $item): string => $item->file->filename, [...$first->items, ...$second->items]))->toBe(['Lighthouse.jpg', 'Timetable.pdf', 'Harbour.jpg'])
        ->and($first->next)->not->toBeNull()
        ->and($second->next)->toBeNull();
});

it('gives the words that describe a file, and no address', function (): void {
    DB::table('media')->where('id', $this->files['Harbour.jpg']->id)->update(['title' => 'The harbour', 'alt' => 'Boats at dawn', 'caption' => 'First light', 'credit' => 'A. Writer', 'licence' => 'CC BY 4.0']);

    $item = ($this->reader)()->byId([$this->files['Harbour.jpg']->id], (string) $this->author->id)[$this->files['Harbour.jpg']->id];

    expect([$item->file->title, $item->alt, $item->caption, $item->credit, $item->licence])->toBe(['The harbour', 'Boats at dawn', 'First light', 'A. Writer', 'CC BY 4.0'])
        ->and($item->file->kind)->toBe('image')
        ->and($item->addedAt->getTimezone()->getName())->toBe('UTC')
        ->and(json_encode($item))->not->toContain('http');
});

it('narrows the list by kind, by words and by when a file last changed', function (): void {
    DB::table('media')->where('id', $this->files['Timetable.pdf']->id)->update(['title' => '100% of the ferries']);
    DB::table('media')->where('id', $this->files['Harbour.jpg']->id)->update(['updated_at' => now()]);

    expect(($this->names)(new MediaQuery(kind: 'document')))->toBe(['Timetable.pdf'])
        ->and(($this->names)(new MediaQuery(search: 'HARBOUR')))->toBe(['Harbour.jpg'])
        ->and(($this->names)(new MediaQuery(search: '100%')))->toBe(['Timetable.pdf'])
        ->and(($this->names)(new MediaQuery(search: '%')))->toBe(['Timetable.pdf'])
        ->and(($this->names)(new MediaQuery(changedSince: now()->subHour()->toDateTimeImmutable())))->toBe(['Harbour.jpg']);
});

it('leaves out a file in the trash or gone', function (): void {
    Media::query()->findOrFail($this->files['Harbour.jpg']->id)->delete();

    expect(($this->names)(new MediaQuery))->toBe(['Lighthouse.jpg', 'Timetable.pdf'])
        ->and(($this->reader)()->byId([$this->files['Harbour.jpg']->id, '01jvm0000000000000000000aa'], (string) $this->author->id))->toBe([]);
});

it('refuses another person, the site’s own work, and someone who can’t open the library', function (): void {
    $other = User::factory()->create()->assignRole('editor');
    $nobody = User::factory()->create();

    expect(fn () => ($this->reader)()->list(new MediaQuery, (string) $other->id))->toThrow(ReadRefused::class, 'A plugin writes only for the person who started this work.')
        ->and(fn () => ($this->reader)()->byId([], (string) $other->id))->toThrow(ReadRefused::class);

    app(CurrentJobActor::class)->set(JobActor::person($nobody->id));
    expect(fn () => ($this->reader)()->list(new MediaQuery, (string) $nobody->id))->toThrow(ReadRefused::class, 'You can’t open the media library');
});

it('refuses a value outside its bounds', function (MediaQuery $query): void {
    expect(fn () => ($this->reader)()->list($query, (string) $this->author->id))->toThrow(InvalidArgumentException::class);
})->with([
    'no files' => [new MediaQuery(limit: 0)],
    'too many files' => [new MediaQuery(limit: 201)],
    'a kind there isn’t' => [new MediaQuery(kind: 'font')],
    'a long search' => [new MediaQuery(search: str_repeat('a', 101))],
    'a cursor it didn’t give' => [new MediaQuery(after: 'bm90LWEtY3Vyc29y')],
]);

it('reads at most 200 files by ID at once', function (): void {
    expect(fn () => ($this->reader)()->byId(array_fill(0, 201, 'x'), (string) $this->author->id))->toThrow(InvalidArgumentException::class);
});

it('is offered with media.read only', function (): void {
    expect(($this->doors)(['content.read', 'media.write']))->not->toHaveKey(MediaReader::class);
});
