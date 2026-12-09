<?php

/**
 * The rules a security plugin gives Teme to refuse visitors with; Teme alone
 * enforces them, and no plugin code runs while a visitor is answered.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Security;

/**
 * The rules a security plugin gives Teme to refuse visitors with, published
 * through GateRules. Teme checks them itself on every request it answers,
 * before the page cache, so no plugin code runs then. A visitor whose address
 * is in $allow passes this plugin's rules; otherwise one in $deny, from one of
 * $countries, whose browser names one of $agents or whose path starts with one
 * of $paths is refused with $status, and one who asks more than $perMinute
 * times a minute is refused with 429. When $passes is true, a pass the
 * plugin's $passRoute granted lets its holder through, until $passGeneration
 * is raised, which voids every pass granted before. A rule set that is
 * $watchOnly refuses nothing and only counts what it would have refused. A
 * signed-in person passes it unless $passSignedIn is false, except when
 * signing in. Teme refuses a rule set
 * that is too wide, or that would refuse the person or job publishing it.
 *
 * @since 1.11.0
 */
final readonly class GateRuleSet
{
    /** Where rules can apply: public pages, the API, the admin, and signing in. @since 1.11.0 */
    public const array SCOPES = ['public', 'api', 'admin', 'sign-in'];

    /** The statuses a refusal may answer with, apart from 429 for the rate. @since 1.11.0 */
    public const array STATUSES = [403, 451];

    /** The most address ranges a rule set may list, deny and allow together. @since 1.11.0 */
    public const int MOST_RANGES = 100_000;

    /** The longest refusal text, in characters. @since 1.11.0 */
    public const int LONGEST_MESSAGE = 200;

    /** The lowest rate a rule set may set, a minute. @since 1.11.0 */
    public const int LOWEST_RATE = 30;

    /**
     * @param  list<string>  $scopes  where the rules apply, from SCOPES
     * @param  list<string>  $deny  addresses and ranges refused, such as `203.0.113.0/24` or `2001:db8::/32`
     * @param  list<string>  $allow  addresses and ranges that always pass this plugin's rules
     * @param  list<string>  $countries  two-letter country codes refused, believed only from Cloudflare's CF-IPCountry header
     * @param  list<string>  $agents  words a refused browser's user agent contains, in any case
     * @param  list<string>  $paths  path prefixes refused, such as `/xmlrpc.php`
     * @param  int|null  $perMinute  the most requests one address may make a minute, or null for no limit
     * @param  string  $message  the short plain text a refused visitor reads; Teme's own when empty
     * @param  int  $status  403 or 451, for a refusal that is not the rate's
     * @param  bool  $passes  whether a pass the plugin granted lets its holder through
     * @param  string|null  $passRoute  the id of the plugin's public route that grants passes, an unconditional GET route under its own code, which the plugin's own rules never refuse
     * @param  int  $passGeneration  raised to void every pass the plugin granted before; nobody is signed out (@since 1.11.0)
     * @param  bool  $watchOnly  refuse nothing: a request the rules would refuse is only counted, as `request.watched`, so a plugin can try rules out (@since 1.22.0)
     * @param  bool  $passSignedIn  whether a browser that carries Teme's signed-in marker passes these rules; never on the sign-in scope, and a forged or ended marker passes nothing (@since 1.22.0)
     *
     * @since 1.11.0
     */
    public function __construct(
        public array $scopes = ['public'],
        public array $deny = [],
        public array $allow = [],
        public array $countries = [],
        public array $agents = [],
        public array $paths = [],
        public ?int $perMinute = null,
        public string $message = '',
        public int $status = 403,
        public bool $passes = false,
        public ?string $passRoute = null,
        public int $passGeneration = 0,
        public bool $watchOnly = false,
        public bool $passSignedIn = true,
    ) {}
}
