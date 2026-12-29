<?php

/**
 * GitHub gave no answer about a repository: it has none for this server, has
 * had too many questions, or couldn't be reached. The message is for people.
 *
 * @package Teme
 * @since   4.12.5
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Extensions\Sources;

use RuntimeException;

final class GitHubRefused extends RuntimeException
{
    /**
     * @param  bool  $missing  whether GitHub answered that there is no such public repository, so asking again changes nothing
     * @param  bool  $busy  whether GitHub has had too many questions
     */
    private function __construct(string $message, public readonly bool $missing = false, public readonly bool $busy = false)
    {
        parent::__construct($message);
    }

    /** No public repository is at the address: it is private, moved or gone. */
    public static function missing(string $address): self
    {
        return new self(__('GitHub shows no public repository at :address.', ['address' => $address]), missing: true);
    }

    /**
     * GitHub has had too many questions from this server.
     *
     * @param  int|null  $seconds  how long GitHub says to wait, or null when it doesn't
     */
    public static function busy(?int $seconds = null): self
    {
        $minutes = $seconds === null ? 60 : max(1, (int) ceil($seconds / 60));

        return new self($minutes >= 60
            ? __('GitHub has had too many questions from this server and answers no more for now. Try again in an hour.')
            : trans_choice('GitHub has had too many questions from this server and answers no more for now. Try again in :count minute.|GitHub has had too many questions from this server and answers no more for now. Try again in :count minutes.', $minutes), busy: true);
    }

    /** GitHub couldn't be reached, or answered nothing that can be read. */
    public static function unreachable(): self
    {
        return new self(__('Teme couldn’t reach GitHub. Try again in a few minutes.'));
    }
}
