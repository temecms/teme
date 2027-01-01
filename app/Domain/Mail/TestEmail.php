<?php

/**
 * Sends a test to the person's own address with what is on Settings › Email,
 * saved or not, and says how it went in plain words (issue 646). It changes
 * nothing, so it is no Operation and holds no transaction while it waits for
 * the mail server; how it went is kept for the page.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Domain\Mail\Operations\Concerns\ReadsEmailSettings;
use App\Domain\Mail\Operations\Input\EmailSettingsInput;
use App\Domain\Site\SiteCopy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Email;
use Teme\Contracts\Settings\SettingsReader;
use Throwable;

final readonly class TestEmail
{
    use ReadsEmailSettings;

    public function __construct(private SiteEmail $email, private SettingsReader $settings) {}

    /**
     * @return array{ok: bool, title: string, words: string, answer: string|null}
     *
     * @throws AuthorizationException
     * @throws ValidationException when something it needs isn't filled in
     */
    public function send(EmailSettingsInput $input): array
    {
        $to = $this->person($input)->email;

        if (SiteCopy::holdsOutbound()) {
            return self::refused(__('This is a copy of the site, so it sends no email'), __('Try it on the real site, or once this copy becomes it.'));
        }

        $site = trim($this->settings->string('general', 'site_title'));

        if (SiteEmail::setByServer()) {
            if (! $this->email->sends()) {
                return self::refused(__('The server’s settings keep every email here'), __('MAIL_MAILER is :mailer, which sends nothing. Take it out to set the email up on this page.', ['mailer' => (string) config('mail.default')]));
            }

            $server = null;
            $transport = Mail::mailer()->getSymfonyTransport();
            $from = $this->email->from();
            $port = (int) config('mail.mailers.'.config('mail.default').'.port');
        } else {
            $this->refuseMissing($input);
            $server = new MailServer($input->value('host'), (int) $input->value('port'), $input->value('username'), (string) $this->password($input));
            $transport = $server->transport();
            $name = $input->value('from_name');
            $from = new Sender($input->value('from_address'), $name === '' ? $site : $name);
            $port = $server->port;
        }

        try {
            $transport->send((new Email)
                ->from($from->mime())
                ->to($to)
                ->subject(__('A test from :site', ['site' => $site]))
                ->text(__('This is a test from :site. If you can read it, the site can send email.', ['site' => $site])."\n\n".config('app.url')));
        } catch (Throwable $failure) {
            $this->email->rememberTest(false, $to, $server, $from);
            $refusal = MailRefusal::of($failure, $from->address, $port);

            return self::refused($refusal->title, $refusal->words, $refusal->answer);
        }

        $this->email->rememberTest(true, $to, $server, $from);

        return ['ok' => true, 'title' => __('The mail server took it'), 'words' => __('Look for “A test from :site” at :address. If it isn’t there in a few minutes, look in the spam folder.', ['site' => $site, 'address' => $to]), 'answer' => null];
    }

    /**
     * @throws ValidationException
     */
    private function refuseMissing(EmailSettingsInput $input): void
    {
        $problems = $input->value('service') === '' ? ['values.service' => __('Choose your email service first.')] : $this->missing($input);

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * @return array{ok: false, title: string, words: string, answer: string|null}
     */
    private static function refused(string $title, string $words, ?string $answer = null): array
    {
        return ['ok' => false, 'title' => $title, 'words' => $words, 'answer' => $answer];
    }
}
