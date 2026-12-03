<?php

/**
 * One deployment as the host reports it.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

use DateTimeImmutable;

/**
 * One deployment as the host reports it: its id, how it stands, Teme's own words for why it failed, and when it
 * began and ended.
 *
 * @since next
 */
final readonly class Deployment
{
    /**
     * @param  string  $id  the host's id for the deployment
     * @param  string|null  $reason  Teme's own words for why it failed or waits, never the host's raw text
     *
     * @since next
     */
    public function __construct(
        public string $id,
        public DeploymentState $state,
        public ?string $reason,
        public DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $finishedAt,
    ) {}
}
