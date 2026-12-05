<?php

/**
 * A plugin that gives the switches of its switches settings each time its
 * settings page opens.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Settings;

/**
 * A plugin that gives the switches of its switches settings each time its
 * settings page opens, for choices only known on the site, such as its
 * types. Asked within a time budget; one that throws or runs over gives no
 * switches, and the setting keeps its stored value.
 *
 * @since 1.16.0
 */
interface OffersSettingChoices
{
    /**
     * The switches for one of the plugin's switches settings, at most 100,
     * in the order shown.
     *
     * @param  string  $key  the setting's key
     *
     * @return list<SettingChoice>
     *
     * @since 1.16.0
     */
    public function settingChoices(string $key): array;
}
