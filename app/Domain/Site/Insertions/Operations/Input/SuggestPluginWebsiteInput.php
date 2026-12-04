<?php

/**
 * What `SuggestPluginWebsite` needs: the plugin, the kind and the website, how it came, and for whom.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class SuggestPluginWebsiteInput implements OperationInput
{
    public function __construct(
        public string $pluginCode,
        public string $kind,
        public string $host,
        /** One of PluginWebsite's sources: plugin, page or kept; never person. */
        public string $source,
        /** The person the work runs for; null for Teme itself, as a page is drawn. */
        public ?string $actorId = null,
        public ?string $place = null,
        public ?string $note = null,
    ) {}

    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
