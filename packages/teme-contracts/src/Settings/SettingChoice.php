<?php

/**
 * One switch of a switches setting, as its owner gives it when the settings
 * page opens.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Settings;

/**
 * One switch of a switches setting, as its owner gives it when the settings
 * page opens: the value stored while it is off, at most 191 characters; its
 * label, plain text of at most 120 characters; a quiet note beside it, such
 * as a count; and, when it can't be changed here, the reason, shown under
 * it while it is drawn switched off and greyed.
 *
 * @since 1.16.0
 */
final readonly class SettingChoice
{
    /**
     * @since 1.16.0
     */
    public function __construct(
        public string $value,
        public string $label,
        public ?string $note = null,
        public ?string $unavailable = null,
    ) {}
}
