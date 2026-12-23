<?php

/**
 * The test's `sync` queue, running each job as one attempt of several, so a
 * plugin's job can be tested on its second or its last try: runJob() swaps
 * it in for one run.
 *
 * @package Teme
 * @since   2.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use Illuminate\Queue\Connectors\ConnectorInterface;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SyncQueue;

final class AttemptQueue extends SyncQueue implements ConnectorInterface
{
    public function __construct(private readonly int $attempt)
    {
        parent::__construct();
    }

    /**
     * Answers itself: it is both the connector and the queue it connects.
     *
     * @param  array<string, mixed>  $config
     */
    public function connect(array $config): self
    {
        return $this;
    }

    /**
     * @param  string  $payload
     * @param  string  $queue
     */
    protected function resolveJob($payload, $queue): SyncJob
    {
        return new class($this->container, $payload, $this->connectionName, (string) $queue, $this->attempt) extends SyncJob
        {
            public function __construct(mixed $container, string $payload, string $connectionName, string $queue, private readonly int $attempt)
            {
                parent::__construct($container, $payload, $connectionName, $queue);
            }

            public function attempts(): int
            {
                return $this->attempt;
            }
        };
    }
}
