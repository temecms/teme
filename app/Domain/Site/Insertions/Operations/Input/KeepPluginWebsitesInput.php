<?php

/**
 * What `KeepPluginWebsites` needs: the plugin whose saved ad code waits for
 * the update's snapshot. Only the operator takes it, so it names no person.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class KeepPluginWebsitesInput implements OperationInput
{
    public function __construct(public string $pluginCode) {}

    public function actorId(): ?string
    {
        return null;
    }
}
