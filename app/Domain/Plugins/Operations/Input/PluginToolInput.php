<?php

/**
 * A call of a plugin's tool from the management API (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

/**
 * A call of a plugin's tool from the management API: the plugin's code, the
 * tool's id, the input as the caller sent it, the caller's reason, the key
 * by ID and name, whether it was given tools.run, its person, and the
 * preview's token for a run.
 */
final readonly class PluginToolInput implements OperationInput
{
    /**
     * @param  array<array-key, mixed>  $input
     */
    public function __construct(
        public string $code,
        public string $tool,
        public array $input,
        public ?string $reason,
        public string $keyId,
        public string $keyName,
        public bool $keyRunsTools,
        public string $personId,
        public ?string $token = null,
    ) {}

    public function actorId(): string
    {
        return $this->personId;
    }
}
