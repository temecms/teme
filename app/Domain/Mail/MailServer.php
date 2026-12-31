<?php

/**
 * The mail server the site sends through (issue 646), and the connection to
 * it: always encrypted, from the first byte on port 465 and with STARTTLS on
 * any other, and never one that waits for minutes.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail;

use SensitiveParameter;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

final readonly class MailServer
{
    /** The port where the connection is encrypted from the start. */
    private const int IMPLICIT_TLS = 465;

    /** How long the server has to answer, in seconds. */
    private const float SECONDS = 15.0;

    public function __construct(
        public string $host,
        public int $port,
        public string $username,
        #[SensitiveParameter]
        private string $password,
    ) {}

    /** Names this server and sign-in without holding them, so a change is noticed. */
    public function fingerprint(): string
    {
        return hash_hmac('sha256', json_encode([$this->host, $this->port, $this->username, $this->password], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function transport(): EsmtpTransport
    {
        $transport = new EsmtpTransport($this->host, $this->port, $this->port === self::IMPLICIT_TLS);
        $transport->setRequireTls(true);
        $transport->setUsername($this->username);
        $transport->setPassword($this->password);
        $domain = config('mail.mailers.smtp.local_domain');

        if (is_string($domain) && $domain !== '') {
            $transport->setLocalDomain($domain);
        }

        $stream = $transport->getStream();

        if ($stream instanceof SocketStream) {
            $stream->setTimeout(self::SECONDS);
        }

        return $transport;
    }
}
