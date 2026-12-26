<?php

declare(strict_types=1);

use App\Domain\Site\SearchViews;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('heads a search in the page’s language (issue 1605)', function (): void {
    $title = fn (string $query): string => app(SearchViews::class)->for($query, 1)->subject->title;

    expect($title('ferry'))->toBe('Search results for “ferry”')->and($title(''))->toBe('Search');
    app()->setLocale('fr');
    expect($title('ferry'))->toBe('Résultats de recherche pour « ferry »')->and($title(''))->toBe('Rechercher');
});
