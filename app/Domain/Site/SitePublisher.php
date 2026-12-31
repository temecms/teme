<?php

/**
 * Who publishes the site and who owns that publisher, as a theme prints
 * them: the names Settings › Search and social tells search engines, so a
 * page's words and its structured data never disagree (issue 1946).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\Addresses\Addresses;
use App\Domain\People\Credit;
use App\Domain\People\Queries\People;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Site\ViewModels\Publisher;
use App\Domain\StructuredData\PublisherKinds;
use App\Domain\StructuredData\WhoPublishes;
use Teme\Contracts\Settings\SettingsReader;

final readonly class SitePublisher
{
    public function __construct(private SettingsReader $settings, private People $people) {}

    /**
     * The organization or person the site says publishes it; null for
     * nobody in particular, and for a person with no page.
     */
    public function publisher(): ?Publisher
    {
        $kind = WhoPublishes::kind();

        if ($kind === PublisherKinds::PERSON) {
            return $this->person();
        }

        if (! PublisherKinds::isOrganization($kind)) {
            return null;
        }

        $name = $this->text(WhoPublishes::NAME);

        return new Publisher($name === '' ? $this->settings->string('general', 'site_title') : $name, rtrim(url('/'), '/').'/');
    }

    /**
     * The organization that owns the publisher; null when none is named, or
     * the publisher isn't an organization.
     */
    public function owner(): ?Publisher
    {
        $name = $this->text(WhoPublishes::OWNER_NAME);
        $url = $this->text(WhoPublishes::OWNER_URL);

        // Checked when saved; checked again, since a theme prints it as a link.
        return PublisherKinds::isOrganization(WhoPublishes::kind()) && $name !== '' && preg_match(WhoPublishes::WEBSITE, $url) === 1 ? new Publisher($name, $url) : null;
    }

    private function person(): ?Publisher
    {
        $id = $this->text(WhoPublishes::PERSON);

        if (preg_match('/^[1-9][0-9]{0,18}$/', $id) !== 1) {
            return null;
        }

        $credit = Credit::account((int) $id);
        $person = $this->people->shown([$credit])[$credit->key()] ?? null;

        return $person === null || $person->path === null ? null : new Publisher($person->name, rtrim(url('/'), '/').Addresses::toUrl($person->path));
    }

    private function text(string $key): string
    {
        $value = $this->settings->get(SearchAndSocial::KEY, $key);

        return is_string($value) ? trim($value) : '';
    }
}
