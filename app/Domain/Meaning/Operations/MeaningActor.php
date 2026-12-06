<?php

/**
 * Who may change what Teme keeps for search by meaning (issue 948): a person
 * who may manage Settings › AI, or the operator, for a console command or
 * the site's own work after a publish.
 *
 * @package Teme
 * @since   1.19.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Meaning\Operations;

use App\Domain\Ai\AiSettings;
use App\Domain\Support\Security\Operator;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The one check every Meaning Operation makes before it reads or writes.
 */
final class MeaningActor
{
    /**
     * @throws AuthorizationException for anyone else
     */
    public static function check(?string $actorId): void
    {
        if ($actorId === null) {
            if (Operator::isPresent()) {
                return;
            }

            throw new AuthorizationException('Not permitted to change search by meaning.');
        }

        $actor = User::query()->find($actorId);

        if ($actor === null || ! $actor->can(AiSettings::ABILITY)) {
            throw new AuthorizationException('Not permitted to change search by meaning.');
        }
    }
}
