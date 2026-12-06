<?php

declare(strict_types=1);

namespace Tests\Fixtures\Meaning;

use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\TrashContent;
use App\Domain\Meaning\EmbeddingStore;
use App\Domain\Meaning\EmbedsTexts;
use App\Domain\Meaning\Jobs\BuildEmbeddings;
use App\Domain\Meaning\Jobs\DropRetiredSpaces;
use App\Domain\Meaning\Operations\Input\StartMeaningInput;
use App\Domain\Meaning\Operations\StartMeaning;
use App\Domain\Support\Security\Elevation;
use App\Domain\Support\Security\OperatorElevation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

/**
 * What the tests of search by meaning share: the in-memory store and
 * embeddings call bound in place of the real ones, switching it on as the
 * operator, and publishing an item with a body.
 */
final class MeaningFixtures
{
    /** How many of the queued runs a test has already run, by queue fake. */
    private static int $ran = 0;

    /**
     * Binds a fresh fake store and embeddings call, and returns them.
     *
     * @return array{0: FakeEmbeddingStore, 1: FakeEmbeddings}
     */
    public static function fakes(): array
    {
        $store = new FakeEmbeddingStore;
        $texts = new FakeEmbeddings;
        // Bound through a closure, not as an instance: the real store is a
        // scoped binding, and forgetting scoped instances after each request
        // (as the browser tests do) would drop an instance and bring the
        // real store back.
        app()->bind(EmbeddingStore::class, fn (): FakeEmbeddingStore => $store);
        app()->bind(EmbedsTexts::class, fn (): FakeEmbeddings => $texts);

        return [$store, $texts];
    }

    /**
     * Switches it on with a model as the operator, which runs the first run
     * at once on the test's sync queue.
     */
    public static function switchOn(string $model = 'openai:text-embedding-3-small'): void
    {
        $previous = app(Elevation::class);
        app()->instance(Elevation::class, new OperatorElevation);

        try {
            app(StartMeaning::class)->execute(new StartMeaningInput($model, actorId: null));
        } finally {
            app()->instance(Elevation::class, $previous);
        }
    }

    /**
     * Fakes the queue, so each batch of the first run is run by runNextBuild().
     */
    public static function holdBuilds(): void
    {
        Queue::fake([BuildEmbeddings::class, DropRetiredSpaces::class]);
        self::$ran = 0;
    }

    /**
     * Runs the next batch of the first run that was queued and not run yet,
     * as the worker would: its place in the queue freed first. Returns
     * whether there was one.
     */
    public static function runNextBuild(): bool
    {
        $pushed = Queue::pushed(BuildEmbeddings::class)->values();

        if (self::$ran >= $pushed->count()) {
            return false;
        }

        $job = $pushed[self::$ran++];
        Cache::lock('laravel_unique_job:'.BuildEmbeddings::class.':'.$job->uniqueId())->forceRelease();
        app()->call([$job, 'handle']);

        return true;
    }

    /**
     * Runs queued batches until none is left, at most 50.
     */
    public static function runBuilds(): void
    {
        for ($count = 0; $count < 50 && self::runNextBuild(); $count++) {
            //
        }
    }

    /**
     * Binds the operator's elevation for the rest of the test.
     */
    public static function operator(): void
    {
        app()->instance(Elevation::class, new OperatorElevation);
    }

    /**
     * A new item with a body of one paragraph, published as the given person.
     */
    public static function publish(User $author, string $title, string $body = '', string $type = 'post', ?string $language = null): Content
    {
        $content = self::draft($author, $title, $body, $type, $language);
        app(PublishRevision::class)->execute(new PublishRevisionInput($content->id, $content->working_revision_id, (string) $author->id));

        return $content->refresh();
    }

    /**
     * A new draft with a body of one paragraph.
     */
    public static function draft(User $author, string $title, string $body = '', string $type = 'post', ?string $language = null): Content
    {
        return app(CreateDraft::class)->execute(new CreateDraftInput(
            type: $type,
            title: $title,
            document: ['type' => 'doc', 'content' => $body === '' ? [] : [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $body]]]]],
            fields: [],
            actorId: (string) $author->id,
            language: $language,
        ));
    }

    /**
     * Moves an item to the trash as the given person.
     */
    public static function trash(Content $content, User $actor): void
    {
        app(TrashContent::class)->execute(new ContentActionInput($content->id, (string) $actor->id));
    }

    /**
     * Sets who may read an item, as the given person: public, private, or
     * protected by a password.
     */
    public static function visibility(Content $content, User $actor, string $visibility, ?string $password = null): void
    {
        app(ChangeVisibility::class)->execute(new ChangeVisibilityInput($content->id, $visibility, $password, (string) $actor->id));
    }
}
