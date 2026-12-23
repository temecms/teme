<?php

/**
 * What one page of Tools › AI activity's list asks for: the person, the task and the month (its first day) it is narrowed to, a cursor either way, the page size, and the plugin: a plugin's code, or `teme` for core's own requests.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Queries;

final readonly class AiActivityRequest
{
    public function __construct(
        public ?int $person = null,
        public ?string $task = null,
        public ?string $month = null,
        public ?string $after = null,
        public ?string $before = null,
        public int $perPage = 50,
        public ?string $plugin = null,
        /** Only runs with tools: the rows that took rounds. */
        public bool $runsOnly = false,
        /** The numbered page asked for, as the address wrote it; a cursor wins over it. */
        public mixed $page = null,
    ) {}
}
