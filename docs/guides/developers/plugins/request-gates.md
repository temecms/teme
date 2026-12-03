---
title: Refusing visitors with request gates
type: how-to
audience: plugin
summary: How a plugin with the requests.gate capability gives Teme rules that refuse visitors by address, country, browser, path and rate, which parts of the site they cover, what Teme refuses to publish, how a pass lets a refused visitor through, and how operators turn gates off.
rests_on: [packages/teme-contracts/src/Security/GateRules.php, packages/teme-contracts/src/Security/GateRuleSet.php, packages/teme-contracts/src/Routes/PublicResponse.php, app/Domain/Plugins/Doors/PluginGateRules.php, app/Domain/Security/Operations/PublishGateRules.php, app/Domain/Security/Gates, app/Http/Middleware/GateRequests.php]
---

# Refusing visitors with request gates

A security plugin, such as a firewall that keeps a list of abusive addresses, can have Teme refuse those visitors before the site does any work for them. The plugin never runs during a visitor's request. It gives Teme a rule set, Teme checks it and compiles it into a file of packed ranges, and Teme's own gate reads that file at the start of each request, before the page cache.

The contract is in `teme/contracts` from the release that adds it; its `@since` says which.

## Ask for the door

Add `requests.gate` to the manifest's `capabilities`, and ask for `Teme\Contracts\Security\GateRules` in your plugin's constructor. People enabling the plugin read that it will "Refuse visitors to your site, its API, sign-in and admin, by rules it gives Teme". Asking for the door without the capability keeps the plugin from starting.

## Publish a rule set

A rule set is a `Teme\Contracts\Security\GateRuleSet`:

```php
$this->gates->publish(new GateRuleSet(scopes: ['public', 'sign-in'], deny: ['203.0.113.0/24', '2001:db8::/32'],
    allow: ['203.0.113.9'], countries: ['XX'], agents: ['badbot'], paths: ['/xmlrpc.php'],
    perMinute: 120, message: 'Requests from your network are refused.'));
```

Each plugin has one rule set. Publishing again replaces it, `current()` answers the one Teme keeps, and `withdraw()` removes it. Teme writes a line to the security log each time. Disabling the plugin stops its rules at once, and enabling it again brings them back.

A visitor is refused when the request falls in one of the rule set's scopes, and:

- its address is in `deny` and not in `allow`;
- its country is in `countries`, two-letter codes;
- its user agent contains one of `agents`, compared in lower case;
- its path is one of `paths`, or under one;
- or it asks more than `perMinute` times in a minute.

A refused visitor gets a short plain-text answer: 403 by default, 451 when `status` says so, and 429 over the rate, with `Retry-After: 60`. It is never cached. `message` replaces Teme's own sentence.

Countries come only from a header the site's operator names in `TEME_GATE_COUNTRY_HEADER`, such as the one Cloudflare adds, and only from a proxy the site trusts. Without it, country rules refuse nobody.

## Scopes

- `public`: the public site, and anything not below;
- `api`: `/api` and what is under it;
- `admin`: the admin;
- `sign-in`: signing in and out, two-factor, password reset, invitations and passkeys.

Teme reads a path the way the router and the web server might, so `//admin`, `/Admin` and `/index.php/admin` are all the admin.

Some addresses are never refused, whatever the rules: the Plugins, Extensions and Updates pages, so a person can always remove a plugin that refuses too much; `/up`, the health check; and the route your rule set names for passes. Addresses on the server itself, `127.0.0.1` and `::1`, always pass, as do those the operator lists in `TEME_GATE_ALLOW`.

## What Teme refuses to publish

`publish()` throws `WriteRefused` with one plain sentence, and writes nothing, when the rules:

- are too wide: a range wider than a /8 of IPv4 or a /16 of IPv6, ranges that together cover more than a quarter of IPv4, more than 200 countries, the path `/`, or a browser word under 3 characters;
- list more than 100,000 ranges, or more than 500 browser words or paths;
- ask for a rate below 30 or above 100,000 a minute;
- give a refusal text over 200 characters, on more than one line, or with markup;
- would refuse the address publishing them, or an address the person publishing them is signed in from, on any scope they cover. Add that address to `allow` if you mean it.

A plugin that wasn't granted `requests.gate`, or isn't enabled, is refused too.

## Let a visitor through with a pass

A visitor your rules refuse by mistake may need a way back in, such as a challenge page. Declare a public route for it, as [Public routes](public-routes.md) describes, set `passes: true` and name it in `passRoute`:

```php
new GateRuleSet(deny: $ranges, passes: true, passRoute: 'pass');
```

That route is never refused. When it decides the visitor may pass, it answers with `grantPass()`:

```php
return (new PublicResponse(200, 'text/html; charset=utf-8', $page))->grantPass(3600);
```

Teme then sets a signed, http-only, secure, same-site cookie named `teme_pass_` and your plugin's code, for at most 30 days, and sends the same value in the `X-Teme-Pass` header, which an API client sends back instead. A pass lets the visitor past your plugin's rules only, its rate included, and only while your rule set says `passes: true`. Teme drops a pass from any other route, and a forged or expired pass is refused like no pass at all.

## Rates

Teme counts requests in APCu when the server has it, and otherwise in the site's cache store. On the database cache store, a rate rule costs a database query on each request it covers. A site with real traffic should use Valkey or APCu before a plugin sets a rate.

## Pages no gate sees

When the site serves cached pages as static files from the web server, or a CDN serves them, a visitor reaches those pages without Teme running, and no rule refuses them. **Status** warns about this while any plugin gates the public site or the API. A refusal at the edge belongs in the web server's or the CDN's own rules.

## For operators

`TEME_GATES=off` turns every gate off, for a site locked out by a plugin's rules. `TEME_GATE_ALLOW` lists addresses or ranges, separated by commas, that are never refused. Both are in [Configuring Teme](../../operators/configure.md). Refusals go to the security log as `request.refused`, one line an address an hour, with a count.

Next: [Writing lines to the security log](security-log.md), and [Public routes](public-routes.md).
