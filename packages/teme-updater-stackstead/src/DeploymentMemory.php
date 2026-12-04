<?php

/**
 * The deployments the Stackstead driver started, kept in the database.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead;

use DateTimeImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Remembers each deployment the driver asked Stackstead for, one row each, so the updater can follow the newest one
 * after a restart. Stackstead's deploy token can't list a deploy group's deployments, so this is the only record of
 * which one is the site's.
 *
 * @since 1.0.0
 */
final class DeploymentMemory
{
    /** The table it is kept in. */
    public const string TABLE = 'stackstead_deployments';

    /**
     * Remembers a deployment Stackstead accepted, before the driver returns.
     */
    public function remember(string $id, string $tag): void
    {
        DB::table(self::TABLE)->insertOrIgnore([
            'deployment_id' => $id,
            'tag' => $tag,
            'started_at' => Date::now()->format('Y-m-d H:i:s.uP'),
        ]);
    }

    /**
     * Returns the newest deployment the driver started, or null when it has started none.
     *
     * @return array{id: string, tag: string, startedAt: DateTimeImmutable}|null
     */
    public function newest(): ?array
    {
        $row = DB::table(self::TABLE)->orderByDesc('id')->first();

        if ($row === null) {
            return null;
        }

        return ['id' => (string) $row->deployment_id, 'tag' => (string) $row->tag, 'startedAt' => new DateTimeImmutable((string) $row->started_at)];
    }
}
