<?php

/**
 * What `DecidePluginCode` needs: the plugin, whether to approve or refuse,
 * the scripts and websites it is about, by their IDs, and who is deciding.
 *
 * @package Teme
 * @since   4.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class DecidePluginCodeInput implements OperationInput
{
    /**
     * @param  list<string>  $scripts
     * @param  list<string>  $websites
     */
    public function __construct(
        public string $pluginCode,
        public bool $approve,
        public array $scripts,
        public array $websites,
        public string $actorId,
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}
