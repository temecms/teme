<?php

declare(strict_types=1);

use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\UnpublishContent;
use App\Domain\Meaning\MeaningRecipe;
use App\Domain\Meaning\Operations\Input\StoreEmbeddingsInput;
use App\Domain\Meaning\Operations\StoreEmbeddings;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Meaning\FakeEmbeddings;
use Tests\Fixtures\Meaning\MeaningFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    [$this->store, $this->texts] = MeaningFixtures::fakes();
});

it('builds the text from the published revision: title, summary, terms, then the body, never a draft’s words', function (): void {
    $item = MeaningFixtures::publish($this->admin, 'Growing tomatoes', 'Water them in the morning.');
    docSave($item, $this->admin, docWith(docText('A secret draft paragraph.')), title: 'A draft title');

    $text = app(MeaningRecipe::class)->textFor($item->refresh());

    expect($text)->toBe("Growing tomatoes\n\nWater them in the morning.")
        ->and($text)->not->toContain('secret')
        ->and(app(MeaningRecipe::class)->textFor(MeaningFixtures::draft($this->admin, 'Only a draft', 'Words')))->toBe('');
});

it('never stores a vector for a draft, and sends nothing for one', function (): void {
    MeaningFixtures::switchOn();

    MeaningFixtures::draft($this->admin, 'A draft about tomatoes', 'Words nobody may read yet.');

    expect($this->texts->sent)->toBe([])
        ->and($this->store->rows[$this->store->activeSpace()->id])->toBe([]);
});

it('stores a vector when an item is published, after commit, from its published text', function (): void {
    MeaningFixtures::switchOn();

    $item = MeaningFixtures::publish($this->admin, 'Growing tomatoes', 'Water them in the morning.');
    $space = $this->store->activeSpace();

    expect($this->store->vectorOf($space->id, $item->id))->toBe(FakeEmbeddings::vector("Growing tomatoes\n\nWater them in the morning.", 64))
        ->and($this->store->rows[$space->id][$item->id]['revision'])->toBe($item->published_revision_id)
        ->and($this->texts->sent)->toHaveCount(1);
});

it('sends nothing while it is off, or where the database has no vector extension', function (): void {
    MeaningFixtures::publish($this->admin, 'Off', 'Nothing goes.');

    $this->store->isAvailable = false;
    MeaningFixtures::publish($this->admin, 'No extension', 'Nothing goes.');

    expect($this->texts->sent)->toBe([]);
});

it('costs nothing to publish again when the text hasn’t changed', function (): void {
    MeaningFixtures::switchOn();
    $item = MeaningFixtures::publish($this->admin, 'Growing tomatoes', 'Water them in the morning.');

    listsPublish($item, $this->admin);

    expect($this->texts->sent)->toHaveCount(1);

    docSave($item, $this->admin, docWith(docText('Water them at night.')));
    listsPublish($item, $this->admin);

    expect($this->texts->sent)->toHaveCount(2)
        ->and($this->texts->sent[1]['texts'])->toBe(["Growing tomatoes\n\nWater them at night."]);
});

it('deletes the vector in the same Operation when an item is unpublished or trashed, with no call', function (): void {
    MeaningFixtures::switchOn();
    $space = $this->store->activeSpace();
    $one = MeaningFixtures::publish($this->admin, 'One', 'First.');
    $two = MeaningFixtures::publish($this->admin, 'Two', 'Second.');

    app(UnpublishContent::class)->execute(new ContentActionInput($one->id, (string) $this->admin->id));
    MeaningFixtures::trash($two, $this->admin);

    expect($this->store->rows[$space->id])->toBe([])
        ->and($this->texts->sent)->toHaveCount(2);
});

it('stores nothing for an item no longer published from the revision the vector was made from', function (): void {
    MeaningFixtures::switchOn();
    $space = $this->store->activeSpace();
    $item = MeaningFixtures::draft($this->admin, 'Not yet', 'Words.');

    MeaningFixtures::operator();
    app(StoreEmbeddings::class)->execute(new StoreEmbeddingsInput($space->id, [[
        'contentId' => $item->id, 'revisionId' => $item->working_revision_id, 'language' => 'en', 'type' => 'post',
        'hash' => str_repeat('a', 32), 'vector' => array_fill(0, 64, 1.0),
    ]], actorId: null));

    expect($this->store->rows[$space->id])->toBe([]);
});

it('writes nothing when someone who may not manage AI stores vectors', function (): void {
    MeaningFixtures::switchOn();
    $space = $this->store->activeSpace();
    $item = MeaningFixtures::publish($this->admin, 'Published', 'Words.');
    $this->store->forget($item->id);
    $editor = User::factory()->create()->assignRole('editor');

    expect(fn () => app(StoreEmbeddings::class)->execute(new StoreEmbeddingsInput($space->id, [[
        'contentId' => $item->id, 'revisionId' => $item->published_revision_id, 'language' => 'en', 'type' => 'post',
        'hash' => str_repeat('a', 32), 'vector' => array_fill(0, 64, 1.0),
    ]], actorId: (string) $editor->id)))->toThrow(AuthorizationException::class);

    expect($this->store->rows[$space->id])->toBe([]);
});
