<?php

/**
 * Who is calling the management API: the key, by ID and name, the person
 * it acts as and its abilities. What the HTTP layer holds instead of the
 * key's row.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi;

use App\Domain\ManageApi\Models\ApiKey;
use App\Models\User;

final readonly class ApiCaller
{
    /**
     * @param  list<ApiAbility>  $abilities
     */
    public function __construct(
        public string $keyId,
        public string $keyName,
        public string $personId,
        public array $abilities,
    ) {}

    /**
     * The caller a key is.
     */
    public static function of(ApiKey $key): self
    {
        return new self($key->id, $key->name, (string) $key->user_id, $key->abilities());
    }

    /**
     * A person of the admin who puts back what an app did: held to their own
     * permission alone, and never written down as an app's change.
     *
     * @since 5.0.0
     */
    public static function asPerson(string $personId): self
    {
        return new self('', '', $personId, ApiAbility::cases());
    }

    /**
     * Whether this is a person of the admin, not a key.
     *
     * @since 5.0.0
     */
    public function isPerson(): bool
    {
        return $this->keyId === '';
    }

    /**
     * Whether the key was given this ability.
     */
    public function may(ApiAbility $ability): bool
    {
        return in_array($ability, $this->abilities, true);
    }

    /**
     * Refuses the call unless the key was given every one of these abilities.
     *
     * @throws ManageApiProblem
     */
    public function need(ApiAbility ...$abilities): void
    {
        foreach ($abilities as $ability) {
            if (! $this->may($ability)) {
                throw ManageApiProblem::missingAbility($ability);
            }
        }
    }

    /**
     * What a revision this key writes records as its `via`; null for a person.
     */
    public function via(): ?string
    {
        return $this->isPerson() ? null : 'api:'.$this->keyName;
    }

    /**
     * The person the key acts as, or null when they are gone.
     */
    public function person(): ?User
    {
        return User::query()->find($this->personId);
    }
}
