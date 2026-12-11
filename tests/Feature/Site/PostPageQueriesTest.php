<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    config(['teme.theme_paths' => []]);
    themeActivate('default');
    $this->author = User::factory()->create(['name' => 'Jane Doe'])->assignRole('editor');
    $this->site = dtSite($this->author);
});

/**
 * The SQL of every query one request runs, with its bindings.
 *
 * @return list<string>
 */
function postPageQueries(string $url): array
{
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql.' | '.json_encode($query->bindings);
    });

    addrGet($url)->assertOk();

    return $queries;
}

it('draws an uncached post page in a bounded number of queries, and none read twice', function (): void {
    $queries = postPageQueries('/'.$this->site['longRead']->slug.'/');

    // The page has a lead image, tags, an author box, related posts, comments and two menus (issue 1072).
    // The one repeat left: the author's picture, read for the byline and again for the related posts' bylines.
    $repeated = array_keys(array_filter(array_count_values($queries), fn (int $times, string $sql): bool => $times > 1 && ! str_starts_with($sql, 'select "users"."id", "media"."id" as "media_id"'), ARRAY_FILTER_USE_BOTH));

    expect($repeated)->toBe([])
        ->and(count($queries))->toBeLessThanOrEqual(40);
});

it('draws the same page again, with warm caches, in fewer queries', function (): void {
    $url = '/'.$this->site['longRead']->slug.'/';
    addrGet($url)->assertOk();

    expect(count(postPageQueries($url)))->toBeLessThanOrEqual(34);
});
