<?php

/**
 * Who publishes the site, as structured data (I-708, I-725): the
 * organization, local business or person the site represents, its logo
 * (the site's own from Settings › Design when it has none) and the organization that owns it, and the reference every page's
 * WebSite and every article give as their publisher. Nothing for nobody in
 * particular, or for a person whose account is gone (I-878). Resolved once
 * a page, for its view model, as PageHead resolves the head's values.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\StructuredData;

use App\Domain\Addresses\Addresses;
use App\Domain\Cache\PageTags;
use App\Domain\Cache\RenderRecord;
use App\Domain\Media\Queries\SiteLogoUse;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Site\Document\JsonLdNode;
use App\Domain\Site\SiteLanguage;
use App\Domain\Site\SocialLinks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Settings\SettingsReader;
use Teme\Contracts\StructuredData\NodeIds;

final class PublisherNodes
{
    private const array NONE = ['reference' => null, 'nodes' => [], 'siteAlternateName' => null];

    /** The view model whose publisher is kept, compared by identity. */
    private ?object $model = null;

    /** @var array{reference: array{'@id': string}|null, nodes: list<JsonLdNode>, siteAlternateName: string|null}|null */
    private ?array $resolved = null;

    public function __construct(
        private readonly SettingsReader $settings,
        private readonly ImageObjects $images,
        private readonly SiteLanguage $language,
    ) {}

    /**
     * The publisher for the page drawing this view model: the reference to
     * give as `publisher`, the nodes to add to the graph, and the site's
     * other name for its WebSite; null, none and null for nobody.
     *
     * @return array{reference: array{'@id': string}|null, nodes: list<JsonLdNode>, siteAlternateName: string|null}
     */
    public function for(?object $model): array
    {
        if ($model !== null && $model === $this->model && $this->resolved !== null) {
            return $this->resolved;
        }

        $this->resolved = $this->resolve();
        $this->model = $model;

        return $this->resolved;
    }

    /**
     * @return array{reference: array{'@id': string}|null, nodes: list<JsonLdNode>, siteAlternateName: string|null}
     */
    private function resolve(): array
    {
        $values = $this->settings->group(SearchAndSocial::KEY);
        $kind = self::text($values[WhoPublishes::KIND] ?? null);

        return match (true) {
            $kind === PublisherKinds::PERSON => $this->person($values) ?? self::NONE,
            PublisherKinds::isOrganization($kind) => $this->organization($kind, $values),
            default => self::NONE,
        };
    }

    /**
     * An organization or a local business at {home}#organization, its kind
     * its @type, with its logo and its owner as nodes of their own.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array{reference: array{'@id': string}, nodes: list<JsonLdNode>, siteAlternateName: string|null}
     */
    private function organization(string $kind, array $values): array
    {
        $home = GraphAddresses::home();
        $id = $home.NodeIds::ORGANIZATION;
        $siteTitle = $this->settings->string('general', 'site_title');
        $own = self::text($values[WhoPublishes::NAME] ?? null);
        $name = $own !== '' ? $own : $siteTitle;
        $other = self::text($values[WhoPublishes::OTHER_NAME] ?? null);
        $ownLogo = self::text($values[WhoPublishes::LOGO] ?? null);
        $logo = $ownLogo !== '' ? $this->logo($ownLogo) : $this->siteLogo();
        $owner = self::owner($values);

        $properties = [
            '@id' => $id,
            '@type' => $kind,
            'name' => $name,
            'alternateName' => $other,
            'url' => $home,
            'logo' => $logo === null ? null : ['@id' => $logo->id()],
            'sameAs' => self::profiles($values),
            'parentOrganization' => $owner === null ? null : ['@id' => $owner->id()],
        ];

        $nodes = [new JsonLdNode(PublisherKinds::isBusiness($kind) ? [...$properties, ...self::business($values)] : $properties)];

        foreach ([$logo, $owner] as $node) {
            if ($node !== null) {
                $nodes[] = $node;
            }
        }

        return [
            'reference' => ['@id' => $id],
            'nodes' => $nodes,
            // Also the site's other name while the organization goes by the site's own (I-708).
            'siteAlternateName' => $name === $siteTitle && $other !== '' ? $other : null,
        ];
    }

    /**
     * The logo at {home}#logo (I-875), or null with none or once its image
     * is gone; the page records the image's tag either way.
     */
    private function logo(mixed $mediaId): ?JsonLdNode
    {
        $image = is_string($mediaId) && $mediaId !== '' ? $this->images->for($mediaId) : null;

        return $image === null ? null : new JsonLdNode(['@id' => GraphAddresses::home().NodeIds::LOGO, ...$image['object'], 'inLanguage' => $this->language->tag()]);
    }

    /**
     * The site's logo from Settings › Design, for an organization with no
     * logo of its own (issue 22): only a live image at least
     * WhoPublishes::LOGO_SMALLEST pixels each way, as its own logo must be.
     */
    private function siteLogo(): ?JsonLdNode
    {
        $id = $this->settings->string(SiteLogoUse::GROUP, SiteLogoUse::KEY);

        if ($id === '') {
            return null;
        }

        $size = DB::table('media')->where('id', $id)->where('kind', 'image')->whereNull('deleted_at')->first(['width', 'height']);

        if ($size === null || (int) $size->width < WhoPublishes::LOGO_SMALLEST || (int) $size->height < WhoPublishes::LOGO_SMALLEST) {
            // Its tag still, so a bigger file in its place refreshes the page.
            app(RenderRecord::class)->tag(PageTags::media($id));

            return null;
        }

        return $this->logo($id);
    }

    /**
     * The organization that owns it, at {its website}#organization, the
     *
     * @id its own site would give itself (I-725): the website without its
     * query or fragment, ending in a slash. Null without a name and a
     * website.
     *
     * @param  array<string, mixed>  $values
     */
    private static function owner(array $values): ?JsonLdNode
    {
        $name = self::text($values[WhoPublishes::OWNER_NAME] ?? null);
        $website = (string) preg_replace('/[?#].*$/s', '', self::text($values[WhoPublishes::OWNER_URL] ?? null));

        if ($name === '' || preg_match(WhoPublishes::WEBSITE, $website) !== 1) {
            return null;
        }

        $home = str_ends_with($website, '/') ? $website : $website.'/';

        return new JsonLdNode([
            '@id' => $home.NodeIds::ORGANIZATION,
            '@type' => 'Organization',
            'name' => $name,
            'url' => $home,
            'sameAs' => self::addresses($values[WhoPublishes::OWNER_PROFILES] ?? null),
        ]);
    }

    /**
     * A local business's own properties (I-708): its address, its phone,
     * its place, its price range and its week.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array<string, mixed>
     */
    private static function business(array $values): array
    {
        $address = array_filter([
            'streetAddress' => self::text($values[WhoPublishes::STREET] ?? null),
            'addressLocality' => self::text($values[WhoPublishes::LOCALITY] ?? null),
            'addressRegion' => self::text($values[WhoPublishes::REGION] ?? null),
            'postalCode' => self::text($values[WhoPublishes::POSTCODE] ?? null),
            'addressCountry' => mb_strtoupper(self::text($values[WhoPublishes::COUNTRY] ?? null)),
        ], fn (string $part): bool => $part !== '');
        $latitude = self::text($values[WhoPublishes::LATITUDE] ?? null);
        $longitude = self::text($values[WhoPublishes::LONGITUDE] ?? null);

        return [
            // No part of the address writes none, never a lone @type, so the gate leaves the business out (I-703).
            'address' => $address === [] ? null : ['@type' => 'PostalAddress', ...$address],
            'telephone' => self::text($values[WhoPublishes::PHONE] ?? null),
            'geo' => $latitude === '' || $longitude === '' ? null : ['@type' => 'GeoCoordinates', 'latitude' => $latitude, 'longitude' => $longitude],
            'priceRange' => self::text($values[WhoPublishes::PRICE_RANGE] ?? null),
            'openingHoursSpecification' => OpeningHours::specification($values[WhoPublishes::HOURS] ?? []),
        ];
    }

    /**
     * The person the site represents, at {their author address}#person
     * (I-696), their name and bio from their profile, read in one
     * statement; null when nobody is chosen, their account is gone or they
     * have no address (I-878). The page records their tag first, so their
     * rename and their deletion purge it.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array{reference: array{'@id': string}, nodes: list<JsonLdNode>, siteAlternateName: null}|null
     */
    private function person(array $values): ?array
    {
        $id = self::text($values[WhoPublishes::PERSON] ?? null);

        if (preg_match('/^[1-9][0-9]{0,18}$/', $id) !== 1) {
            return null;
        }

        app(RenderRecord::class)->tag(PageTags::person($id));
        $row = DB::table('users')
            ->select(['name', 'bio'])
            ->selectSub(fn (Builder $paths) => $paths->from('paths')->select('path')->where('target_type', 'user')->whereRaw('target_id = users.id::text')->where('is_current', true)->limit(1), 'path')
            ->where('id', (int) $id)
            ->first();

        if ($row === null || ! is_string($row->path)) {
            return null;
        }

        $address = GraphAddresses::absolute(Addresses::toUrl($row->path));
        $node = new JsonLdNode([
            '@id' => $address.NodeIds::PERSON,
            '@type' => 'Person',
            'name' => (string) $row->name,
            'url' => $address,
            'description' => is_string($row->bio) ? $row->bio : null,
            'sameAs' => self::profiles($values),
        ]);

        return ['reference' => ['@id' => $node->id()], 'nodes' => [$node], 'siteAlternateName' => null];
    }

    /**
     * Where else the publisher is: the site's social links (issue 1345), then the profile links, each address once.
     *
     * @param  array<string, mixed>  $values
     *
     * @return list<string>
     */
    private static function profiles(array $values): array
    {
        $addresses = [];

        foreach ([...app(SocialLinks::class)->addresses(), ...self::addresses($values[WhoPublishes::PROFILES] ?? null)] as $address) {
            $addresses[strtolower(rtrim($address, '/'))] ??= $address;
        }

        return array_values($addresses);
    }

    /**
     * A urls setting's addresses as stored.
     *
     * @return list<string>
     */
    private static function addresses(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, fn (mixed $address): bool => is_string($address) && $address !== '')) : [];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
