---
title: Refusing visitors with request gates
type: how-to
audience: plugin
summary: How a plugin with the requests.gate capability gives Teme rules that refuse visitors by address, country, browser, path and rate, which parts of the site they cover, what Teme refuses to publish, how a pass lets a refused visitor through and how a plugin cancels its passes, how signed-in people pass, how a plugin tries rules out by watching, and how operators turn gates off.
rests_on: [packages/teme-contracts/src/Security/GateRules.php, packages/teme-contracts/src/Security/GateRuleSet.php, packages/teme-contracts/src/Routes/PublicResponse.php, app/Domain/Plugins/Doors/PluginGateRules.php, app/Domain/Security/Operations/PublishGateRules.php, app/Domain/Security/Gates, app/Http/Middleware/GateRequests.php, app/Domain/Cache/SignedInMarker.php]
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

Each plugin has one rule set. Publishing again replaces it, `current()` answers the one Teme keeps, and `withdraw()` removes it. Teme writes a line to the security log each time. Disabling the plugin stops its rules, and enabling it again brings them back; so does switching it off on the server with `TEME_DISABLED_PLUGINS`.

A change reaches every server that shares the page cache's folder as soon as it is published. A server that shares no folder with the one that published it compiles the rules again every minute, so there a change can take up to a minute.

A visitor is refused when the request falls in one of the rule set's scopes, and:

- its address is in `deny` and not in `allow`; an IPv6 address is compared as it is, but counted for the rate by its /64;
- its country is in `countries`, two-letter codes;
- its user agent contains one of `agents`, compared in lower case;
- its path is one of `paths`, or under one;
- or it asks more than `perMinute` times in a minute.

A refused visitor gets a short plain-text answer: 403 by default, 451 when `status` says so, and 429 over the rate, with `Retry-After: 60`. It is never cached. `message` replaces Teme's own sentence.

Countries come only from Cloudflare's `CF-IPCountry` header, and Teme believes it only when Cloudflare sent the request: the connection comes from one of Cloudflare's addresses, or one of the proxies the site trusts says it took the request from one. On a site that isn't behind Cloudflare, country rules refuse nobody.

## Scopes

- `public`: the public site, and anything not below;
- `api`: `/api` and what is under it;
- `admin`: the admin;
- `sign-in`: signing in and out, two-factor and its setup, password reset and confirmation, email verification, invitations and passkeys.

Teme reads a path the way the router and the web server might, so `//admin`, `/Admin`, `/admin%2F` and `/index.php/admin` are all the admin. A path with `..` in it is read both ways, with the dots resolved and as given, and a rule applies when either reading falls inside its scopes.

Some addresses are never refused, whatever the rules: the Plugins, Extensions and Updates pages and every action under them, such as disabling a plugin, so a person can always remove a plugin that refuses too much; and `/up`, the health check. Your pass route is never refused by your own rules, though another plugin's rules still apply there. A connection from the server itself, `127.0.0.1` or `::1`, always passes, as do the addresses the operator lists in `TEME_GATE_ALLOW`.

## What Teme refuses to publish

`publish()` throws `WriteRefused` with one plain sentence, and writes nothing, when the rules:

- are too wide: a range wider than a /8 of IPv4 or a /32 of IPv6, ranges that together cover more than a quarter of IPv4 or more than 64 /32s of IPv6, more than 200 countries, the path `/`, or a browser word under 3 characters;
- list more than 100,000 ranges, or more than 500 browser words or paths;
- ask for a rate below 30 or above 100,000 a minute;
- give a refusal text over 200 characters, on more than one line, or with markup;
- would refuse the address publishing them, or an address the person publishing them is signed in from, on any scope they cover. Add that address to `allow` if you mean it.

A plugin that wasn't granted `requests.gate`, or isn't enabled, is refused too.

## Let a visitor through with a pass

A visitor your rules refuse by mistake may need a way back in, such as a challenge page. Declare a public route for it, as [Public routes](public-routes.md) describes: a GET route under your own `/{code}/`, with no `when` condition. Set `passes: true` and name the route in `passRoute`:

```php
new GateRuleSet(deny: $ranges, passes: true, passRoute: 'pass');
```

Your own rules never refuse that route, or the paths under it up to its first parameter; nothing else is let past them, and other plugins' rules still apply. When it decides the visitor may pass, it answers with `grantPass()`:

```php
return (new PublicResponse(200, 'text/html; charset=utf-8', $page))->grantPass(3600);
```

Teme then sets a signed, http-only, secure, same-site cookie named `teme_pass_` and your plugin's code, for at most 30 days. When the request asked for JSON, as an API client does, Teme also sends the same value in the `X-Teme-Pass` header, which the client sends back instead; a page's scripts never see it. A pass lets the visitor past your plugin's rules only, its rate included, and only while your rule set says `passes: true`. Teme drops a pass from any other route. A forged pass, one that has ended, one whose end was changed, and one made for another copy of the site are all refused like no pass at all, and no pass works while the site has no key.

To cancel every pass your plugin gave out, publish your rule set again with a higher `passGeneration`. Nobody is signed out; the visitors just need a new pass.

## Let signed-in people through

A person signed in to the site passes your rules, so a rule meant for strangers never locks an editor out. Teme sets a marker cookie, `teme_auth`, at every sign-in. Its value names the person, when it ends and the host, and is signed with the site's key, so Teme can check it without a session or a query; a forged one, an altered one, one that has ended, one made for another copy of the site, and any at all while the site has no key pass nothing. It ends when the session's longest life does.

`passSignedIn` is `true` unless you say otherwise. Set it to `false` for rules that must hold for everyone, such as a country ban. The marker never passes the **sign-in** scope, whatever you set: the page where someone signs in, or resets a password, is where a stranger tries to become a signed-in person.

## Try rules out first

Set `watchOnly: true` and your rules refuse no one, the person publishing them included, and are not checked against the address publishing them. What they would have refused is counted instead, as `request.watched` in the security log, one line an address an hour, the same way refusals are. Read the counts back with `SecurityReader::gateCounts()` (see [Writing lines to the security log](security-log.md)), and publish again with `watchOnly: false` once they show what you meant. A watch-only set never stops another plugin’s rules from refusing; Teme reads the sets in the order of their plugins’ codes and stops at the first that refuses, so a watch-only set is counted only when no set before it refuses the request.

## Rates

Teme counts requests in the site's cache store when it is on Valkey or Redis, and otherwise in APCu when the server has it, as Teme's own image does. It never counts them in the database. On a site with neither, rates are not enforced, and **Status** says speed limits are off. A counter that fails lets the request through.

APCu counts on each server separately, so a site that runs N web containers lets an address ask N times the rate. Where that matters, the site's operator puts its cache store on Valkey.

## Pages no gate sees

When the site serves cached pages as static files from the web server, or a CDN serves them, a visitor reaches those pages without Teme running, and no rule refuses them. **Status** warns about this while any plugin gates the public site or the API. A refusal at the edge belongs in the web server's or the CDN's own rules.

## For operators

`TEME_GATES=off` turns every gate off, for a site locked out by a plugin's rules. `TEME_GATE_ALLOW` lists addresses or ranges, separated by commas, that are never refused; **Status** names any entry that isn't one. Both are in [Configuring Teme](../../operators/configure.md). Refusals go to the security log as `request.refused`, one line an address an hour, with a count. A rules file that can't be read refuses nobody, and **Status** says so.

Next: [Writing lines to the security log](security-log.md), and [Public routes](public-routes.md).
