<?php

declare(strict_types=1);

use App\Domain\Site\ListingViews;
use App\Domain\Site\OpeningWords;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/*
 * A listed item's opening words (issue 1406): apart from a written excerpt,
 * read only when asked for, and never a protected item's.
 */
it('cuts at the end of a sentence, else at a word', function (string $text, ?string $opening): void {
    expect(OpeningWords::cut($text))->toBe($opening);
})->with([
    'nothing' => ['  ', null],
    'short' => ['The ferry sails at nine.', 'The ferry sails at nine.'],
    'a sentence' => ['The ferry sails at nine every morning, whatever the weather does. '.str_repeat('More words follow here ', 20), 'The ferry sails at nine every morning, whatever the weather does.'],
    'a quote' => ['“The ferry sails at nine every morning, whatever the weather does.” '.str_repeat('More words follow here ', 20), '“The ferry sails at nine every morning, whatever the weather does.”'],
    'one long sentence' => [str_repeat('harbour ', 60), trim(str_repeat('harbour ', 25)).'…'],
]);

it('reads them once for a whole list, only when a template asks', function (): void {
    $this->seed(RoleSeeder::class);
    $editor = User::factory()->create()->assignRole('editor');
    $ids = [pageArticle($editor, 'First', words: 5)->id, pageArticle($editor, 'Second', words: 5)->id];
    DB::table('contents')->where('id', $ids[1])->update(['visibility' => 'protected', 'reader_password' => Hash::make('harbour')]);
    $asked = 0;
    DB::listen(function (QueryExecuted $query) use (&$asked): void {
        $asked += str_contains($query->sql, 'left(content_revisions.plain_text') ? 1 : 0;
    });

    [$first, $second] = app(ListingViews::class)->items($ids);
    expect($asked)->toBe(0)
        ->and($first->standfirst)->toBeNull()
        ->and($first->opening())->toBe('word word word word word')
        ->and($first->opening())->toBe('word word word word word')
        ->and($second->opening())->toBeNull()
        ->and($asked)->toBe(1);
});
