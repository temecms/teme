<?php

/**
 * What a mail server's refusal means for the person who set it up (issue
 * 646): a heading, what to do, and the server's own answer beside them.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail;

use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

final readonly class MailRefusal
{
    /** The longest part of the server's answer that is shown. */
    private const int LONGEST = 500;

    public function __construct(
        public string $title,
        public string $words,
        public string $answer,
    ) {}

    public static function of(Throwable $failure, string $from, int $port): self
    {
        $answer = self::answer($failure);
        $code = $failure->getCode();
        $message = $failure->getMessage();

        return match (true) {
            str_contains($message, 'TLS') => new self(
                __('The mail server didn’t offer an encrypted connection'),
                __('Teme never sends a password over an open one. Try port 587 or 465.'),
                $answer,
            ),
            str_contains($message, 'authenticat') || in_array($code, [530, 534, 535, 538], true) => new self(
                __('The mail server didn’t accept the sign-in'),
                __('Check the username and the password or key. Many services want one made for sending email, not the one you sign in to their website with.'),
                $answer,
            ),
            ! $failure instanceof UnexpectedResponseException => new self(
                __('The mail server couldn’t be reached'),
                $port === 25 ? __('Many servers block port 25. Try 587, or 465.') : __('Check the mail server’s name and the port. If both are right, the company that hosts your site may block them.'),
                $answer,
            ),
            in_array($code, [501, 550, 551, 553, 554], true) => new self(
                __('The mail server won’t send from :address', ['address' => $from]),
                __('Confirm its domain with your email service, or use an address of a domain it already knows.'),
                $answer,
            ),
            default => new self(
                __('The mail server refused the email'),
                __('Its answer is below. Your email service can say what it means.'),
                $answer,
            ),
        };
    }

    /** The server's own words, without what the mail library says around them. */
    private static function answer(Throwable $failure): string
    {
        preg_match_all('/with message "([^"]*)"/', $failure->getMessage(), $said);
        $answer = $said[1] === [] ? $failure->getMessage() : (string) end($said[1]);

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', mb_scrub($answer))), 0, self::LONGEST);
    }
}
