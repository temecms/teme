<?php

/**
 * Where cleaned insertion HTML sits in a document: each top-level index
 * maps to the markup drawn before that node (count of content means after
 * the last). Built by PlanBuilder for DocumentRenderer.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions;

final readonly class InsertionPlan
{
    /**
     * @param  array<int, list<string>>  $at  index => cleaned HTML fragments
     * @param  array<string, list<string>>  $origins  CSP directive => https origins
     * @param  list<string>  $drawn  the keys of the insertions with markup that found their place
     */
    public function __construct(
        private array $at,
        public array $origins = [],
        public array $drawn = [],
    ) {}

    /**
     * The markup drawn before each top-level index.
     *
     * @return array<int, list<string>>
     */
    public function at(): array
    {
        return $this->at;
    }

    /**
     * Whether any insertion will be drawn.
     */
    public function empty(): bool
    {
        return $this->at === [];
    }
}
