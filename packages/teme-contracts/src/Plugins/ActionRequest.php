<?php

/**
 * What a plugin is asked to do by another plugin: who asks, which of its
 * actions, with what, and for which person.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Plugins;

/**
 * What a plugin is asked to do by another plugin. Teme has already checked
 * that the action is declared, that the caller may ask for it, that the
 * person may do it and that the payload has the declared shape.
 *
 * @since 1.20.0
 */
final readonly class ActionRequest
{
    /**
     * @param  string  $caller  the asking plugin's code
     * @param  string  $action  the action's name, as the receiver declared it
     * @param  array<string, string|int|bool|list<string>|list<int>>  $payload  the values, as declared
     * @param  string  $personId  the account ID of the person the work is for
     *
     * @since 1.20.0
     */
    public function __construct(
        public string $caller,
        public string $action,
        public array $payload,
        public string $personId,
    ) {}
}
