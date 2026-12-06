<?php

/**
 * Where WorkerRules stands in one file while it reads its tokens (issue 946):
 * the class or trait it is in and the method, by lower-case name, with the
 * brace depth each opened at, a class or method named but not yet opened,
 * and a closure the constructor makes, which runs after it. One is made for
 * each file and dropped when the file is read.
 *
 * @package Teme
 * @since   1.18.0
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

    /** A closure the constructor makes, named but not yet opened. */
    public bool $pendingClosure = false;

    /** The brace depth that closure's body opened at, 0 outside one. */
    public int $closureDepth = 0;

    /** The token an arrow function the constructor makes ends before, -1 outside one. */
    public int $arrowEnd = -1;

    /**
     * Whether the token at this depth is directly in the class's body.
     */
    public function inClassBody(int $depth): bool
    {
        return $this->class !== null && $depth === $this->classDepth;
    }

    /**
     * Whether the token at $at stands in a class's or trait's method other
     * than its constructor, or in a closure its constructor makes.
     */
    public function outsideConstructor(int $at): bool
    {
        if ($this->class === null || $this->method === null) {
            return false;
        }

        return $this->method !== '__construct' || $this->closureDepth > 0 || $at < $this->arrowEnd;
    }

    /**
     * Whether the token stands in a class's or trait's constructor.
     */
    public function inConstructor(): bool
    {
        return $this->class !== null && $this->method === '__construct';
    }
}
