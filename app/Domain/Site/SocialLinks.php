<?php

/**
 * The site's social links (issue 1345): one list, typed once under Settings ›
 * General, for the theme to draw and for search engines to be told.
 *
 * @package Teme
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Menus\SocialNetwork;
use App\Domain\Site\ViewModels\SocialLink;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;

final class SocialLinks
{
    public const string GROUP = 'general';

    public const string KEY = 'social_links';

    /** The most links a site lists. */
    public const int MOST = 20;

    /** @var array<string, array{name: string, path: string}>|null */
    private ?array $networks = null;

    public function __construct(private readonly SettingsReader $settings) {}

    /** The setting, as Settings › General holds it. */
    public static function setting(): Setting
    {
        return Setting::repeater(self::KEY, 'Social links', 'Where else readers can follow the site. Your theme shows them, and search engines are told the same list.', '3.1.0', [
            Setting::url('url', 'Address', 'The whole address, starting with https://.', '3.1.0')->required(),
            Setting::text('name', 'Name', 'Empty uses the network’s own name.', '3.1.0')->maxLength(60),
        ])->max(self::MOST);
    }

    /**
     * The links in their order.
     *
     * @return list<SocialLink>
     */
    public function all(): array
    {
        $links = [];

        foreach ($this->stored() as $link) {
            $network = SocialNetwork::of($link['url']);
            $known = $network === null ? null : ($this->networks()[$network] ?? null);
            $host = preg_replace('~^www\.~', '', strtolower((string) parse_url($link['url'], PHP_URL_HOST)));
            $links[] = new SocialLink($link['url'], $link['name'] !== '' ? $link['name'] : ($known['name'] ?? (string) $host), $network, $known['path'] ?? $this->networks()['link']['path'] ?? '');
        }

        return $links;
    }

    /**
     * Only the addresses, for search engines.
     *
     * @return list<string>
     */
    public function addresses(): array
    {
        return array_column($this->stored(), 'url');
    }

    /**
     * @return list<array{url: string, name: string}>
     */
    private function stored(): array
    {
        $links = [];
        $stored = $this->settings->get(self::GROUP, self::KEY);

        foreach (is_array($stored) ? $stored : [] as $link) {
            $url = is_array($link) && is_string($link['url'] ?? null) ? trim($link['url']) : '';

            // Checked when saved; checked again, since a theme prints it as a link.
            if (preg_match('~^https?://[^\s]+$~i', $url) === 1) {
                $links[] = ['url' => $url, 'name' => is_string($link['name'] ?? null) ? trim($link['name']) : ''];
            }
        }

        return $links;
    }

    /**
     * @return array<string, array{name: string, path: string}>
     */
    private function networks(): array
    {
        if ($this->networks === null) {
            /** @var array<string, array{name: string, path: string}> $read */
            $read = json_decode((string) file_get_contents(resource_path('data/social-networks.json')), true, flags: JSON_THROW_ON_ERROR);
            $this->networks = $read;
        }

        return $this->networks;
    }
}
