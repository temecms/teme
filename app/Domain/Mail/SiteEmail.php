<?php

/**
 * How this site sends email (issue 646): through what the server's own
 * settings name (`MAIL_…`), which come first, else through the service set up
 * in Settings › Email. Read afresh each time, so a worker sends the new way
 * from its next email.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsGroup;
use Teme\Contracts\Settings\SettingsReader;

final readonly class SiteEmail
{
    public const string GROUP = 'email';

    public const string ABILITY = 'settings.email.manage';

    /** The mailer that sends as Settings › Email says; config/mail.php names it when the server names none. */
    public const string MAILER = 'site';

    /** Where the last test's outcome is kept. */
    private const string LAST_TEST = 'teme.email.last-test';

    public function __construct(private SettingsReader $settings, private SecretReader $secrets) {}

    public static function group(): SettingsGroup
    {
        return new SettingsGroup(
            key: self::GROUP,
            label: 'Email',
            description: 'How the site sends email, and who it comes from.',
            section: 'site',
            ability: self::ABILITY,
            settings: [
                Setting::select('service', 'Your email service', 'The company that delivers the email.', '5.0.0', ['' => 'Choose one', ...array_map(fn (array $service): string => $service['name'], EmailServices::KNOWN), EmailServices::OTHER => 'Another service'])->default(''),
                Setting::text('host', 'Mail server', 'Your service calls it the SMTP server or host.', '5.0.0')->maxLength(253),
                Setting::number('port', 'Port', 'Usually 587 or 465. The connection is always encrypted.', '5.0.0')->default(587)->min(1)->max(65535),
                Setting::text('username', 'Username', 'From your account with the service, under SMTP.', '5.0.0')->maxLength(255),
                Setting::secret('password', 'Password', 'Kept encrypted, and never shown again.', '5.0.0'),
                Setting::text('from_name', 'Name', 'Your site’s name, unless you change it.', '5.0.0')->maxLength(120),
                Setting::email('from_address', 'Email address', 'An address of your own site. Your email service asks you to confirm the domain once.', '5.0.0'),
            ],
            since: '5.0.0',
            // Whoever changes it can have password resets sent through a server of their own.
            sensitive: true,
        );
    }

    /** Whether the server's own settings say how email is sent, so nothing here does. */
    public static function setByServer(): bool
    {
        return config('mail.default') !== self::MAILER;
    }

    /** The server set up in Settings › Email, or null when none is. */
    public function server(): ?MailServer
    {
        $host = $this->settings->string(self::GROUP, 'host');
        $password = $this->settings->string(self::GROUP, 'service') === '' || $host === '' ? null : $this->secrets->secret(self::GROUP, 'password');

        return $password === null || $password === '' ? null : new MailServer($host, $this->settings->int(self::GROUP, 'port'), $this->settings->string(self::GROUP, 'username'), $password);
    }

    /** Whether an email leaves this server at all; the log and memory keep it to themselves. */
    public function sends(): bool
    {
        return self::setByServer() ? ! in_array(config('mail.default'), ['array', 'log'], true) : $this->server() !== null;
    }

    /** What the email goes through, by the name people know it by. */
    public function through(): string
    {
        return self::setByServer()
            ? (string) config('mail.default')
            : EmailServices::name($this->settings->string(self::GROUP, 'service'), $this->settings->string(self::GROUP, 'host'));
    }

    /** Who an email comes from. The name is the site's own unless one was given (issue 174). */
    public function from(): Sender
    {
        [$address, $name] = self::setByServer()
            ? [(string) config('mail.from.address'), (string) config('mail.from.name')]
            : [$this->settings->string(self::GROUP, 'from_address'), $this->settings->string(self::GROUP, 'from_name')];

        return new Sender($address === '' ? (string) config('mail.from.address') : $address, trim($name) === '' ? trim($this->settings->string('general', 'site_title')) : trim($name));
    }

    /** Keeps how a test went, and of what: a server (null for the one the server's own settings name) and a sender, saved or not. */
    public function rememberTest(bool $worked, string $to, ?MailServer $server, Sender $from): void
    {
        Cache::forever(self::LAST_TEST, ['worked' => $worked, 'to' => $to, 'at' => CarbonImmutable::now()->toIso8601String(), 'of' => self::stamp($server, $from)]);
    }

    /**
     * How the last test went, or null when it was of anything but what the site sends with now.
     *
     * @return array{worked: bool, to: string, at: string}|null
     */
    public function lastTest(): ?array
    {
        $last = Cache::get(self::LAST_TEST);

        return is_array($last) && ($last['of'] ?? null) === self::stamp(self::setByServer() ? null : $this->server(), $this->from())
            ? ['worked' => (bool) $last['worked'], 'to' => (string) $last['to'], 'at' => (string) $last['at']]
            : null;
    }

    private static function stamp(?MailServer $server, Sender $from): string
    {
        return ($server?->fingerprint() ?? '').'|'.$from->address;
    }
}
