<?php

/**
 * A plugin's warning about an item it is about to save: the save goes through,
 * and the sentence is shown to the person beside it.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * A plugin's warning about a save that goes through anyway, such as an ad's
 * code looking incomplete. A BeforeSave listener answers it instead of a Veto;
 * a refusal still refuses. Its one sentence is shown beside the save.
 *
 * @since 1.11.0
 */
final readonly class SaveWarning
{
    /**
     * @param  string  $reason  one sentence for the person, shown beside the save
     *
     * @since 1.11.0
     */
    public function __construct(public string $reason) {}
}
