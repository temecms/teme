<?php

/**
 * One model's answer: its text, or its data decoded from JSON when the request
 * carried a schema; the model as the provider named it; the tokens it used;
 * how long it took; and the web pages it cited when it searched (issue 862).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai;

use InvalidArgumentException;
use Teme\Contracts\Ai\AiSource;

final readonly class AiResult
{
    /**
     * @param  array<string, mixed>|null  $data
     * @param  list<AiSource>  $sources
     */
    public function __construct(
        public string $model,
        public AiUsage $usage,
        public int $latencyMs,
        public ?string $text = null,
        public ?array $data = null,
        public array $sources = [],
    ) {
        if ($latencyMs < 0) {
            throw new InvalidArgumentException('AI usage counts can\'t be negative.');
        }

        if (($text === null) === ($data === null)) {
            throw new InvalidArgumentException('An AI result carries text or data, never both or neither.');
        }
    }
}
