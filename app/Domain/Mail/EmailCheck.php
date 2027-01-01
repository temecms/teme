<?php

/**
 * What Settings › Email needs before it can send (issue 646): a server's
 * name, a username and a whole address, once a service is chosen.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail;

use App\Domain\Settings\SettingsCheck;

final readonly class EmailCheck implements SettingsCheck
{
    public function group(): string
    {
        return SiteEmail::GROUP;
    }

    public function problems(array $values): array
    {
        $value = fn (string $key): string => is_scalar($values[$key] ?? null) ? trim((string) $values[$key]) : '';

        if ($value('service') === '') {
            return [];
        }

        $problems = [];

        if (preg_match('/^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/D', $value('host')) !== 1) {
            $problems['values.host'] = __('Give the mail server’s name, such as smtp.example.com.');
        }

        if (preg_match('/^[1-9][0-9]{0,4}$/D', $value('port')) !== 1 || (int) $value('port') > 65535) {
            $problems['values.port'] = __('Give a port number, such as 587.');
        }

        if ($value('username') === '') {
            $problems['values.username'] = __('Fill this in.');
        }

        if (filter_var($value('from_address'), FILTER_VALIDATE_EMAIL) === false) {
            $problems['values.from_address'] = __('Give a whole email address, such as hello@:site.', ['site' => self::domain()]);
        }

        return $problems;
    }

    /** The site's own domain, as an email address would have it. */
    public static function domain(): string
    {
        return (string) preg_replace('/^www\./', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }
}
