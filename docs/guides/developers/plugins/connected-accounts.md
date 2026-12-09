---
title: Connected accounts
type: how-to
audience: plugin
summary: How a plugin asks to use the site's connected accounts on other services, sends requests through them without ever holding a token, hears when one needs signing in again, and how a plugin declares a service of its own.
rests_on: [packages/teme-contracts/src/Accounts, app/Domain/Plugins/Doors/PluginConnectedAccounts.php, app/Domain/Accounts, packages/teme-contracts/schema/teme-plugin.schema.json, docs/architecture/plugins.md]
---

# Connected accounts

A site owner connects accounts on other services (Mastodon, for example) in Settings › Connected accounts. Teme keeps each access key, encrypted, and never shows it, to people or to plugins. A plugin that posts to or sends through those accounts asks to use them in its manifest, and sends requests through Teme, which signs them.

## Ask to use an account

Grant the `accounts.use` capability and list each service and why:

```json
{
  "capabilities": ["accounts.use"],
  "contributes": {
    "accounts": [
      { "provider": "mastodon", "scopes": ["write:statuses"], "why": "Post new articles to your Mastodon account." }
    ]
  }
}
```

The person enabling the plugin reads "Use the site's connected Mastodon accounts". Adding a service in an update asks again.

## Send a request

Ask for `ConnectedAccounts` in the constructor. It does two things.

- `list(provider)` answers the connected accounts as `AccountRef`s: an opaque ID, the provider, a label and a handle. Only accounts that work are listed.
- `send(accountId, OutboundRequest)` answers an `OutboundAnswer` (status, headers, body). An `OutboundRequest` is a GET or POST, a path that starts with one slash (the host is the account's own), optional query, headers and body. `Authorization`, `Host` and `Cookie` headers are refused.

Teme adds the access key, renews it and retries once when the service answers 401, and marks the account "Sign in again" when that fails. A request to an account that needs signing in again, or that was removed, throws `AccountRefused`. Calls use the same checks as other outbound calls: https only, port 443, public addresses, no redirects, a size cap.

## Hear about it

`AccountReconnectNeeded` and `AccountRemoved` carry the provider and the account's opaque ID. Every plugin with `accounts.use` hears them, so ignore other providers.

## Declare a service

A plugin can add a service with `contributes.accountProviders`: `key`, `name`, `signIn` (`oauth2` or `oauth2-pkce`), `authorizeUrl`, `tokenUrl`, `scopes`, `refresh`, and `serverField` when the person types the server's address. The site owner keeps the app's client ID and secret under "App keys"; a plugin never sees them.
