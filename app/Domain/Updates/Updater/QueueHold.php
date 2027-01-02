<?php

/**
 * Holds the background queues while an update is carried out (issue 2118): a worker finishes the job it has and takes
 * no other, so a long queue no longer keeps an update waiting, and the jobs left carry on afterwards. It is the
 * queue's own pause, kept in the cache for a short while and renewed at each of the updater's passes, so an updater
 * that dies never leaves the queues stopped.
 *
 * @package Teme
 * @since   5.0.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Updater;

use Illuminate\Queue\QueueManager;

final readonly class QueueHold
{
    /** How long a queue stays held after the updater's last pass, which comes every few seconds. */
    public const int SECONDS = 300;

    /** The everyday queue's connection: emails, picture sizes, pages to prepare. */
    private const string DEFAULT = 'database';

    /** The long queue's connection: backups, exports, imports. */
    private const string LONG = 'database-long';

    public function __construct(private QueueManager $queues) {}

    /**
     * Holds both queues, or holds them for longer.
     */
    public function hold(): void
    {
        $this->pause(self::DEFAULT);
        $this->pause(self::LONG);
    }

    /**
     * Holds the long queue alone, while an update waits for a backup or an export: no other one starts, and emails
     * still go out.
     */
    public function holdLong(): void
    {
        $this->pause(self::LONG);
        $this->resume(self::DEFAULT);
    }

    /**
     * Lets both go on.
     */
    public function release(): void
    {
        $this->resume(self::DEFAULT);
        $this->resume(self::LONG);
    }

    private function pause(string $connection): void
    {
        $this->queues->pauseFor($connection, self::queue($connection), self::SECONDS);
    }

    private function resume(string $connection): void
    {
        if ($this->queues->isPaused($connection, self::queue($connection))) {
            $this->queues->resume($connection, self::queue($connection));
        }
    }

    private static function queue(string $connection): string
    {
        return (string) config("queue.connections.{$connection}.queue", 'default');
    }
}
