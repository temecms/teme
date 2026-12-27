<?php

declare(strict_types=1);

use App\Domain\Site\ListingViews;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('reads a large category’s page newest first through an index, sorting none of it (issue 127)', function (): void {
    // A table of its own, undone with the test: rows that land in room left by earlier tests are out of date order, and PostgreSQL then takes another index (issue 1883).
    DB::statement('TRUNCATE contents CASCADE');
    $this->seed(RoleSeeder::class);
    planFillerPosts(User::factory()->create()->assignRole('editor'), 6000);
    $term = Term::query()->create(['taxonomy' => 'category', 'name' => 'Big', 'slug' => 'big'])->refresh();
    DB::statement("INSERT INTO content_terms (content_id, term_id, scope, position) SELECT id, ?, 'published', 0 FROM contents ORDER BY md5(id) LIMIT 2000", [$term->id]);
    DB::statement('ANALYZE content_terms');

    $plan = planOf(fn () => app(ListingViews::class)->forTerm($term, 1), 'order by "contents"."published_at" desc');

    expect($plan)->toContain('contents_published_order')
        ->and($plan)->not->toContain('Sort');
});
