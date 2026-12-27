<?php

/**
 * What `AllowPluginWebsite` needs: the plugin, the kind and the website, where it was entered, and who allows it.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class AllowPluginWebsiteInput implements OperationInput
{
    public function __construct(
        public string $pluginCode,
        public string $kind,
        public string $host,
        public string $actorId,
        /** The field it was entered under, such as "Ads: Code"; null from the plugin's "What it may do". */
        public ?string $place = null,
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}
