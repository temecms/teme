<?php

/**
 * What signing in on a provider gave Teme: the keys and who the account is.
 * Held for the length of one Operation; never logged and never shown.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Accounts;

use Carbon\CarbonImmutable;
use SensitiveParameter;

final readonly class AccountExchange
{
    public function __construct(
        #[SensitiveParameter] public string $token,
        #[SensitiveParameter] public ?string $refreshToken,
        public ?CarbonImmutable $expiresAt,
        public string $label = '',
        public string $handle = '',
    ) {}
}
