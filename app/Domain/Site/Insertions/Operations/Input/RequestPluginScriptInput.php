<?php

/**
 * What `RequestPluginScript` needs: the plugin, what the script is called,
 * its exact text, the person the request is made for, and the kind of
 * consent it waits for (`necessary` runs always).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Insertions\Operations\Input;

use Teme\Contracts\Operations\OperationInput;

final readonly class RequestPluginScriptInput implements OperationInput
{
    public function __construct(
        public string $pluginCode,
        public string $name,
        public string $script,
        public string $actorId,
        public string $consent = 'necessary',
    ) {}

    public function actorId(): string
    {
        return $this->actorId;
    }
}
