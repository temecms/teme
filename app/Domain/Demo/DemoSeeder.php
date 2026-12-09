<?php

/**
 * Fills a site with realistic demo content through Operations: people with pictures, categories and tags, posts
 * with images and headings, pages, comments, menus, the active theme's regions and its settings. It refuses a site
 * that already has content, and a production site, unless told to go on.
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Demo;

use App\Domain\Contents\Models\Content;
use App\Domain\Design\Operations\ActivateTheme;
use App\Domain\Design\Operations\Input\ActivateThemeInput;
use App\Domain\Media\Models\Media;
use App\Domain\Regions\RegionDeclarations;
use App\Domain\Themes\ActiveTheme;
use App\Domain\Themes\Theme;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Types\CoreTypes;
use App\Domain\Users\Operations\AcceptInvitation;
use App\Domain\Users\Operations\Input\AcceptInvitationInput;
use App\Domain\Users\Operations\Input\InviteUserInput;
use App\Domain\Users\Operations\Input\SetPictureInput;
use App\Domain\Users\Operations\Input\UpdateProfileInput;
use App\Domain\Users\Operations\InviteUser;
use App\Domain\Users\Operations\SetPicture;
use App\Domain\Users\Operations\UpdateProfile;
use App\Domain\Users\Roles;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Support\Str;
use RuntimeException;

final class DemoSeeder
{
    /** The sizes, each with how many of everything it makes. */
    private const array SIZES = [
        'small' => ['writers' => 3, 'sections' => 4, 'labels' => 8, 'articles' => 12, 'static' => 3, 'pictures' => 6, 'commented' => 4],
        'large' => ['writers' => 8, 'sections' => 6, 'labels' => 20, 'articles' => 60, 'static' => 6, 'pictures' => 12, 'commented' => 25],
    ];

    public function __construct(
        private readonly ThemeRegistry $themes,
        private readonly ActiveTheme $active,
        private readonly RegionDeclarations $regions,
    ) {}

    /**
     * Returns why the site can't be filled with demo content, or null when it can: it is in production, it has
     * content, or it has no administrator to write as. $force goes on past the first two.
     */
    public function refusal(bool $force, bool $production): ?string
    {
        if ($production && ! $force) {
            return __('This site is in production. Demo content is for a site nobody reads yet; run it again with --force to go on.');
        }

        if (! $force && Content::query()->where('type', '!=', CoreTypes::REGION)->exists()) {
            return __('This site already has content. Run it again with --force to add the demo content to it.');
        }

        if ($this->administrator() === null) {
            return __('This site has no administrator yet. Set the site up first.');
        }

        return null;
    }

    /**
     * Fills the site and returns what it made, by name: people, categories, tags, posts, pages, comments, menus,
     * regions. The theme is activated when it is not the active one.
     *
     * @return array<string, int>
     */
    public function seed(string $size, ?string $themeCode = null): array
    {
        $plan = self::SIZES[$size] ?? throw new RuntimeException(__('The size is small or large.'));
        $administrator = $this->administrator() ?? throw new RuntimeException(__('This site has no administrator yet. Set the site up first.'));
        $theme = $this->theme($themeCode);
        $admin = (string) $administrator->id;
        $site = new SiteBuilder($admin);

        $verifier = app(UncompromisedVerifier::class);
        app()->instance(UncompromisedVerifier::class, new NeverBreached);

        try {
            if ($theme->code !== $this->active->chosen()) {
                app(ActivateTheme::class)->execute(new ActivateThemeInput($theme->code, $admin));
                $this->active->forget();
            }

            $people = $this->people($plan['writers'], $admin);
            $categories = $this->categories($plan['sections'], $site);
            $tags = DemoContent::tags($plan['labels']);
            $pictures = $this->pictures($plan['pictures'], $site);
            $posts = $this->posts($plan, $site, $people, array_keys($categories), $categories, $tags, $pictures);
            $pages = $this->pages($plan['static'], $site);
            $comments = $this->comments($plan['commented'], $posts, $people, $site);
            $menus = $this->menus($theme, $site, $pages, array_values($categories));
            $regions = $this->fillRegions($theme, $site, $posts);
        } finally {
            app()->instance(UncompromisedVerifier::class, $verifier);
        }

        return [__('People') => count($people), __('Categories') => count($categories), __('Tags') => count($tags), __('Posts') => count($posts), __('Pages') => count($pages), __('Comments') => $comments, __('Menus') => $menus, __('Regions') => $regions];
    }

    /**
     * The first administrator, who every write is made as, or null when there is none.
     */
    private function administrator(): ?User
    {
        return User::role(Roles::ADMINISTRATOR)->orderBy('id')->first();
    }

    /**
     * The theme to show: the one named, or the active one, which must be usable.
     */
    private function theme(?string $code): Theme
    {
        $theme = $this->themes->find($code ?? $this->active->chosen());

        if ($theme === null || ! $theme->usable()) {
            throw new RuntimeException(__('There is no usable theme called “:code” to show the demo content with.', ['code' => $code ?? $this->active->chosen()]));
        }

        return $theme;
    }

    /**
     * Makes the people, as editors who have written their bio and have a picture, through InviteUser,
     * AcceptInvitation, UpdateProfile and SetPicture, and returns their account IDs.
     *
     * @return list<string>
     */
    private function people(int $count, string $admin): array
    {
        $made = [];
        $tag = Str::lower(Str::random(6));

        foreach (DemoContent::people($count) as $number => $person) {
            $email = Str::slug($person['name']).'.'.$tag.'@example.com';
            $password = Str::random(40);

            /** @var array{userId: int, token: string} $invited */
            $invited = app(InviteUser::class)->execute(new InviteUserInput($person['name'], $email, 'editor', $admin, deliver: false));
            app(AcceptInvitation::class)->execute(new AcceptInvitationInput($email, $invited['token'], $password, $password));

            $id = (string) $invited['userId'];
            app(UpdateProfile::class)->execute(new UpdateProfileInput($id, $person['name'], $email, $id, bio: $person['bio']));

            $picture = (new SiteBuilder($admin))->picture($person['name'].'.jpg', $number + 40, DemoPictures::file($number + 40, 600, 600));
            app(SetPicture::class)->execute(new SetPictureInput($id, $picture->id, $id));

            $made[] = $id;
        }

        return $made;
    }

    /**
     * Makes the categories, each with its children, and returns them: top-level name => its ID. The children are
     * made too, and kept in the site.
     *
     * @return array<string, string>
     */
    private function categories(int $count, SiteBuilder $site): array
    {
        $made = [];

        foreach (DemoContent::categories($count) as $name => $children) {
            $made[$name] = $site->term(CoreTypes::CATEGORY, $name, null, 'Everything we have published about '.Str::lower($name).'.');

            foreach ($children as $child) {
                $site->term(CoreTypes::CATEGORY, $child, $made[$name]);
            }
        }

        return $made;
    }

    /**
     * Makes the pictures the posts share, and returns them.
     *
     * @return list<Media>
     */
    private function pictures(int $count, SiteBuilder $site): array
    {
        $made = [];

        for ($number = 0; $number < $count; $number++) {
            $made[] = $site->picture('Demo picture '.($number + 1).'.jpg', $number);
        }

        return $made;
    }

    /**
     * Writes and publishes the posts, newest last written first, spread over the last eighteen months, and returns
     * them in the order they were written: the first two are pinned.
     *
     * @param  array<string, int>  $plan
     * @param  list<string>  $people
     * @param  list<string>  $categoryNames
     * @param  array<string, string>  $categories
     * @param  list<string>  $tags
     * @param  list<Media>  $pictures
     *
     * @return list<Content>
     */
    private function posts(array $plan, SiteBuilder $site, array $people, array $categoryNames, array $categories, array $tags, array $pictures): array
    {
        $authors = $people;
        $span = max(1, $plan['articles']);
        $posts = [];

        for ($index = 0; $index < $plan['articles']; $index++) {
            $options = [
                'by' => $authors[$index % count($authors)],
                'body' => DemoContent::paragraphs($index),
                'headings' => $index % 4 === 3 ? [] : DemoContent::headings($index),
                'image' => $index % 5 === 4 ? null : $pictures[$index % count($pictures)],
                'excerpt' => DemoContent::excerpt($index),
                'sticky' => $index < 2,
                'at' => CarbonImmutable::now()->subMonths(18)->addDays((int) round(540 * ($index + 1) / ($span + 1)))->toDateTimeString(),
            ];
            // Set by key, not named in the literal: the type words belong to CoreTypes (tests/Architecture/NoTypeLiteralsTest).
            $options[CoreTypes::CATEGORY] = $categoryNames[$index % count($categoryNames)];
            $options['tags'] = [$tags[$index % count($tags)], $tags[($index * 3 + 1) % count($tags)]];

            $posts[] = $site->article(DemoContent::title($index), CoreTypes::POST, $options);
        }

        return $posts;
    }

    /**
     * Writes and publishes the pages, and returns them.
     *
     * @return list<Content>
     */
    private function pages(int $count, SiteBuilder $site): array
    {
        $pages = [];

        foreach (DemoContent::pages($count) as $title => $body) {
            $pages[] = $site->article($title, CoreTypes::PAGE, ['body' => $body]);
        }

        return $pages;
    }

    /**
     * Comments on the first posts: readers, a reply to the first and, from an editor, an answer. Returns how many.
     *
     * @param  list<Content>  $posts
     * @param  list<string>  $people
     */
    private function comments(int $commented, array $posts, array $people, SiteBuilder $site): int
    {
        $count = 0;
        $editors = $people;

        foreach (array_slice($posts, 0, $commented) as $index => $post) {
            $first = $site->comment($post, DemoContent::comment($index), 'Reader '.($index + 1));
            $site->comment($post, DemoContent::comment($index + 3), 'Another reader', $first->id);
            $site->comment($post, 'Thank you, both of you. Glad it was useful.', accountId: $editors[$index % count($editors)], parentId: $first->id);
            $count += 3;
        }

        return $count;
    }

    /**
     * Makes a menu for each of the theme's menu places: the first holds home, the pages and the categories, the
     * others the pages. Returns how many.
     *
     * @param  list<Content>  $pages
     * @param  list<string>  $categoryIds
     */
    private function menus(Theme $theme, SiteBuilder $site, array $pages, array $categoryIds): int
    {
        $count = 0;

        foreach (array_keys($theme->manifest?->navigations() ?? []) as $number => $slot) {
            $label = $theme->manifest?->navigations()[$slot] ?? $slot;
            $items = $number === 0
                ? [['kind' => 'home'], ...array_map(fn (string $id): array => ['kind' => 'term', 'target_id' => $id], array_slice($categoryIds, 0, 4)), ...array_map(fn (Content $page): array => ['kind' => 'content', 'target_id' => $page->id], array_slice($pages, 0, 1))]
                : array_map(fn (Content $page): array => ['kind' => 'content', 'target_id' => $page->id], $pages);

            $site->menu($theme->code, $slot, $label, $items);
            $count++;
        }

        return $count;
    }

    /**
     * Fills the theme's regions and applies the settings its own `demo/demo.json` names, then returns how many
     * regions it filled. A region the file doesn't name gets a featured-posts card, or a callout, when it takes one.
     *
     * @param  list<Content>  $posts
     */
    private function fillRegions(Theme $theme, SiteBuilder $site, array $posts): int
    {
        $demo = $this->themeDemo($theme);

        if ($demo['settings'] !== []) {
            $site->themeSettings($theme->code, $demo['settings']);
        }

        $filled = 0;
        $ids = array_map(fn (Content $post): string => $post->id, $posts);

        foreach ($this->regions->for($theme) as $slug => $declared) {
            $cards = $demo['regions'][$slug] ?? $this->defaultCards($declared['cards'], $ids);

            if ($cards === []) {
                continue;
            }

            $site->fillRegion($theme->code, $slug, array_slice(self::resolve($cards, $ids), 0, $declared['max']));
            $filled++;
        }

        return $filled;
    }

    /**
     * What the theme's `demo/demo.json` holds: `settings` (key => value) and `regions` (a region's slug => its card
     * nodes, whose strings may say `@post:3` for the third post's ID). Both are empty when the theme ships none.
     *
     * @return array{settings: array<string, mixed>, regions: array<string, list<array<string, mixed>>>}
     */
    private function themeDemo(Theme $theme): array
    {
        $path = $theme->path.'/demo/demo.json';
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        $data = is_array($data) ? $data : [];

        return [
            'settings' => is_array($data['settings'] ?? null) ? $data['settings'] : [],
            'regions' => is_array($data['regions'] ?? null) ? $data['regions'] : [],
        ];
    }

    /**
     * The card a region with no demo data gets, when it takes one core can fill alone.
     *
     * @param  '*'|list<string>  $allowed
     * @param  list<string>  $postIds
     *
     * @return list<array<string, mixed>>
     */
    private function defaultCards(string|array $allowed, array $postIds): array
    {
        if ($allowed === RegionDeclarations::EVERY || in_array('featured-posts', $allowed, true)) {
            return [['type' => 'featured-posts', 'attrs' => ['heading' => 'More to read', 'source' => 'chosen', 'items' => array_slice($postIds, 0, 3), 'type' => CoreTypes::POST, 'termId' => null, 'count' => 3, 'images' => true]]];
        }

        return in_array('callout', $allowed, true) ? [['type' => 'callout', 'attrs' => ['tone' => 'tip', 'text' => 'This is demo content. Replace it with your own.']]] : [];
    }

    /**
     * The cards with each `@post:N` (a post's place, from 1) turned into that post's ID, in every string.
     *
     * @param  array<mixed>  $value
     * @param  list<string>  $postIds
     *
     * @return array<mixed>
     */
    private static function resolve(array $value, array $postIds): array
    {
        return array_map(function (mixed $item) use ($postIds): mixed {
            if (is_array($item)) {
                return self::resolve($item, $postIds);
            }

            return is_string($item) && preg_match('/^@post:(\d+)$/', $item, $found) === 1 ? ($postIds[(int) $found[1] - 1] ?? $item) : $item;
        }, $value);
    }
}
