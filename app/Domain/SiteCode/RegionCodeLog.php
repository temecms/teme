<?php

/**
 * Writes each change to a region's Custom HTML code to the security log,
 * with the code and hosts before and after, as site code's changes are.
 *
 * @package Teme
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\SiteCode;

use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;

/**
 * The security log's record of a region's Custom HTML code
 * (docs/architecture/security.md): one event a card, its context flat, as
 * the log's context holds plain values only.
 */
final class RegionCodeLog
{
    /**
     * Logs each change saved into a revision: added, changed or removed.
     *
     * @param  list<array{kind: 'added'|'changed'|'removed', id: string, before: array{code: string, origins: list<string>, websites?: array<string, list<string>>}, after: array{code: string, origins: list<string>, websites?: array<string, list<string>>}}>  $changes
     */
    public static function saved(array $changes, int|string|null $actorId, string $contentId, string $region, string $revisionId): void
    {
        foreach ($changes as $change) {
            $type = match ($change['kind']) {
                'added' => SecurityEventType::SiteCodeCardAdded,
                'changed' => SecurityEventType::SiteCodeCardChanged,
                'removed' => SecurityEventType::SiteCodeCardRemoved,
            };

            self::record($type, $change, $actorId, $contentId, $region, $revisionId);
        }
    }

    /**
     * Logs each change a publish puts on the site.
     *
     * @param  list<array{kind: 'added'|'changed'|'removed', id: string, before: array{code: string, origins: list<string>, websites?: array<string, list<string>>}, after: array{code: string, origins: list<string>, websites?: array<string, list<string>>}}>  $changes
     */
    public static function published(array $changes, int|string|null $actorId, string $contentId, string $region, string $revisionId): void
    {
        foreach ($changes as $change) {
            self::record(SecurityEventType::SiteCodeCardPublished, $change, $actorId, $contentId, $region, $revisionId);
        }
    }

    /**
     * @param  array{kind: 'added'|'changed'|'removed', id: string, before: array{code: string, origins: list<string>, websites?: array<string, list<string>>}, after: array{code: string, origins: list<string>, websites?: array<string, list<string>>}}  $change
     */
    private static function record(SecurityEventType $type, array $change, int|string|null $actorId, string $contentId, string $region, string $revisionId): void
    {
        app(SecurityLog::class)->record($type, $actorId, context: [
            'region' => $region,
            'content' => $contentId,
            'card' => $change['id'],
            'revision' => $revisionId,
            'change' => $change['kind'],
            'before_code' => $change['before']['code'],
            'after_code' => $change['after']['code'],
            'before_origins' => implode(' ', $change['before']['origins']),
            'after_origins' => implode(' ', $change['after']['origins']),
            'before_websites' => self::websites($change['before']['websites'] ?? []),
            'after_websites' => self::websites($change['after']['websites'] ?? []),
        ]);
    }

    /**
     * A card's websites as the log keeps them, each kind:host, as site code's are.
     *
     * @param  array<string, list<string>>  $websites
     */
    private static function websites(array $websites): string
    {
        $listed = [];

        foreach ($websites as $kind => $hosts) {
            foreach ($hosts as $host) {
                $listed[] = "{$kind}:{$host}";
            }
        }

        return implode(' ', $listed);
    }
}
