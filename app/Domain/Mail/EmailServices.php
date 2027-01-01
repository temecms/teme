<?php

/**
 * The email services Settings › Email knows (issue 646): each one's mail
 * server and port, as the service documents them, and what it calls the two
 * things it asks for. Any other service is filled in by hand.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail;

final class EmailServices
{
    public const string OTHER = 'other';

    /** A service made for the emails a site sends by itself. */
    public const string SENDING = 'sending';

    /** A person's own mailbox, which limits how many it sends. */
    public const string MAILBOX = 'mailbox';

    /**
     * Key => name, kind, server and port; `username` when it is the same for everyone.
     *
     * @var array<string, array{name: string, kind: string, host: string, port: int, username?: string}>
     */
    public const array KNOWN = [
        'brevo' => ['name' => 'Brevo', 'kind' => self::SENDING, 'host' => 'smtp-relay.brevo.com', 'port' => 587],
        'mailgun' => ['name' => 'Mailgun', 'kind' => self::SENDING, 'host' => 'smtp.mailgun.org', 'port' => 587],
        'postmark' => ['name' => 'Postmark', 'kind' => self::SENDING, 'host' => 'smtp.postmarkapp.com', 'port' => 587],
        'sendgrid' => ['name' => 'SendGrid', 'kind' => self::SENDING, 'host' => 'smtp.sendgrid.net', 'port' => 587, 'username' => 'apikey'],
        'zeptomail' => ['name' => 'ZeptoMail by Zoho', 'kind' => self::SENDING, 'host' => 'smtp.zeptomail.com', 'port' => 587, 'username' => 'emailapikey'],
        'google' => ['name' => 'Google Workspace or Gmail', 'kind' => self::MAILBOX, 'host' => 'smtp.gmail.com', 'port' => 465],
        'zoho' => ['name' => 'Zoho Mail', 'kind' => self::MAILBOX, 'host' => 'smtppro.zoho.com', 'port' => 465],
    ];

    /** The name people know the service by; the server's own for one Teme doesn't know. */
    public static function name(string $service, string $host): string
    {
        return self::KNOWN[$service]['name'] ?? $host;
    }

    /**
     * Each service as the page offers it, with its own words for the username and the password.
     *
     * @return list<array{key: string, name: string, kind: string, host: string, port: int, username: string|null, usernameLabel: string, passwordLabel: string}>
     */
    public static function offered(): array
    {
        $words = [
            'brevo' => [__('SMTP login'), __('SMTP key')],
            'mailgun' => [__('SMTP username'), __('SMTP password')],
            'postmark' => [__('Server API token'), __('Server API token, again')],
            'sendgrid' => [__('Username, always “:name”', ['name' => 'apikey']), __('API key')],
            'zeptomail' => [__('Username, always “:name”', ['name' => 'emailapikey']), __('Send Mail token')],
            'google' => [__('Email address'), __('App password')],
            'zoho' => [__('Email address'), __('Password or app password')],
        ];
        $offered = [];

        foreach (self::KNOWN as $key => $service) {
            $offered[] = [
                'key' => $key,
                'name' => $service['name'],
                'kind' => $service['kind'],
                'host' => $service['host'],
                'port' => $service['port'],
                'username' => $service['username'] ?? null,
                'usernameLabel' => $words[$key][0],
                'passwordLabel' => $words[$key][1],
            ];
        }

        return [...$offered, ['key' => self::OTHER, 'name' => __('Another service'), 'kind' => self::OTHER, 'host' => '', 'port' => 587, 'username' => null, 'usernameLabel' => __('Username'), 'passwordLabel' => __('Password')]];
    }
}
