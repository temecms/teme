<?php

/**
 * What a plugin's manifest declares under contributes.pageHeaders
 * (docs/guides/developers/plugins/page-headers.md): up to eight security
 * headers, each taking its value from the plugin's own `select` setting,
 * whose every option is checked against the header's grammar. A bad
 * declaration is refused at enable rather than sent on a page.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Headers;

use Teme\Contracts\Plugins\Capability;

final class DeclaredPageHeaders
{
    /** Most headers a plugin may declare. */
    public const int MOST = 8;

    /**
     * The problems with what a plugin declared under contributes.pageHeaders, or none: each entry names an
     * allowed header once, and a `select` setting the plugin declares whose options are all values of that
     * header; the plugin must ask for pages.headers (checked when the capabilities are given).
     *
     * @param  array<array-key, mixed>  $contributes
     * @param  list<string>|null  $capabilities
     *
     * @return list<string>
     */
    public static function errors(array $contributes, ?array $capabilities): array
    {
        if (! array_key_exists('pageHeaders', $contributes)) {
            return [];
        }

        $headers = $contributes['pageHeaders'];

        if (! is_array($headers) || ! array_is_list($headers)) {
            return [__('pageHeaders must list the plugin’s page headers.')];
        }

        if (count($headers) > self::MOST) {
            return [__('A plugin can declare at most 8 page headers.')];
        }

        if ($headers !== [] && $capabilities !== null && ! in_array(Capability::PagesHeaders->value, $capabilities, true)) {
            return [__('The plugin declares page headers, but it doesn’t ask for :capability.', ['capability' => Capability::PagesHeaders->value])];
        }

        $errors = [];
        $seen = [];
        $selects = self::selects($contributes);

        foreach ($headers as $header) {
            $header = is_array($header) ? $header : [];
            $name = is_string($header['name'] ?? null) ? $header['name'] : '';
            $setting = is_string($header['setting'] ?? null) ? $header['setting'] : '';

            if (! in_array($name, HeaderGrammar::names(), true)) {
                $errors[] = __('A page header’s name must be one of: :names.', ['names' => implode(', ', HeaderGrammar::names())]);

                continue;
            }

            if (in_array($name, $seen, true)) {
                $errors[] = __('Each page header can be declared once.');
            }

            $seen[] = $name;

            if (! isset($selects[$setting])) {
                $errors[] = __('The page header :name takes its value from a select setting the plugin declares.', ['name' => $name]);

                continue;
            }

            foreach (array_keys($selects[$setting]) as $option) {
                if (! HeaderGrammar::valid($name, (string) $option)) {
                    $errors[] = __('The option “:option” of the setting :setting is not a value the header :name can have.', ['option' => (string) $option, 'setting' => $setting, 'name' => $name]);
                }
            }
        }

        return $errors;
    }

    /**
     * The declared headers as header name and the key of the setting it follows, for entries that check.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return list<array{name: string, setting: string}>
     */
    public static function entries(array $contributes): array
    {
        $headers = is_array($contributes['pageHeaders'] ?? null) ? $contributes['pageHeaders'] : [];
        $entries = [];

        foreach ($headers as $header) {
            if (is_array($header) && is_string($header['name'] ?? null) && is_string($header['setting'] ?? null) && in_array($header['name'], HeaderGrammar::names(), true)) {
                $entries[] = ['name' => $header['name'], 'setting' => $header['setting']];
            }
        }

        return array_slice($entries, 0, self::MOST);
    }

    /**
     * The `select` settings the plugin declares, by key, with their options.
     *
     * @param  array<array-key, mixed>  $contributes
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function selects(array $contributes): array
    {
        $found = [];

        foreach (is_array($contributes['settings'] ?? null) ? $contributes['settings'] : [] as $setting) {
            if (is_array($setting) && ($setting['type'] ?? null) === 'select' && is_string($setting['key'] ?? null) && is_array($setting['options'] ?? null)) {
                $found[$setting['key']] = $setting['options'];
            }
        }

        return $found;
    }
}
