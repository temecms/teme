<?php

/**
 * The sites whose pictures the owner leaves where they are (Settings ›
 * Media, issue 587): a picture an outside tool sends from one of them, or
 * from a site under it, is shown from there and never copied.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

use Teme\Contracts\Settings\SettingsReader;

final readonly class PictureHosts
{
    /** The setting's key in the media group. */
    public const string SETTING = 'picture_hosts';

    public function __construct(private SettingsReader $settings) {}

    /**
     * The hosts, as written one to a line, each without www; an address counts as its host.
     *
     * @return list<string>
     */
    public function all(): array
    {
        $hosts = [];

        foreach (preg_split('/[\s,]+/', $this->settings->string('media', self::SETTING), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            $host = parse_url(str_contains($line, '//') ? $line : '//'.$line, PHP_URL_HOST);

            if (is_string($host) && $host !== '') {
                $hosts[(string) preg_replace('/^www\./', '', strtolower($host))] = true;
            }
        }

        return array_map(strval(...), array_keys($hosts));
    }

    /**
     * The addresses that aren't on one of these hosts.
     *
     * @param  list<string>  $addresses
     *
     * @return list<string>
     */
    public function without(array $addresses): array
    {
        $hosts = $this->all();

        return array_values(array_filter($addresses, function (string $address) use ($hosts): bool {
            $host = strtolower((string) parse_url($address, PHP_URL_HOST));

            return ! array_any($hosts, fn (string $left): bool => $host === $left || str_ends_with($host, '.'.$left));
        }));
    }
}
