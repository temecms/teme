<?php

/**
 * Pins that hooks and live reads carry a live item's published title, never a
 * saved, unpublished draft's (issue 847), while the working-revision hooks keep
 * the draft's own title.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\TrashContent;
use App\Domain\Contents\Operations\UnpublishContent;
use App\Domain\Fediverse\Sockets\ObjectTransforms;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Hooks\Payloads;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Comments\CommentStatusChanged;
use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Content\ContentSaved;
use Teme\Contracts\Content\ContentTrashed;
use Teme\Contracts\Content\ContentUnpublished;
use Teme\Contracts\Content\ContentVisibilityChanged;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Fediverse\CollectObjectBuilders;
use Teme\Contracts\Fediverse\ObjectBuilder;
use Teme\Contracts\Taxonomy\TermAssigned;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->news = taxonomyTerm('category', 'News');
    $this->act = fn (string $operation, string $id): mixed => app($operation)->execute(new ContentActionInput($id, (string) $this->editor->id));
});

/**
 * A live post titled "Harbour news", with a saved draft over it titled
 * "Harbour draft" that is not published.
 */
function liveWithDraftTitle(User $author): Content
{
    $item = addrPublished($author, 'Harbour news');
    docSave($item, $author, docWith(docText('Draft body.')), null, null, 'Harbour draft');

    return $item->refresh();
}

it('gives every hook and live read the published title while a draft is unpublished', function (string $hook, Closure $act): void {
    $item = liveWithDraftTitle(test()->editor);
    $heard = hkHear($hook);

    $act($item);

    expect($heard->count())->toBeGreaterThan(0)
        ->and(array_map(fn (object $payload): string => $payload->item->title, $heard->getArrayCopy()))
        ->each->toBe('Harbour news');
})->with([
    'CommentStatusChanged' => [CommentStatusChanged::class, fn (Content $item) => cmModerate(cmComment($item, 'pending'), 'approved', test()->editor)],
    'TermAssigned' => [TermAssigned::class, fn (Content $item) => docSave($item, test()->editor, docWith(docText('Draft body.')), null, [(string) test()->news->id], 'Harbour draft')],
    'ContentVisibilityChanged' => [ContentVisibilityChanged::class, fn (Content $item) => app(ChangeVisibility::class)->execute(new ChangeVisibilityInput($item->id, 'private', null, (string) test()->editor->id))],
    'ContentTrashed' => [ContentTrashed::class, fn (Content $item) => (test()->act)(TrashContent::class, $item->id)],
    'ContentUnpublished' => [ContentUnpublished::class, fn (Content $item) => (test()->act)(UnpublishContent::class, $item->id)],
]);

it('gives the fediverse object’s builders the published title while a draft is unpublished', function (): void {
    $item = liveWithDraftTitle(test()->editor);
    $titles = new ArrayObject;
    $builder = new class($titles) implements ObjectBuilder
    {
        public function __construct(private ArrayObject $titles) {}

        public function contentTypes(): array
        {
            return ['post'];
        }

        public function build(ItemRef $item, array $object): array
        {
            $this->titles[] = $item->title;

            return $object;
        }
    };
    app(HookDispatcher::class)->subscriber('core')->on(CollectObjectBuilders::class, fn (): array => [$builder]);

    app(ObjectTransforms::class)->object($item, []);

    expect($titles->getArrayCopy())->toBe(['Harbour news']);
});

it('keeps the working revision’s title on ContentSaved, and gives the new title once published', function (): void {
    $item = addrPublished(test()->editor, 'Harbour news');
    $saved = hkHear(ContentSaved::class);
    $published = hkHear(ContentPublished::class);

    docSave($item, test()->editor, docWith(docText('Draft body.')), null, null, 'Harbour draft');
    expect($saved[count($saved) - 1]->item->title)->toBe('Harbour draft');

    listsPublish($item->refresh(), test()->editor);
    expect($published[count($published) - 1]->item->title)->toBe('Harbour draft');
});

it('makes no more queries for a live reference than the working one', function (): void {
    $item = liveWithDraftTitle(test()->editor);

    DB::enableQueryLog();
    Payloads::item($item);
    $working = count(DB::getQueryLog());

    DB::flushQueryLog();
    Payloads::liveItem($item);
    $live = count(DB::getQueryLog());

    DB::disableQueryLog();

    expect($live)->toBeLessThanOrEqual($working);
});
