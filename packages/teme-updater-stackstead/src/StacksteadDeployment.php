<?php

/**
 * One Stackstead deployment as the driver reads it.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\UpdaterStackstead;

use DateTimeImmutable;
use Exception;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;

/**
 * Reads Stackstead's answer for one deployment into Teme's own: its state from Stackstead's status, its times when
 * Stackstead gives them, and a reason in Teme's own words. Nothing Stackstead wrote is kept.
 *
 * @since 1.0.0
 */
final class StacksteadDeployment
{
    /** @var array<string, DeploymentState> Stackstead's statuses, and the state each is */
    private const array STATES = [
        'queued' => DeploymentState::Queued,
        'running' => DeploymentState::Running,
        'waiting' => DeploymentState::Waiting,
        'succeeded' => DeploymentState::Succeeded,
        'failed' => DeploymentState::Failed,
        'cancelled' => DeploymentState::Cancelled,
    ];

    /**
     * Returns the deployment Stackstead describes, or null when its status is not one Teme knows.
     *
     * @param  string  $id  the id the driver remembered, which is the one asked for
     * @param  DateTimeImmutable  $remembered  when the driver started it, for an answer that gives no start
     */
    public static function read(mixed $answer, string $id, DateTimeImmutable $remembered): ?Deployment
    {
        if (! is_array($answer)) {
            return null;
        }

        $status = $answer['status'] ?? null;
        $state = is_string($status) ? (self::STATES[$status] ?? null) : null;

        if ($state === null) {
            return null;
        }

        return new Deployment(
            $id,
            $state,
            self::reason($state),
            self::moment($answer['startedAt'] ?? $answer['createdAt'] ?? null) ?? $remembered,
            in_array($state, [DeploymentState::Succeeded, DeploymentState::Failed, DeploymentState::Cancelled], true) ? self::moment($answer['finishedAt'] ?? null) : null,
        );
    }

    /**
     * Teme's own words for a deployment that failed or waits; null otherwise.
     */
    private static function reason(DeploymentState $state): ?string
    {
        return match ($state) {
            DeploymentState::Failed => 'Stackstead’s deployment of this release failed. Its log is on the deploy group in Stackstead.',
            DeploymentState::Waiting => 'Stackstead is waiting for someone to approve the deployment in its dashboard.',
            default => null,
        };
    }

    private static function moment(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }
}
