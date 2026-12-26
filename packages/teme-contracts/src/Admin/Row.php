<?php

/**
 * One record's row in a table: its id, its cells by declared column id, the
 * actions not offered on it, such as Enable on one already enabled, and what
 * one of its own actions may be run for, such as each language to translate into.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

use InvalidArgumentException;
use Teme\Contracts\Lists\Cell;

/**
 * One record's row in a table: its id, its cells by declared column id, the
 * actions not offered on it, such as Enable on one already enabled, and what
 * one of its own actions may be run for, such as each language to translate into.
 *
 * @since 1.0.0
 */
final readonly class Row
{
    /**
     * The most choices one action has on a row.
     *
     * @since 1.39.0
     */
    public const int MOST_CHOICES = 10;

    /**
     * @param  array<string, Cell>  $cells
     * @param  list<string>  $unavailable  action ids not offered on this row
     * @param  array<string, array<string, string>>  $choices  by the id of a declared action marked for rows: each choice's words by its value, such as ['translate' => ['yo' => 'Yoruba']]. The menu lists the action once for each, and its job finds the value as `choice` in its payload. An action with an empty list isn't offered; one not named here runs as it always did.
     *
     * @throws InvalidArgumentException for an empty or over-long id, or more than MOST_CHOICES choices of one action
     *
     * @since 1.0.0
     */
    public function __construct(
        public string $id,
        public array $cells,
        public array $unavailable = [],
        /** @since 1.39.0 */
        public array $choices = [],
    ) {
        if ($id === '' || strlen($id) > 64) {
            throw new InvalidArgumentException('A row’s id must be 1 to 64 characters.');
        }

        foreach ($choices as $action => $given) {
            if (count($given) > self::MOST_CHOICES) {
                throw new InvalidArgumentException("A row’s action [{$action}] has at most 10 choices.");
            }
        }
    }
}
