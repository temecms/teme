<?php

/**
 * What plugins hear of an item's review (issue 1220).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\ContentReviewChanged;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->author = User::factory()->create()->assignRole('contributor');
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->heard = hkHear(ContentReviewChanged::class);
    $this->told = fn (): array => collect($this->heard)->map(fn (ContentReviewChanged $each): array => [$each->change, $each->item->status, $each->actorId])->all();
});

it('tells of an item sent for review, returned, sent again and approved', function (): void {
    $draft = lifecycleDraft($this->author, 'A story');

    schedReturn(schedSubmit($draft, $this->author), $this->editor);
    schedApprove(schedSubmit($draft, $this->author), $this->editor);

    expect(($this->told)())->toBe([
        ['submitted', 'review', (string) $this->author->id],
        ['returned', 'draft', (string) $this->editor->id],
        ['submitted', 'review', (string) $this->author->id],
        ['approved', 'published', (string) $this->editor->id],
    ])->and($this->heard[0]->item->id)->toBe($draft->id);
});

it('tells of a live item whose update waits, which stays published', function (): void {
    $live = pageArticle($this->editor, 'Live');

    schedSubmit($live, $this->editor);

    expect(($this->told)())->toBe([['submitted', 'published', (string) $this->editor->id]]);
});

it('tells of a review that ended without a decision, and nothing when none was waiting', function (): void {
    $published = lifecycleDraft($this->author, 'Published anyway');
    $trashed = lifecycleDraft($this->author, 'Thrown away');
    $plain = lifecycleDraft($this->author, 'Never sent');
    schedSubmit($published, $this->author);
    schedSubmit($trashed, $this->author);

    listsPublish($published, $this->editor);
    pageTrash($trashed, $this->editor);
    listsPublish($plain, $this->editor);

    expect(array_slice(array_column(($this->told)(), 0), 2))->toBe(['closed', 'closed']);
});

it('says nothing when the change is refused', function (): void {
    $draft = lifecycleDraft($this->author, 'A story');
    schedSubmit($draft, $this->author);

    expect(fn () => schedSubmit($draft, $this->author))->toThrow(ValidationException::class)
        ->and($this->heard)->toHaveCount(1);
});
