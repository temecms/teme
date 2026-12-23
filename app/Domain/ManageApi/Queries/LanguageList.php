<?php

/**
 * The site's languages, for the management API's callers to choose from.
 *
 * @package Teme
 * @since   2.4.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Queries;

use App\Domain\Site\CoreSiteInfo;
use Teme\Contracts\Site\SiteLanguage;

final readonly class LanguageList
{
    public function __construct(private CoreSiteInfo $site) {}

    /**
     * Returns the site's languages, the default first, hidden ones included;
     * `language` is the tag an item's own `language` takes.
     *
     * @return list<array{language: string, name: string, native_name: string, default: bool, shown: bool, right_to_left: bool}>
     */
    public function all(): array
    {
        return array_map(fn (SiteLanguage $each): array => [
            'language' => $each->tag,
            'name' => $each->name,
            'native_name' => $each->nativeName,
            'default' => $each->default,
            'shown' => $each->shown,
            'right_to_left' => $each->rightToLeft,
        ], $this->site->languages());
    }
}
