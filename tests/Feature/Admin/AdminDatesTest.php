<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('writes a day and a moment on the site\'s clock in the admin\'s language, whatever the browser\'s (#530)', function (): void {
    $dates = guardNode('dates.mjs', ['zone' => 'Africa/Lagos', 'locale' => 'en', 'at' => '2026-11-13T10:20:00Z']);

    expect($dates['before'])->toBe(['date' => '13 Nov 2026', 'dateTime' => '13 Nov 2026, 10:20'])
        ->and($dates['date'])->toBe('13 Nov 2026')
        ->and($dates['dateTime'])->toBe('13 Nov 2026, 11:20')
        ->and($dates['elsewhere'])->toBe('13 Nov 2026, 05:20');
});

it('moves the day with the site\'s zone, not the moment\'s (#530)', function (): void {
    $dates = guardNode('dates.mjs', ['zone' => 'Pacific/Auckland', 'locale' => 'en', 'at' => '2026-11-13T20:00:00Z']);

    expect($dates['date'])->toBe('14 Nov 2026')
        ->and($dates['dateTime'])->toBe('14 Nov 2026, 09:00');
});

it('calls the calendar\'s day before yesterday, though a clock change made it 23 or 25 hours long (issue 1741)', function (string $at, string $now, string $said): void {
    expect(guardNode('dates.mjs', ['zone' => 'Europe/London', 'locale' => 'en', 'at' => $at, 'now' => $now])['recent'])->toBe($said);
})->with([
    // The clocks went forward on Sunday 29 March 2026, and back on Sunday 25 October.
    'two days ago, after a short day' => ['2026-03-28T12:00:00Z', '2026-03-29T23:30:00Z', '28 Mar 2026'],
    'yesterday, after a short day' => ['2026-03-29T12:00:00Z', '2026-03-29T23:30:00Z', 'Yesterday, 13:00'],
    'yesterday, at the end of a long day' => ['2026-10-24T12:00:00Z', '2026-10-25T23:30:00Z', 'Yesterday, 13:00'],
    'yesterday, across a year' => ['2026-12-31T12:00:00Z', '2027-01-01T09:00:00Z', 'Yesterday, 12:00'],
]);

it('gives every admin page the site\'s zone, for the dates it writes (#530)', function (): void {
    $this->seed(RoleSeeder::class);
    cmSettings(['timezone' => 'Africa/Lagos'], 'general');

    $this->actingAs(User::factory()->create()->assignRole('administrator'))
        ->get('/admin/users')
        ->assertInertia(fn (Assert $page) => $page->where('siteTimezone', 'Africa/Lagos'));
});

it('leaves no date in the admin to the browser\'s locale (#530)', function (): void {
    $offenders = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('js'), FilesystemIterator::SKIP_DOTS)) as $file) {
        $source = (string) file_get_contents($file->getPathname());

        if (preg_match('/toLocaleDateString\(|toLocaleTimeString\(|\bDate\([^;]*\)\.toLocaleString\(|dateStyle:/', $source) === 1) {
            $offenders[] = str_replace(resource_path('js').DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    expect($offenders)->toBe([]);
});
