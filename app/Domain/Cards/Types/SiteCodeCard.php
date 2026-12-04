<?php

/**
 * Custom HTML in a theme's region: code of its own, such as one ad unit,
 * pasted by someone who may manage site code, with the websites it loads
 * from by kind (docs/architecture/security.md). The code is drawn exactly
 * as written, its scripts and websites given to the page's policy as site
 * code's are, each website only its own kind (issue 883).
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cards\Types;

use App\Domain\Cards\CardAttribute;
use App\Domain\Cards\CardMenuEntry;
use App\Domain\Cards\CardType;
use App\Domain\Cards\ChangeList;
use App\Domain\Cards\DocumentSchema;
use App\Domain\Cards\RegionCard;
use App\Domain\Cards\RenderContext;
use App\Domain\Plugins\HostPattern;
use App\Domain\Site\Insertions\Websites\WebsiteRules;
use App\Domain\Site\Policy\PagePolicy;
use App\Domain\SiteCode\RegionCode;
use App\Domain\SiteCode\SiteCode;
use App\Domain\SiteCode\SiteCodePolicy;
use App\Domain\SiteCode\SiteCodeWithheld;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class SiteCodeCard implements CardType, RegionCard
{
    public function name(): string
    {
        return 'site-code';
    }

    public function label(): string
    {
        return 'Custom HTML';
    }

    public function description(): string
    {
        return 'HTML of its own, such as one ad unit, with the hosts it connects to. Only administrators add, read or change its code; editors may move or remove it.';
    }

    public function since(): string
    {
        return '1.0.0';
    }

    public function attributes(): array
    {
        return [
            'id' => new CardAttribute('id', ['required', 'string', 'regex:'.DocumentSchema::NODE_ID]),
            // Null where it is hidden from someone who may not read it.
            'code' => new CardAttribute('code', ['nullable', 'string', 'max:'.SiteCode::MAX_LENGTH, self::storable(...)]),
            // Hosts kept from before websites had kinds: each joins every kind, as it did.
            'origins' => new CardAttribute('origins', ['array', 'max:20'], []),
            // The websites it loads from, by kind, each joining only its own kind of the page's policy (issue 883).
            'websites' => new CardAttribute('websites', ['array'], []),
        ];
    }

    public function menu(): CardMenuEntry
    {
        return new CardMenuEntry('Custom HTML', 'Cards', ['html', 'code', 'ad', 'embed', 'widget', 'snippet'], 'code-xml', regionOnly: true);
    }

    /**
     * The card's code, exactly as written, when it holds code and site code may
     * be drawn on this page; nothing otherwise, and never an error. Its
     * scripts' hashes and its websites join the page's policy, each website
     * only its own kind, and a host kept from before every kind.
     */
    public function renderHtml(array $attrs, RenderContext $context): string
    {
        $code = is_string($attrs['code'] ?? null) ? $attrs['code'] : '';

        if ($context->target !== 'web' || $code === '' || SiteCode::disallowed() || app(SiteCodeWithheld::class)->isWithheld()) {
            return '';
        }

        $origins = RegionCode::origins($attrs['origins'] ?? []);
        $websites = RegionCode::websites($attrs['websites'] ?? []);
        // The same code and websites always give the same policy, so it is kept by them, for a month.
        $key = $code."\0".implode(' ', $origins).($websites === [] ? '' : "\0".json_encode($websites, JSON_UNESCAPED_SLASHES));
        $found = Cache::remember('region-code:'.hash('sha256', $key), now()->addDays(30), fn (): array => SiteCodePolicy::of($code, $origins, $websites));

        $policy = app(PagePolicy::class);
        $policy->allowScriptHashes($found['scripts']);
        $policy->allowHandlerHashes($found['handlers']);

        foreach ($found['origins'] as $directive => $hosts) {
            $policy->allowOrigins($directive, $hosts);
        }

        return '<div class="card-site-code">'.$code.'</div>';
    }

    /**
     * Code is not words, and its text is an administrator's, never the region's.
     */
    public function plainText(array $attrs): string
    {
        return '';
    }

    public function references(array $attrs): array
    {
        return [];
    }

    /**
     * Each host it connects to is a host name, and each website it names by
     * kind one a person may allow, as site code's are (issue 883).
     */
    public function validate(array $attrs): void
    {
        foreach (RegionCode::origins($attrs['origins'] ?? []) as $host) {
            if (preg_match(HostPattern::PATTERN, $host) !== 1) {
                throw ValidationException::withMessages(['origins' => __('“:value” isn\'t a host name. Write it as plausible.io or *.example.com, without https://, a path or a port.', ['value' => $host])]);
            }
        }

        $given = $attrs['websites'] ?? [];

        foreach (is_array($given) ? array_keys($given) : [] as $kind) {
            if (! isset(SiteCodePolicy::KINDS[$kind])) {
                throw ValidationException::withMessages(['websites' => __('Name websites for scripts, styles, fonts, images, media, connections, frames or forms.')]);
            }
        }

        $websites = RegionCode::websites($given);

        if (count(array_unique([...RegionCode::origins($attrs['origins'] ?? []), ...array_merge([], ...array_values($websites))])) > 20) {
            throw ValidationException::withMessages(['websites' => __('List 20 hosts at most.')]);
        }

        foreach ($websites as $kind => $hosts) {
            foreach ($hosts as $host) {
                $problem = WebsiteRules::problem($host);

                if ($problem !== null) {
                    throw ValidationException::withMessages(["websites.{$kind}" => $problem]);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function describeChange(array $before, array $after): string
    {
        $changes = [];

        if (ChangeList::differs($before, $after, 'code')) {
            $changes[] = 'code changed';
        }

        if (ChangeList::differs($before, $after, 'origins') || ChangeList::differs($before, $after, 'websites')) {
            $changes[] = 'hosts changed';
        }

        return ChangeList::line($this->label(), $changes);
    }

    /**
     * Refuses code a JSONB column can't hold: a NUL, or bytes that aren't UTF-8.
     */
    private static function storable(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && (str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8'))) {
            $fail(__('The code holds characters that can’t be kept.'));
        }
    }
}
