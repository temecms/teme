<?php

/**
 * Search and social's section "Home page" (issue 2014): what search engines
 * and social sites say of a home page that shows the latest posts, which no
 * item's own box can hold. Every setting is empty at first and falls back:
 * the description to the tagline, the social title and text to the title and
 * the description, the picture to the site's default social image. Each has
 * words per language (TranslatableSettings), and a language with none of its
 * own uses its own tagline and title, never another language's sentence. A
 * page chosen as the home page says all of it in its own box, and these wait.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Languages\PageLanguage;
use App\Domain\Settings\SettingsRepository;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;

final class HomePageWords implements SearchAndSocialSection
{
    public const string DESCRIPTION = 'home_description';

    public const string IMAGE = 'home_social_image';

    public const string SOCIAL_TITLE = 'home_social_title';

    public const string SOCIAL_TEXT = 'home_social_text';

    /** Every setting of the section, each with words per language. */
    public const array KEYS = [self::DESCRIPTION, self::IMAGE, self::SOCIAL_TITLE, self::SOCIAL_TEXT];

    public function order(): int
    {
        return 50;
    }

    public function key(): string
    {
        return 'home-page';
    }

    public function label(): string
    {
        return 'Home page';
    }

    public function settings(): array
    {
        return [
            Setting::textarea(self::DESCRIPTION, 'Description', 'What search results may show under the home page’s title while it shows the latest posts. Empty uses the tagline.', 'next')->maxLength(500),
            Setting::media(self::IMAGE, 'Picture', 'On the card when someone shares the home page while it shows the latest posts. Empty uses the site’s default social image. 1200 × 630 pixels suits most services.', 'next'),
            Setting::text(self::SOCIAL_TITLE, 'Title when shared', 'On the same card. Empty uses the home page’s title.', 'next')->maxLength(200),
            Setting::textarea(self::SOCIAL_TEXT, 'Text when shared', 'On the same card. Empty uses the home page’s description.', 'next')->maxLength(500),
        ];
    }

    /**
     * Words of the page's own language, or null when it has none.
     */
    public static function words(string $key): ?string
    {
        $shown = trim(app(SettingsReader::class)->string(SearchAndSocial::KEY, $key));
        $language = app(PageLanguage::class)->stored();

        // The settings show the default language's in the place of none.
        if ($shown === '' || ($language !== null && ! array_key_exists($key, app(SettingsRepository::class)->translations(SearchAndSocial::KEY)[$language] ?? []))) {
            return null;
        }

        return $shown;
    }

    /**
     * The home page's picture: the language's own, else the default
     * language's, since a picture reads the same in both; null for neither.
     */
    public static function image(): ?string
    {
        $id = app(SettingsReader::class)->string(SearchAndSocial::KEY, self::IMAGE);

        return $id === '' ? null : $id;
    }

    /**
     * The media IDs of the home page's pictures, in every language.
     *
     * @return list<string>
     */
    public static function images(): array
    {
        $images = [self::image(), ...array_column(app(SettingsRepository::class)->translations(SearchAndSocial::KEY), self::IMAGE)];

        return array_values(array_unique(array_filter($images, fn (mixed $id): bool => is_string($id) && $id !== '')));
    }
}
