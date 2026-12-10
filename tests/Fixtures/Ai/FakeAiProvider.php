<?php

declare(strict_types=1);

namespace Tests\Fixtures\Ai;

use App\Domain\Ai\AiCapability;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\AiPrice;
use App\Domain\Ai\AiProvider;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiResult;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\AiVectors;
use App\Domain\Ai\MakesEmbeddings;
use LogicException;

/**
 * A provider for tests that never leaves the process: it answers each request
 * with the next scripted result or failure, and keeps every request it was
 * sent. Registered by aiFake() in tests/Pest.php. Its fake-embed model makes
 * vectors of three dimensions, each the next scripted one (issue 948).
 */
final class FakeAiProvider implements AiProvider, MakesEmbeddings
{
    /** The most texts one of its embeddings requests holds. */
    public int $mostTexts = 100;

    /** The most tokens one of its embeddings requests holds, or none. */
    public ?int $mostTokens = null;

    /** @var list<list<string>> the texts of each embeddings request, in order */
    public array $embedded = [];

    /** @var list<string> each embeddings request's input type, in order */
    public array $inputTypes = [];

    /** @var list<AiVectors|AiFailure> */
    private array $vectors = [];

    public bool $ready = true;

    /** @var list<AiRequest> */
    public array $requests = [];

    /** @var list<AiResult|AiFailure|RunScript> */
    private array $script = [];

    public function key(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Fake AI';
    }

    public function ready(): bool
    {
        return $this->ready;
    }

    public function models(): array
    {
        // $1 a million input tokens, $2 a million output.
        $price = new AiPrice(input: 1_000_000, output: 2_000_000);

        return [
            new AiModel('fake-text', 'Fake text', [AiCapability::Text, AiCapability::StructuredOutput], $price),
            new AiModel('fake-vision', 'Fake vision', [AiCapability::Text, AiCapability::ImagesIn, AiCapability::StructuredOutput], $price),
            new AiModel('fake-unpriced', 'Fake unpriced', [AiCapability::Text]),
            new AiModel('fake-embed', 'Fake embeddings', [AiCapability::Embeddings]),
            new AiModel('fake-tools', 'Fake tools', [AiCapability::Text, AiCapability::Tools], $price),
            // Searches the web at $10 a thousand searches (issue 862).
            new AiModel('fake-search', 'Fake search', [AiCapability::Text, AiCapability::StructuredOutput, AiCapability::WebSearch], new AiPrice(input: 1_000_000, output: 2_000_000, search: 10_000)),
        ];
    }

    public function answer(AiResult ...$results): self
    {
        foreach ($results as $result) {
            $this->script[] = $result;
        }

        return $this;
    }

    /**
     * Scripts the next run with tools.
     */
    public function run(RunScript $script): self
    {
        $this->script[] = $script;

        return $this;
    }

    public function fail(AiFailure ...$failures): self
    {
        foreach ($failures as $failure) {
            $this->script[] = $failure;
        }

        return $this;
    }

    public function complete(AiRequest $request): AiResult
    {
        $this->requests[] = $request;
        $next = array_shift($this->script) ?? throw new LogicException('The fake AI provider has no answer left.');

        if ($next instanceof AiFailure) {
            throw $next;
        }

        return $next instanceof RunScript ? $this->play($request, $next) : $next;
    }

    /**
     * Plays a run the way the library's loop does: a round is asked of the
     * session first, a round that calls tools has them run through it unless
     * it is the last the run may take, and a round that answers ends it.
     */
    private function play(AiRequest $request, RunScript $script): AiResult
    {
        $session = $request->run ?? throw new LogicException('A run script needs a request that carries a run.');
        $text = '';

        foreach ($script->rounds as $round) {
            if (! $session->beginRound()) {
                break;
            }

            if (isset($round['fail'])) {
                throw $session->rounds > 1 ? $round['fail']->withUsage($session->usage()) : $round['fail'];
            }

            $session->spent($round['usage'] ?? new AiUsage(100, 20));
            $calls = $round['calls'] ?? [];

            if ($calls === []) {
                $text = $round['text'] ?? '';

                break;
            }

            // The last round the run may take asks for tools that are never run.
            if ($session->rounds >= $session->maxRounds) {
                $session->stop ??= 'limit';

                break;
            }

            foreach ($calls as [$tool, $input]) {
                $session->call($tool, $input);
            }
        }

        return new AiResult('fake-tools-2026-12', $session->usage(), 700, text: $text);
    }

    /**
     * Scripts the next embeddings answers or failures.
     */
    public function vectors(AiVectors|AiFailure ...$answers): self
    {
        foreach ($answers as $answer) {
            $this->vectors[] = $answer;
        }

        return $this;
    }

    public function dimensionsOf(string $model): ?int
    {
        return $model === 'fake-embed' ? 3 : null;
    }

    public function mostTextsToEmbed(string $model): int
    {
        return $this->mostTexts;
    }

    public function mostTokensToEmbed(string $model): ?int
    {
        return $this->mostTokens;
    }

    public function embed(array $texts, string $model, int $dimensions, int $timeoutSeconds = 30, string $inputType = self::DOCUMENT): AiVectors
    {
        $this->embedded[] = $texts;
        $this->inputTypes[] = $inputType;
        $next = array_shift($this->vectors) ?? throw new LogicException('The fake AI provider has no vectors left.');

        if ($next instanceof AiFailure) {
            throw $next;
        }

        return $next;
    }
}
