<?php

/**
 * What is recorded against a plugin when it was asked to act and could not:
 * it took too long, or answered with something that isn't an ActionAnswer.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Actions;

use RuntimeException;

final class ActionFailed extends RuntimeException
{
    public static function tookTooLong(string $action, int $milliseconds): self
    {
        return new self("The action {$action} took {$milliseconds} ms.");
    }

    public static function badAnswer(string $action, string $why): self
    {
        return new self("The action {$action} answered wrongly: {$why}");
    }
}
