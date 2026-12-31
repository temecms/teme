<?php

/**
 * What Settings › Email shows (issue 646): how the site sends email now and
 * how its last test went, the services to choose from, and what is saved;
 * the password never. Where the server's own settings say how, those are
 * shown instead, to read alone.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail\Queries;

use App\Domain\Mail\EmailCheck;
use App\Domain\Mail\EmailServices;
use App\Domain\Mail\SiteEmail;
use App\Domain\Settings\Queries\SettingsForm;
use App\Domain\Site\SiteDates;
use App\Models\User;
use Carbon\CarbonImmutable;
use RuntimeException;
use Teme\Contracts\Settings\SettingsReader;

final readonly class EmailScreen
{
    public function __construct(private SiteEmail $email, private SettingsForm $form, private SettingsReader $settings) {}

    /**
     * Returns the page's props, with whether a password is kept and never the password.
     *
     * @return array<string, mixed>
     */
    public function data(User $person): array
    {
        $form = $this->form->find(SiteEmail::GROUP) ?? throw new RuntimeException('No settings group [email] is registered.');
        $server = SiteEmail::setByServer();
        $test = $this->email->lastTest();

        return [
            'description' => __($form['group']['description']),
            'values' => $form['values'],
            'held' => $form['secrets']['password']['isSet'],
            'version' => $form['version'],
            'services' => EmailServices::offered(),
            'server' => $server ? $this->server() : null,
            'sends' => $this->email->sends(),
            'through' => $this->email->through(),
            'lastTest' => $test === null ? null : [
                'worked' => $test['worked'],
                'to' => $test['to'],
                'at' => SiteDates::inSite(CarbonImmutable::parse($test['at']))->format('j F Y, H:i'),
            ],
            'me' => $person->email,
            'siteName' => trim($this->settings->string('general', 'site_title')),
            'domain' => EmailCheck::domain(),
        ];
    }

    /**
     * What the server's own settings say, without the password.
     *
     * @return array{mailer: string, host: string, port: string, username: string, name: string, address: string}
     */
    private function server(): array
    {
        $mailer = (string) config('mail.default');
        $config = (array) config("mail.mailers.{$mailer}");
        // One address may hold the whole connection.
        $url = parse_url((string) ($config['url'] ?? ''));
        $url = is_array($url) ? $url : [];
        $smtp = ($config['transport'] ?? null) === 'smtp';
        $from = $this->email->from();

        return [
            'mailer' => $mailer,
            'host' => $smtp ? (string) ($url['host'] ?? $config['host'] ?? '') : '',
            'port' => $smtp ? (string) ($url['port'] ?? $config['port'] ?? '') : '',
            'username' => $smtp ? urldecode((string) ($url['user'] ?? $config['username'] ?? '')) : '',
            'name' => $from->name,
            'address' => $from->address,
        ];
    }
}
