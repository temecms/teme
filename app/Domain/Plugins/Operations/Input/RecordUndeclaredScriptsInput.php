<?php

/**
 * What RecordUndeclaredScripts needs: the plugin found writing a script
 * straight into a page, and the version it was found in. A page view acts
 * for nobody, so there is no actor.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RecordUndeclaredScriptsInput implements OperationInput
{
    /**
     * @param  string  $name  the plugin's name, as the registry keys it
     * @param  string  $version  the version whose markup carried the script
     */
    public function __construct(
        public string $name,
        public string $version,
    ) {}

    public function actorId(): ?string
    {
        return null;
    }
}
