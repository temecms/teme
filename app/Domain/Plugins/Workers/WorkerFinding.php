<?php

/**
 * One place where a plugin's or theme's code breaks a worker-safety rule
 * (issue 946; docs/guides/developers/plugins/worker-safety.md): the file,
 * by its path inside the package, the line, the rule's number in the guide,
 * and one plain sentence saying what was found.
 *
 * @package Teme
 * @since   1.18.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Workers;

final readonly class WorkerFinding
{
    /** No static properties, and no static variables in functions. */
    public const int STATICS = 1;

    /** No globals, and no writing the process's environment. */
    public const int GLOBALS = 2;

    /** The plugin object holds only what Teme handed its constructor. */
    public const int CONSTRUCTOR_ONLY = 3;

    /** No changing Laravel's shared state. */
    public const int FRAMEWORK = 5;

    /** No changing PHP's process settings, and never exit or die. */
    public const int PROCESS = 6;

    /**
     * @param  string  $file  the file's path inside the plugin or theme, with forward slashes
     * @param  int  $line  the line it was found on
     * @param  int  $rule  the rule's number in the guide, one of the constants above
     * @param  string  $sentence  what was found, in one plain sentence
     * @param  string|null  $owner  for rule 3, the class or trait whose property is written, by lower-case full name
     */
    public function __construct(
        public string $file,
        public int $line,
        public int $rule,
        public string $sentence,
        public ?string $owner = null,
    ) {}
}
