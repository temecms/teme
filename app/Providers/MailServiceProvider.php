<?php

/**
 * The site's email (issue 646): the Settings › Email group and its check, the
 * mailer that sends as it says, who every email comes from, and the status of
 * a site that can't send any.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Mail\EmailCheck;
use App\Domain\Mail\SiteEmail;
use App\Domain\Mail\SiteTransport;
use App\Domain\Settings\SettingsCheck;
use App\Domain\Status\Checks\EmailSetUp;
use App\Domain\Status\StatusChecks;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Teme\Contracts\Settings\SettingsRegistrar;

final class MailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(EmailCheck::class, SettingsCheck::TAG);
        $this->callAfterResolving('mail.manager', fn (MailManager $mail): MailManager => $mail->extend(SiteEmail::MAILER, fn (): SiteTransport => new SiteTransport));
    }

    public function boot(): void
    {
        $this->app->make(SettingsRegistrar::class)->group(SiteEmail::group());
        $this->app->make(StatusChecks::class)->register(EmailSetUp::class);

        // Every email with no sender of its own comes from the site: Laravel gives it the address in config, which this one replaces.
        Event::listen(MessageSending::class, static function (MessageSending $sending): void {
            $from = $sending->message->getFrom()[0] ?? null;

            if ($from === null || $from->getAddress() === config('mail.from.address')) {
                $sending->message->from(app(SiteEmail::class)->from()->mime());
            }
        });
    }
}
