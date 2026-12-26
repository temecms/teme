<?php

/**
 * One request a plugin sent to the site's AI in a test, as core sent it on.
 *
 * @package Teme
 * @since   4.9.1
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

final readonly class AskedAi
{
    /**
     * @param  string  $task  the task's id, as the plugin's manifest declares it
     * @param  string|null  $plugin  the code of the plugin that asked
     * @param  array<string, string>  $inputs  by name
     * @param  array<string, mixed>|null  $schema
     * @param  string|null  $personId  whom it was asked for
     * @param  string|null  $itemId  the item it was about
     */
    public function __construct(
        public string $task,
        public ?string $plugin,
        public string $instructions,
        public array $inputs,
        public ?array $schema,
        public int $maxOutputTokens,
        public int $timeoutSeconds,
        public int $maxSearches,
        public ?string $personId,
        public ?string $itemId,
    ) {}
}
