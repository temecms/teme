<?php

declare(strict_types=1);

use App\Domain\Addresses\Queries\AddressScreen;
use App\Domain\Taxonomy\Operations\Input\SaveTermInput;
use App\Domain\Taxonomy\Operations\UpdateTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the newest post’s category with its parents before it, as the address it gets has (issue 1555)', function (): void {
    $admin = ctAdmin();
    $news = typesTerm($admin, 'category', 'News');
    $local = typesTerm($admin, 'category', 'Local');
    app(UpdateTerm::class)->execute(new SaveTermInput('category', 'Local', null, (string) $news->id, null, (string) $admin->id, termId: (string) $local->id));
    ltItem($admin, 'post', 'Harbour', [$local]);

    expect(AddressScreen::data()['example']['category'])->toBe('news/local');
});

it('says uncategorized for a post in no category', function (): void {
    ltItem(ctAdmin(), 'post', 'Harbour', []);

    expect(AddressScreen::data()['example']['category'])->toBe('uncategorized');
});
