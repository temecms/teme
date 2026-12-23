<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\Import\AcceptanceSite;
use Tests\Fixtures\Import\FileImports;

uses(RefreshDatabase::class);

it('opens the plan of a site connected live after its file was imported (issue 1351)', function (string $query): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    Storage::fake('local');
    Sleep::fake();
    $admin = User::factory()->create()->assignRole('administrator');
    AcceptanceSite::serve();
    $file = FileImports::ready('companion-site.xml', $admin);
    FileImports::run($file, ['owner' => (string) $admin->id, 'left' => ['posts', 'pages', 'comments', 'media'], 'media' => 'links', 'authors' => array_fill_keys(['ada', 'grace', 'harbour', 'seo', 'reader'], 'to:'.$admin->id)]);
    $this->travel(1)->hours();
    $source = importSource();

    $this->actingAs($admin)->withSession(scConfirmed())->get("/admin/tools/import/{$source->id}{$query}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('site.file', null)
        ->where('step', 'plan')
        ->loadDeferredProps(fn (AssertableInertia $plan) => $plan->where('plan.problem', null)->has('plan.form')->has('plan.categoryList', 3)->etc()));
})->with(['as it opens' => '', 'with ?plan=1' => '?plan=1']);

it('keeps a site at its report when it is connected again after a live import', function (): void {
    $this->seed(RoleSeeder::class);
    Storage::fake('media');
    Storage::fake('media-originals');
    Sleep::fake();
    $admin = User::factory()->create()->assignRole('administrator');
    $site = AcceptanceSite::serve();
    $source = importSource();
    $site->import($source, choices: ['owner' => (string) $admin->id]);
    $this->travel(1)->hours();
    importSource();

    $this->actingAs($admin)->get("/admin/tools/import/{$source->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('step', 'report'));
});
