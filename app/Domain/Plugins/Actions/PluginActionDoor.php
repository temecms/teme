<?php

/**
 * A plugin's door to ask other plugins to act: bound to the asking plugin,
 * it hands each request to the ActionRunner as that plugin.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Actions;

use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\PluginActions;

final readonly class PluginActionDoor implements PluginActions
{
    public function __construct(
        private string $name,
        private string $code,
    ) {}

    public function ask(string $plugin, string $action, array $payload, string $actingPersonId): ActionAnswer
    {
        return app(ActionRunner::class)->run($this->name, $this->code, $plugin, $action, $payload, $actingPersonId);
    }
}
