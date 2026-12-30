<?php

/**
 * The Settings hub: the menu's Settings opens it, it lists every Settings
 * page for the palette, and its own page lists each under its subject
 * (SettingsSubjects). A plugin's settings are on the plugin's own page, under
 * Plugins (issue 1758).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Navigation;

use App\Domain\Mail\SiteEmail;
use App\Domain\Settings\Queries\SettingsNavigation;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Settings\SettingsSubjects;
use App\Models\User;

final readonly class SettingsHub implements NavHub
{
    public function __construct(private SettingsNavigation $settings, private SettingsRegistry $registry) {}

    /**
     * The hub's own address, or null when the person may open no Settings
     * page, so the menu leaves Settings out.
     */
    public function firstHrefFor(User $user): ?string
    {
        return $this->pagesFor($user) === [] ? null : route('settings.index', [], false);
    }

    /**
     * The Settings pages this person may open, in the Settings menu's
     * order, each with its icon. A page has no line of its own.
     *
     * @return list<array{key: string, label: string, icon: string, description: string, href: string}>
     */
    public function pagesFor(User $user): array
    {
        return array_map(fn (array $page): array => [
            'key' => $page['key'],
            'label' => $page['label'],
            'icon' => SettingsSubjects::page($page['key'])['icon'] ?? 'settings',
            'description' => '',
            'href' => $page['href'],
        ], $this->settings->coreFor($user->getKey()));
    }

    /**
     * The hub page's lines for this person, in the subjects' order: key, name,
     * address, icon, line and heading, and how it stands for one that must be
     * set up. Empty when the person may open none.
     *
     * @return list<array{key: string, label: string, href: string, icon: string, line: string, heading: string, state: array{tone: string, words: string}|null}>
     *
     * @since 1.2.0
     */
    public function cardsFor(User $user): array
    {
        $cards = [];

        foreach ($this->settings->coreFor($user->getKey()) as $page) {
            $known = SettingsSubjects::page($page['key']);
            $line = $known === null ? ($this->registry->find($page['key'])->description ?? '') : __($known['line']);

            $cards[] = [
                'key' => $page['key'],
                'label' => $page['label'],
                'href' => $page['href'],
                'icon' => $known['icon'] ?? 'settings',
                'line' => $line,
                'heading' => __($page['heading']),
                'state' => $page['key'] === SiteEmail::GROUP ? $this->email() : null,
            ];
        }

        return $cards;
    }

    /**
     * Whether the site can send email, by its last test when there was one (issue 646).
     *
     * @return array{tone: string, words: string}
     */
    private function email(): array
    {
        $email = app(SiteEmail::class);

        return match (true) {
            ! $email->sends() => ['tone' => 'danger', 'words' => __('Not set up')],
            ($email->lastTest()['worked'] ?? true) === false => ['tone' => 'danger', 'words' => __('The last test failed')],
            default => ['tone' => 'ok', 'words' => __('Set up')],
        };
    }
}
