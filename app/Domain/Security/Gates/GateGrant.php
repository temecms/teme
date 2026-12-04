<?php

/**
 * Whether a plugin may publish gate rules: only an enabled plugin granted
 * requests.gate.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use App\Domain\Plugins\Models\PluginRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Teme\Contracts\Plugins\Capability;

final readonly class GateGrant
{
    /**
     * The plugin's row, or a refusal unless it is enabled and was granted requests.gate.
     *
     * @throws AuthorizationException
     */
    public static function require(string $code): PluginRecord
    {
        $record = PluginRecord::query()->where('code', $code)->first();

        if ($record === null
            || $record->state !== PluginRecord::ENABLED
            || ! in_array(Capability::RequestsGate->value, $record->consent['capabilities'] ?? [], true)) {
            throw new AuthorizationException(__('This plugin may not refuse requests.'));
        }

        return $record;
    }
}
