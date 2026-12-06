<?php

declare(strict_types=1);

namespace Tests\Fixtures\Meaning;

use App\Domain\Meaning\EmbeddedTexts;
use App\Domain\Meaning\EmbeddingModel;
use App\Domain\Meaning\EmbeddingsPaused;
use App\Domain\Meaning\EmbedsTexts;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * An embeddings call for tests that never leaves the process: each text
 * becomes a small vector of its words' counts, folded into the model's
 * dimensions, so texts sharing words are close. It keeps every request, and
 * pauses when told to. Bound by meaningFakes() in tests/Pest.php.
 */
final class FakeEmbeddings implements EmbedsTexts
{
    /** @var list<EmbeddingModel> */
    public array $offered;

    /** @var list<array{model: string, texts: list<string>}> */
    public array $sent = [];

    /** The reason the next request pauses for, once: budget or rate-limited. */
    public ?string $pauseNext = null;

    /** A failure the next call throws, as a provider's error or AI switched off would. */
    public ?Throwable $failNext = null;

    public function __construct()
    {
        $this->offered = [
            new EmbeddingModel('openai', 'text-embedding-3-small', 'text-embedding-3-small', 64, 20_000),
            new EmbeddingModel('voyage', 'voyage-3.5-lite', 'voyage-3.5-lite', 8, null),
        ];
    }

    public function models(): array
    {
        return $this->offered;
    }

    public function embed(array $texts, string $model): EmbeddedTexts
    {
        if ($this->failNext !== null) {
            $failure = $this->failNext;
            $this->failNext = null;

            throw $failure;
        }

        if ($this->pauseNext !== null) {
            $reason = $this->pauseNext;
            $this->pauseNext = null;

            throw new EmbeddingsPaused($reason, 30);
        }

        $chosen = null;

        foreach ($this->offered as $offered) {
            if ($offered->ref() === $model) {
                $chosen = $offered;
            }
        }

        if ($chosen === null) {
            throw new LogicException("No model {$model}.");
        }

        $this->sent[] = ['model' => $model, 'texts' => $texts];
        $tokens = array_sum(array_map(fn (string $text): int => (int) ceil(mb_strlen($text) / 4), $texts));

        return new EmbeddedTexts(
            array_map(fn (string $text): array => self::vector($text, $chosen->dimensions), $texts),
            $chosen->provider,
            $chosen->model,
            $chosen->dimensions,
            $tokens,
            $chosen->pricePerMillion === null ? null : (int) ceil($tokens * $chosen->pricePerMillion / 1_000_000),
            strtolower((string) Str::ulid()),
        );
    }

    /**
     * How many texts were sent, in every request.
     */
    public function textsSent(): int
    {
        return array_sum(array_map(fn (array $request): int => count($request['texts']), $this->sent));
    }

    /**
     * @return list<float>
     */
    public static function vector(string $text, int $dimensions): array
    {
        $vector = array_fill(0, $dimensions, 0.0);

        foreach (preg_split('/\W+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $vector[crc32($word) % $dimensions] += 1.0;
        }

        return $vector;
    }
}
