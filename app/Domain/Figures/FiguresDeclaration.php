<?php

/**
 * What a plugin declares under contributes.figures (docs/guides/developers/plugins/figures.md):
 * today only the counting beacon. Needs figures.provide and the figures slot
 * in provides.
 *
 * @package Teme
 * @since   1.23.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Figures;

use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Slots\PluginSlots;
use Teme\Contracts\Figures\HandlesFigureHits;
use Teme\Contracts\Plugins\Capability;

final class FiguresDeclaration
{
    /**
     * Whether the manifest asks for the counting beacon.
     */
    public static function beacon(Manifest $manifest): bool
    {
        $declared = $manifest->contributes()['figures'] ?? null;

        return is_array($declared) && ($declared['beacon'] ?? false) === true;
    }

    /**
     * Why the declaration can't be used, or nothing when it can.
     *
     * @param  array<array-key, mixed>  $contributes
     * @param  list<string>|null  $capabilities
     *
     * @return list<string>
     */
    public static function errors(array $contributes, ?array $capabilities): array
    {
        if (! array_key_exists('figures', $contributes)) {
            return [];
        }

        $declared = $contributes['figures'];

        if (! is_array($declared) || array_diff(array_keys($declared), ['beacon']) !== [] || (array_key_exists('beacon', $declared) && ! is_bool($declared['beacon']))) {
            return [__('Its figures must be an object that may hold beacon, true or false.')];
        }

        $errors = [];

        if (! in_array(PluginSlots::FIGURES, (array) ($contributes['provides'] ?? []), true)) {
            $errors[] = __('It declares figures but doesn’t fill the figures slot in provides.');
        }

        if ($capabilities !== null && ! in_array(Capability::FiguresProvide->value, $capabilities, true)) {
            $errors[] = __('It declares figures, but the plugin doesn’t ask for :capability.', ['capability' => Capability::FiguresProvide->value]);
        }

        return $errors;
    }

    /**
     * What a starting plugin's class must implement for the beacon it declares.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<string>
     */
    public static function startErrors(array $contributes, object $plugin): array
    {
        $declared = $contributes['figures'] ?? null;

        if (is_array($declared) && ($declared['beacon'] ?? false) === true && ! $plugin instanceof HandlesFigureHits) {
            return [__('It declares a figures beacon but doesn’t implement :interface.', ['interface' => HandlesFigureHits::class])];
        }

        return [];
    }
}
