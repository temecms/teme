<?php

/**
 * A plugin's door to search by meaning (issue 948), given to a plugin
 * granted meaning.read: the published items nearest an item, read from
 * stored vectors with no AI call and never failing a page, or nearest a
 * text, which goes through the plugin's own embeddings door under its rules
 * and only with the model the site's items were learned with. Every answer
 * names its space.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Plugins;

use App\Domain\Ai\ModelChoices;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Meaning\EmbeddingSpace;
use App\Domain\Meaning\MeaningReader;
use App\Domain\Plugins\Doors\ActingPerson;
use App\Domain\Users\Actors;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Teme\Contracts\Ai\AiEmbed;
use Teme\Contracts\Ai\AiRefused;
use Teme\Contracts\Ai\SiteEmbeddings;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Meaning\MeaningRefused;
use Teme\Contracts\Meaning\MeaningStatus;
use Teme\Contracts\Meaning\NearHit;
use Teme\Contracts\Meaning\NearHits;
use Teme\Contracts\Meaning\NearRequest;
use Teme\Contracts\Meaning\SiteMeaning;
use Throwable;

/**
 * SiteMeaning for one plugin, with its embeddings door when it has one.
 */
final readonly class PluginSiteMeaning implements SiteMeaning
{
    /** How long a text's vector is kept, by space and the text's hash. */
    public const int TEXT_SECONDS = 86_400;

    /** The most characters of a text that are sent: about the recipe's 2,000 tokens. */
    public const int TEXT_CHARACTERS = 8_000;

    /**
     * @param  SiteEmbeddings|null  $embeddings  the plugin's own embeddings door; null when it isn't given one
     */
    public function __construct(private string $code, private ?SiteEmbeddings $embeddings) {}

    public function status(): MeaningStatus
    {
        return $this->reader()->status();
    }

    public function nearItem(string $contentId, NearRequest $request): NearHits
    {
        return $this->onPage(function () use ($contentId, $request): NearHits {
            $space = $this->reader()->readable();

            if ($space === null) {
                return new NearHits([], '');
            }

            $content = $this->reader()->published($contentId);
            $vector = $this->reader()->vectorOf($space, $contentId);

            if ($vector === null) {
                return new NearHits([], $space->name());
            }

            $language = $request->language ?? $this->reader()->languageOf($content);

            // The item itself is left out: in the request while it has room, else from one more hit asked for.
            if (in_array($contentId, $request->excludeIds, true) || count($request->excludeIds) < NearRequest::MOST_EXCLUDED) {
                $leaveOut = new NearRequest($request->limit, $request->types, $request->language, array_values(array_unique([...$request->excludeIds, $contentId])), $request->minSimilarity);

                return $this->reader()->nearVector($space, $vector, $language, $leaveOut);
            }

            $oneMore = new NearRequest(min($request->limit + 1, NearRequest::MOST), $request->types, $request->language, $request->excludeIds, $request->minSimilarity);
            $near = $this->reader()->nearVector($space, $vector, $language, $oneMore);
            $hits = array_values(array_filter($near->hits, fn (NearHit $hit): bool => $hit->contentId !== $contentId));

            return new NearHits(array_slice($hits, 0, $request->limit), $near->space);
        });
    }

    public function scoreItems(string $contentId, array $candidateIds): NearHits
    {
        self::checkCandidates($candidateIds);

        return $this->onPage(function () use ($contentId, $candidateIds): NearHits {
            $space = $this->reader()->readable();

            if ($space === null) {
                return new NearHits([], '');
            }

            $this->reader()->published($contentId);
            $vector = $this->reader()->vectorOf($space, $contentId);

            return $vector === null ? new NearHits([], $space->name()) : $this->reader()->scoreVector($space, $vector, $candidateIds);
        });
    }

    /**
     * Runs a read a page may make: a refusal of what the plugin asked
     * still throws, but any other failure, such as the store's, is
     * recorded as a fault and answers no hits, so it never fails the page.
     *
     * @param  Closure(): NearHits  $read
     */
    private function onPage(Closure $read): NearHits
    {
        try {
            return $read();
        } catch (MeaningRefused $refused) {
            throw $refused;
        } catch (Throwable $failure) {
            Context::scope(fn () => report($failure), ['plugin' => $this->code, 'socket' => SiteMeaning::class]);

            return new NearHits([], '');
        }
    }

    public function nearText(string $text, string $task, NearRequest $request, string $actingPersonId): NearHits
    {
        $space = $this->reader()->readable();

        if ($space === null) {
            return new NearHits([], '');
        }

        $vector = $this->vectorFor($space, $text, $task, $actingPersonId);

        return $this->reader()->nearVector($space, $vector, $request->language ?? app(SiteLanguages::class)->defaultTag(), $request);
    }

    public function scoreText(string $text, string $task, array $candidateIds, string $actingPersonId): NearHits
    {
        self::checkCandidates($candidateIds);
        $space = $this->reader()->readable();

        if ($space === null) {
            return new NearHits([], '');
        }

        return $this->reader()->scoreVector($space, $this->vectorFor($space, $text, $task, $actingPersonId), $candidateIds);
    }

    /**
     * The text's vector in the space: kept for a day, or made through the
     * plugin's embeddings door once every rule is met, before anything is sent.
     *
     * @return list<float>
     *
     * @throws MeaningRefused
     */
    private function vectorFor(EmbeddingSpace $space, string $text, string $task, string $actingPersonId): array
    {
        // A rollback would take the record and the spend with it while the service still bills.
        if (app('db.transactions')->callbackApplicableTransactions()->isNotEmpty()) {
            throw new MeaningRefused(__('A plugin sends text to compare only outside a database transaction.'));
        }

        $text = trim(mb_substr(trim($text), 0, self::TEXT_CHARACTERS));

        if ($text === '') {
            throw new MeaningRefused(__('Send some text to compare.'));
        }

        if ($this->embeddings === null) {
            throw new MeaningRefused(__('This plugin can’t send text to compare: it needs the ai capability and an AI task whose needs include embeddings.'));
        }

        try {
            ActingPerson::require($actingPersonId);
        } catch (WriteRefused $refused) {
            throw new MeaningRefused($refused->getMessage());
        }

        if (app(Actors::class)->find($actingPersonId)?->can('ai.use') !== true) {
            throw new MeaningRefused(__('The person this work runs for may not use AI.'));
        }

        $declared = app(PluginAiTasks::class)->declared($this->code, $task);

        if ($declared === null || ! in_array('embeddings', $declared->needValues(), true)) {
            throw new MeaningRefused(__('This plugin doesn’t declare the AI task :task with embeddings among its needs.', ['task' => $task]));
        }

        // Vectors of two models can't be compared: only the model the items were learned with.
        $choice = app(ModelChoices::class)->forStem(PluginAiTasks::stem($this->code, $task));

        if ($choice === null || $choice->primary->provider !== $space->provider || $choice->primary->model !== $space->model) {
            throw new MeaningRefused(__('Choose :model for :task in Settings › AI: it’s the model this site’s items were learned with.', ['model' => "{$space->provider}:{$space->model}", 'task' => $declared->label]));
        }

        $key = 'meaning.text:'.$space->name().':'.hash('sha256', $text);
        $kept = Cache::store('database')->get($key);

        if (is_string($kept)) {
            $vector = json_decode($kept, true);

            if (is_array($vector) && count($vector) === $space->dimensions) {
                return array_values(array_map(floatval(...), $vector));
            }
        }

        try {
            $made = $this->embeddings->embed(new AiEmbed($task, [$text], AiEmbed::QUERY), $actingPersonId);
        } catch (AiRefused $refused) {
            throw new MeaningRefused($refused->getMessage());
        }

        $vector = $made->vectors[0] ?? null;

        if ($made->provider !== $space->provider || $made->model !== $space->model || $made->dimensions !== $space->dimensions || ! is_array($vector)) {
            throw new MeaningRefused(__('The AI service answered with a vector that doesn’t fit this site’s items.'));
        }

        $vector = array_map(floatval(...), $vector);
        Cache::store('database')->put($key, (string) json_encode($vector), self::TEXT_SECONDS);

        return $vector;
    }

    /**
     * @param  array<array-key, mixed>  $candidateIds
     *
     * @throws MeaningRefused
     */
    private static function checkCandidates(array $candidateIds): void
    {
        if (count($candidateIds) > self::MOST_CANDIDATES) {
            throw new MeaningRefused(__('Score at most 500 candidates at once.'));
        }
    }

    private function reader(): MeaningReader
    {
        return app(MeaningReader::class);
    }
}
