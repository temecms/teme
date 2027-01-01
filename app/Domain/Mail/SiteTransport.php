<?php

/**
 * The mailer behind Settings › Email (issue 646): it asks at each email how
 * the site sends now, keeps one connection while nothing changes, and writes
 * the email to the log while no service is set up, as a site without one
 * always did.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail;

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

final class SiteTransport implements TransportInterface
{
    private ?EsmtpTransport $open = null;

    private string $of = '';

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $server = app(SiteEmail::class)->server();

        if ($server === null) {
            return Mail::mailer('log')->getSymfonyTransport()->send($message, $envelope);
        }

        if ($this->open === null || $this->of !== $server->fingerprint()) {
            $this->open = $server->transport();
            $this->of = $server->fingerprint();
        }

        return $this->open->send($message, $envelope);
    }

    public function __toString(): string
    {
        return SiteEmail::MAILER;
    }
}
