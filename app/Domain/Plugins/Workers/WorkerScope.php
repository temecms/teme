<?php

/**
 * Where WorkerRules stands in one file while it reads its tokens (issue 946):
 * the class it is in and the method, by lower-case name, with the brace
 * depth each opened at, and a class or method named but not yet opened.
 * One is made for each file and dropped when the file is read.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Workers;

final class WorkerScope
{
    public ?string $pendingClass = null;

    public ?string $class = null;

    public int $classDepth = 0;

    public ?string $pendingMethod = null;

    public ?string $method = null;

    public int $methodDepth = 0;

    /**
     * Whether the token at this depth is directly in the class's body.
     */
    public function inClassBody(int $depth): bool
    {
        return $this->class !== null && $depth === $this->classDepth;
    }

    /**
     * Whether the token stands in a method of $own, the plugin's own class, other than its constructor.
     */
    public function outsideConstructorOf(?string $own): bool
    {
        return $own !== null && $this->class === $own && $this->method !== null && $this->method !== '__construct';
    }
}
