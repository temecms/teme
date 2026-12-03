<?php

/**
 * One ask for the host to run a release, as the updater makes it.
 *
 * @package Teme
 * @since   1.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

use Closure;

/**
 * One ask for the host to run a release. It is the first ask of an update, or an ask made again (a deploy the host
 * never listed, or a switch back to the old release). A driver reads what it needs and calls `began()` once, after
 * its own checks and before its first change, so the updater has written down what a later ask will need if it dies
 * midway.
 *
 * @since 1.10.0
 */
final readonly class Start
{
    /**
     * @param  string  $version  the release to run, for example "1.10.0"
     * @param  string  $title  a short line for the host's own deployment list
     * @param  string  $running  the release the host runs as the ask is made, which a refusal puts back
     * @param  bool  $again  whether an earlier ask was made already, so the driver changes only what a repeat needs
     * @param  string|null  $undo  on a switch back, the text the first ask gave `began()` to keep, else null
     * @param  Closure(?string): void|null  $onBegan  the updater's own; a driver calls `began()`, never this
     *
     * @since 1.10.0
     */
    public function __construct(
        public string $version,
        public string $title,
        public string $running,
        public bool $again = false,
        public ?string $undo = null,
        private ?Closure $onBegan = null,
    ) {}

    /**
     * Says the driver's own checks passed and it is about to change something. $undo is any text a switch back will
     * need to put the host as it was, such as a file about to be replaced; null when it needs nothing. Call it once,
     * on a first ask, before the first change.
     *
     * @since 1.10.0
     */
    public function began(?string $undo = null): void
    {
        if ($this->onBegan !== null) {
            ($this->onBegan)($undo);
        }
    }
}
