<?php

/**
 * What Settings › Search and social's "Home page" part draws (issue 2014):
 * the page chosen as the home page, whose own box holds all of it, or, while
 * the home page shows the latest posts, each of the site's languages with
 * its address, its site title and tagline, and its words. It reads only;
 * SaveSearchAndSocial writes.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Seo\Queries;

use App\Domain\Addresses\AddressSettings;
use App\Domain\Cards\CardMedia;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Models\ContentRevision;
use App\Domain\Languages\SiteLanguages;
use App\Domain\Seo\HomePageWords;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Settings\SettingsTranslations;
use App\Models\User;
use Teme\Contracts\Settings\SettingsReader;

final readonly class HomePageScreen
{
    /** The part's settings, the title first: it is a template of "Titles in search results", shown here. */
    public const array KEYS = ['title_home', ...HomePageWords::KEYS];

    public function __construct(
        private SettingsReader $settings,
        private SettingsTranslations $translations,
        private SiteLanguages $languages,
        private CardMedia $media,
    ) {}

    /**
     * The page chosen as the home page, or null; and, while there is none,
     * each language's words, the default language first.
     *
     * @return array{
     *     front: array{title: string, edit: string|null}|null,
     *     languages: list<array{tag: string, name: string, isDefault: bool, address: string, site: string, tagline: string, words: array<string, string>, media: array<string, mixed>|null}>
     * }
     */
    public function data(User $viewer): array
    {
        $front = $this->front($viewer);

        return ['front' => $front, 'languages' => $front === null ? $this->perLanguage() : []];
    }

    /**
     * The page chosen as the home page, or null while it shows the latest posts.
     *
     * @return array{title: string, edit: string|null}|null
     */
    private function front(User $viewer): ?array
    {
        $addresses = AddressSettings::current();
        $page = $addresses->frontShows === AddressSettings::FRONT_PAGE ? Content::query()->find($addresses->frontPageId) : null;

        if ($page === null) {
            return null;
        }

        $title = trim((string) ContentRevision::query()->whereKey($page->working_revision_id)->value('title'));

        return [
            'title' => $title === '' ? __('Untitled') : $title,
            'edit' => $viewer->can('update', $page) ? route('content.edit', $page->id) : null,
        ];
    }

    /**
     * @return list<array{tag: string, name: string, isDefault: bool, address: string, site: string, tagline: string, words: array<string, string>, media: array<string, mixed>|null}>
     */
    private function perLanguage(): array
    {
        $default = $this->languages->defaultTag();
        $rows = [];

        foreach ($this->languages->all() as $tag) {
            $own = $tag === $default;
            $general = $own ? [] : $this->translations->of('general', $tag)['values'];
            $words = $own ? $this->settings->group(SearchAndSocial::KEY) : $this->translations->of(SearchAndSocial::KEY, $tag)['values'];
            $text = fn (string $key): string => is_string($general[$key] ?? null) ? $general[$key] : $this->settings->string('general', $key);

            // compact(): the key is a language's tag, never the taxonomy (NoTypeLiteralsTest).
            $rows[] = compact('tag') + [
                'name' => $this->languages->label($tag),
                'isDefault' => $own,
                'address' => url('/').($own ? '' : '/'.$this->languages->prefix($tag)),
                'site' => $text('site_title'),
                'tagline' => trim($text('tagline')),
                'words' => array_combine(self::KEYS, array_map(fn (string $key): string => is_string($words[$key] ?? null) ? $words[$key] : '', self::KEYS)),
            ];
        }

        $images = $this->media->forIds(array_values(array_filter(array_map(fn (array $row): string => $row['words'][HomePageWords::IMAGE], $rows))));

        return array_map(fn (array $row): array => [...$row, 'media' => $images[$row['words'][HomePageWords::IMAGE]] ?? null], $rows);
    }
}
