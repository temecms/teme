<?php

/**
 * What an outside tool looks up before it writes: a taxonomy's terms, and
 * the people an item may be credited to, and the site's languages. All need site.read.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Api\Manage;

use App\Domain\ManageApi\Queries\CreditablePeople;
use App\Domain\ManageApi\Queries\TermChoices;
use App\Domain\Site\CoreSiteInfo;
use Illuminate\Http\JsonResponse;
use Teme\Contracts\Site\SiteLanguage;

final class LookupController
{
    public function terms(string $taxonomy, TermChoices $terms): JsonResponse
    {
        return ManageAnswer::data($terms->of($taxonomy));
    }

    public function people(CreditablePeople $people): JsonResponse
    {
        return ManageAnswer::data($people->all());
    }

    public function languages(CoreSiteInfo $site): JsonResponse
    {
        return ManageAnswer::data(array_map(fn (SiteLanguage $language): array => [
            'tag' => $language->tag,
            'name' => $language->name,
            'native_name' => $language->nativeName,
            'default' => $language->default,
            'shown' => $language->shown,
            'right_to_left' => $language->rightToLeft,
        ], $site->languages()));
    }
}
