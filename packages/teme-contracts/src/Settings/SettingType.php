<?php

/**
 * The kinds of value a setting can hold.
 *
 * @package Teme
 * @since   0.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Settings;

/**
 * The kinds of value a setting can hold. Each has one form control.
 *
 * @since 0.1.0
 */
enum SettingType: string
{
    /** @since 0.1.0 */
    case Text = 'text';

    /** @since 0.1.0 */
    case Textarea = 'textarea';

    /** @since 0.1.0 */
    case Number = 'number';

    /** @since 0.1.0 */
    case Boolean = 'boolean';

    /** @since 0.1.0 */
    case Select = 'select';

    /** @since 0.1.0 */
    case MultiSelect = 'multiselect';

    /** @since 0.1.0 */
    case Url = 'url';

    /** @since 0.1.0 */
    case Email = 'email';

    /** @since 0.1.0 */
    case Secret = 'secret';

    /** @since 0.1.0 */
    case Timezone = 'timezone';

    /** @since 0.1.0 */
    case Color = 'color';

    /** @since 0.1.0 */
    case Media = 'media';

    /** @since 0.1.0 */
    case Pairs = 'pairs';

    /** @since 0.1.0 */
    case Urls = 'urls';

    /** @since 0.1.0 */
    case Person = 'person';

    /** @since 0.1.0 */
    case Hours = 'hours';

    /**
     * A time of day, stored as `HH:MM` in 24-hour time, or `''` when unset.
     *
     * @since 1.11.0
     */
    case Time = 'time';

    /**
     * One of the site's items, stored as its ID, or `''` when none is chosen.
     *
     * @since 1.36.0
     */
    case Content = 'content';

    /** @since 1.0.0 */
    case Term = 'term';

    /** @since 1.0.0 */
    case ContentType = 'type';

    /** Markup in a monospace box, up to 65,535 characters. @since 1.0.0 */
    case Code = 'code';

    /** A list of items of one shape, stored as a JSON list. @since 1.0.0 */
    case Repeater = 'repeater';

    /**
     * A list of switches whose choices the owner gives each time the
     * settings page opens; the value is the choices switched off.
     *
     * @since 1.16.0
     */
    case Switches = 'switches';
}
