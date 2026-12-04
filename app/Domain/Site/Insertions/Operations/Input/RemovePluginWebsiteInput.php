<?php

/**
 * What `RemovePluginWebsite` needs: the plugin's website and who is deciding.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RemovePluginWebsiteInput implements OperationInput
{
    public function __construct(
        public string $websiteId,
        public string $actorId,
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}
