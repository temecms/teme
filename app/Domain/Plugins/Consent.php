<?php

/**
 * What a person agreed to a plugin doing, against what its manifest asks for
 * now (I-3353): an update that asks for nothing more starts at once, and one
 * that asks for more waits until someone agrees. Declared public routes count
 * as access too: a new METHOD path, a GET turned into a POST, or a new
 * `.well-known` name needs another yes (`docs/plans/plugin-public-routes.md`).
 * So do the hosts a plugin that inserts content declares for it to load from
 * (`contributes.csp`, docs/plans/plugin-sockets-2.md, B3), and the kinds of
 * notice it sends and the plugins it requires (docs/plans/plugin-sockets-3.md).
 * So do declared AI tasks: a new one, or one that sends or needs more. So
 * does people.read once it also covers who is invited and who joins: a
 * grant from before that waits for a new yes.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins;

use App\Domain\Accounts\DeclaredAccounts;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Plugins\Actions\DeclaredActions;
use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\Downloads\DeclaredDownloads;
use App\Domain\Plugins\Notices\DeclaredNotices;
use App\Domain\PublicRoutes\DeclaredRoute;
use App\Domain\PublicRoutes\RootFile;

final readonly class Consent
{
    /**
     * Whether the access agreed to covers what the manifest asks for now: every
     * capability agreed, every host covered by an agreed host (HostPattern),
     * every declared public route's METHOD path, and every name it declares
     * to import, and every AI task as it stands. Hooks are shown, never
     * agreed to: a new hook that needs no new capability needs no new yes.
     *
     * @param  array{capabilities?: list<string>, hosts?: list<string>, routes?: list<string>, imports?: array<string, mixed>, csp?: array<string, list<string>>, aiTasks?: array<string, mixed>, downloads?: array{maxBytes: int}, peopleRead?: bool}  $consent
     */
    public static function covers(array $consent, Manifest $manifest): bool
    {
        if (array_diff($manifest->capabilities(), $consent['capabilities'] ?? []) !== []) {
            return false;
        }

        // people.read's wider meaning (invites, joins, owner names) is gated on
        // the stamp alone: an older grant still covers the plugin so it keeps
        // running; Consent::added marks people.read NEW until someone agrees.

        if (PluginAiTasks::added($consent['aiTasks'] ?? [], $manifest) !== []) {
            return false;
        }

        if (self::importsAdded($consent, $manifest) !== []) {
            return false;
        }

        foreach ($manifest->hosts() as $host) {
            if (! HostPattern::anyCovers($consent['hosts'] ?? [], $host)) {
                return false;
            }
        }

        if (array_diff(self::routeLines($manifest), $consent['routes'] ?? []) !== []) {
            return false;
        }

        // Hosts from another of its settings are wider access (docs/plans/plugin-sockets-1.md, A2).
        if (self::hostsFromAdded($consent, $manifest) !== []) {
            return false;
        }

        if (self::insertionHostsAdded($consent, $manifest) !== []) {
            return false;
        }

        // A new permission, or a new role given one (docs/plans/plugin-sockets-2.md, A1).
        if (self::permissionsAdded($consent, $manifest) !== []) {
            return false;
        }

        if (self::downloadsAdded($consent, $manifest)) {
            return false;
        }

        // A new action it asks another plugin to do needs a new yes, name by name.
        if (self::asksAdded($consent, $manifest) !== []) {
            return false;
        }

        // A provider whose accounts it uses, added in an update, needs a new yes (docs/guides/developers/plugins/connected-accounts.md).
        if (self::accountsAdded($consent, $manifest) !== []) {
            return false;
        }

        return self::noticesAdded($consent, $manifest) === [] && self::requiresAdded($consent, $manifest) === [];
    }

    /**
     * What was agreed to, with everything the manifest asks for now added:
     * a yes to this version that takes nothing from the version before it,
     * which may still run for a moment (issue 2040).
     *
     * @param  array<string, mixed>  $consent
     *
     * @return array<string, mixed>
     *
     * @since 5.0.0
     */
    public static function widened(array $consent, Manifest $manifest): array
    {
        $both = fn (string $key, array $asked): array => ($list = array_values(array_unique([...array_filter((array) ($consent[$key] ?? []), is_string(...)), ...$asked]))) === [] ? [] : [$key => $list];
        $csp = is_array($consent['csp'] ?? null) ? $consent['csp'] : [];

        foreach (self::declaredInsertionHosts($manifest) as $kind => $hosts) {
            $csp[$kind] = array_values(array_unique([...(array) ($csp[$kind] ?? []), ...$hosts]));
        }

        $imports = self::agreedImports($consent);
        $asked = $manifest->imports();

        foreach (['options', 'userMeta', 'termMeta'] as $kind) {
            $imports[$kind] = array_values(array_unique([...$imports[$kind], ...$asked[$kind]]));
        }

        foreach ($asked['postTypes'] as $type => $meta) {
            $imports['postTypes'][$type] = array_values(array_unique([...($imports['postTypes'][$type] ?? []), ...$meta]));
        }

        unset($imports['importer']);
        $aiTasks = [...(is_array($consent['aiTasks'] ?? null) ? $consent['aiTasks'] : []), ...PluginAiTasks::consentOf($manifest)];
        $bytes = max((int) ($consent['downloads']['maxBytes'] ?? 0), (int) DeclaredDownloads::declared($manifest));

        return [
            ...$consent,
            'capabilities' => $both('capabilities', $manifest->capabilities())['capabilities'] ?? [],
            'hosts' => $both('hosts', $manifest->hosts())['hosts'] ?? [],
            'hooks' => $both('hooks', $manifest->hooks())['hooks'] ?? [],
            'routes' => $both('routes', self::routeLines($manifest))['routes'] ?? [],
            ...$both('hostsFrom', SettingHosts::declared($manifest)),
            ...$both('permissions', PluginPermissions::consentLines($manifest)),
            ...$both('notices', self::declaredNotices($manifest)),
            ...$both('requires', self::declaredRequires($manifest)),
            ...$both('asks', DeclaredActions::consentLines($manifest)),
            ...$both('accounts', array_keys(DeclaredAccounts::of($manifest))),
            ...($csp === [] ? [] : ['csp' => $csp]),
            ...(array_filter($imports) === [] ? [] : ['imports' => $imports]),
            ...($aiTasks === [] ? [] : ['aiTasks' => $aiTasks]),
            ...($bytes === 0 ? [] : ['downloads' => ['maxBytes' => $bytes]]),
            ...(in_array('people.read', $manifest->capabilities(), true) ? ['peopleRead' => true] : []),
        ];
    }

    /**
     * The ids of the kinds of notice the manifest declares, as the consent
     * record keeps them.
     *
     * @return list<string>
     *
     * @since 1.0.0
     */
    public static function declaredNotices(Manifest $manifest): array
    {
        return array_map(strval(...), array_keys(DeclaredNotices::of($manifest)));
    }

    /**
     * The Composer names of the plugins the manifest requires, as the
     * consent record keeps them.
     *
     * @return list<string>
     *
     * @since 1.0.0
     */
    public static function declaredRequires(Manifest $manifest): array
    {
        return array_map(strval(...), array_keys(Dependencies::required($manifest)));
    }

    /**
     * The settings the outbound door may take hosts from: those the
     * manifest's `hostsFrom` names now that were also agreed, the narrower
     * of the two.
     *
     * @param  array{hostsFrom?: list<string>}  $consent
     *
     * @return list<string>
     *
     * @since 1.0.0
     */
    public static function hostsFrom(array $consent, Manifest $manifest): array
    {
        return array_values(array_intersect(SettingHosts::declared($manifest), (array) ($consent['hostsFrom'] ?? [])));
    }

    /**
     * The settings the manifest's `hostsFrom` names that were never agreed.
     *
     * @param  array{hostsFrom?: list<string>}  $consent
     *
     * @return list<string>
     *
     * @since 1.0.0
     */
    public static function hostsFromAdded(array $consent, Manifest $manifest): array
    {
        return array_values(array_diff(SettingHosts::declared($manifest), (array) ($consent['hostsFrom'] ?? [])));
    }

    /**
     * Whether the manifest asks to download larger files than were agreed to
     * (docs/guides/developers/plugins/outbound-files.md).
     *
     * @param  array{downloads?: array{maxBytes: int}}  $consent
     *
     * @since 4.12.4
     */
    public static function downloadsAdded(array $consent, Manifest $manifest): bool
    {
        $wanted = DeclaredDownloads::declared($manifest);

        return $wanted !== null && $wanted > (int) ($consent['downloads']['maxBytes'] ?? DeclaredDownloads::DEFAULT_BYTES);
    }

    /**
     * The hosts the manifest's `csp` declares for the content the plugin
     * inserts, by kind (script, frame, img and the rest), in lower case;
     * kinds it lists none for are absent.
     *
     * @return array<string, list<string>>
     *
     * @since 1.0.0
     */
    public static function declaredInsertionHosts(Manifest $manifest): array
    {
        $csp = $manifest->contributes()['csp'] ?? null;
        $declared = [];

        foreach (is_array($csp) ? $csp : [] as $kind => $hosts) {
            $listed = array_values(array_unique(array_filter(array_map(fn (mixed $host): string => is_string($host) ? strtolower($host) : '', is_array($hosts) ? $hosts : []), fn (string $host): bool => preg_match(HostPattern::PATTERN, $host) === 1)));

            if (is_string($kind) && $listed !== []) {
                $declared[$kind] = $listed;
            }
        }

        ksort($declared);

        return $declared;
    }

    /**
     * The hosts inserted content may load from, by kind: those the manifest
     * declares now that an agreed host of the same kind covers, the narrower
     * of the two.
     *
     * @param  array{csp?: array<string, list<string>>}  $consent
     *
     * @return array<string, list<string>>
     *
     * @since 1.0.0
     */
    public static function insertionHosts(array $consent, Manifest $manifest): array
    {
        $kept = [];

        foreach (self::declaredInsertionHosts($manifest) as $kind => $hosts) {
            $agreed = array_values(array_filter((array) ($consent['csp'][$kind] ?? []), 'is_string'));
            $covered = array_values(array_filter($hosts, fn (string $host): bool => HostPattern::anyCovers($agreed, $host)));

            if ($covered !== []) {
                $kept[$kind] = $covered;
            }
        }

        return $kept;
    }

    /**
     * The hosts for inserted content the manifest declares that no agreed
     * host of the same kind covers, each once.
     *
     * @param  array{csp?: array<string, list<string>>}  $consent
     *
     * @return list<string>
     *
     * @since 1.0.0
     */
    public static function insertionHostsAdded(array $consent, Manifest $manifest): array
    {
        $added = [];

        foreach (self::declaredInsertionHosts($manifest) as $kind => $hosts) {
            $agreed = array_values(array_filter((array) ($consent['csp'][$kind] ?? []), 'is_string'));

            foreach ($hosts as $host) {
                if (! HostPattern::anyCovers($agreed, $host)) {
                    $added[$host] = true;
                }
            }
        }

        return array_keys($added);
    }

    /**
     * The hosts the outbound door may reach: those the installed manifest
     * asks for that an agreed host covers, the narrower of the two. An
     * agreement wider than what the plugin asks for now gives it no more.
     *
     * @param  array{capabilities?: list<string>, hosts?: list<string>}  $consent
     *
     * @return list<string>
     */
    public static function hosts(array $consent, Manifest $manifest): array
    {
        return array_values(array_filter($manifest->hosts(), fn (string $host): bool => HostPattern::anyCovers($consent['hosts'] ?? [], $host)));
    }

    /**
     * What the manifest asks for that was never agreed to: its new
     * capabilities, its hosts no agreed host covers, its new route lines,
     * and, only when there are any, the hosts its inserted content loads
     * from, the names it declares to import that were never agreed and the
     * ids of its AI tasks never agreed as they stand.
     *
     * @param  array{capabilities?: list<string>, hosts?: list<string>, routes?: list<string>, imports?: array<string, mixed>, csp?: array<string, list<string>>, aiTasks?: array<string, mixed>, downloads?: array{maxBytes: int}, peopleRead?: bool}  $consent
     *
     * @return array{capabilities: list<string>, hosts: list<string>, routes: list<string>, insertionHosts?: list<string>, imports?: array{options: list<string>, postTypes: array<string, list<string>>, userMeta: list<string>, termMeta: list<string>}, aiTasks?: list<string>, notices?: list<string>, permissions?: list<string>, requires?: list<string>, asks?: list<string>, accounts?: list<string>}
     */
    public static function added(array $consent, Manifest $manifest): array
    {
        $imports = self::importsAdded($consent, $manifest);
        $aiTasks = PluginAiTasks::added($consent['aiTasks'] ?? [], $manifest);
        $insertionHosts = self::insertionHostsAdded($consent, $manifest);
        $permissions = self::permissionsAdded($consent, $manifest);
        $notices = self::noticesAdded($consent, $manifest);
        $requires = self::requiresAdded($consent, $manifest);
        $asks = self::asksAdded($consent, $manifest);
        $accounts = self::accountsAdded($consent, $manifest);

        $capabilities = array_values(array_diff($manifest->capabilities(), $consent['capabilities'] ?? []));

        // Hosts from another setting, and larger files, are more of http, so the screen asks again under it (issue 1496).
        if ((self::hostsFromAdded($consent, $manifest) !== [] || self::downloadsAdded($consent, $manifest)) && ! in_array('http', $capabilities, true)) {
            $capabilities[] = 'http';
        }

        // people.read now covers invites and joins; an older grant asks again under it.
        if (self::peopleReadAdded($consent, $manifest) && ! in_array('people.read', $capabilities, true)) {
            $capabilities[] = 'people.read';
        }

        return [
            'capabilities' => $capabilities,
            'hosts' => array_values(array_filter($manifest->hosts(), fn (string $host): bool => ! HostPattern::anyCovers($consent['hosts'] ?? [], $host))),
            'routes' => array_values(array_diff(self::routeLines($manifest), $consent['routes'] ?? [])),
            ...($insertionHosts === [] ? [] : ['insertionHosts' => $insertionHosts]),
            ...($imports === [] ? [] : ['imports' => $imports]),
            ...($permissions === [] ? [] : ['permissions' => $permissions]),
            ...($aiTasks === [] ? [] : ['aiTasks' => $aiTasks]),
            ...($notices === [] ? [] : ['notices' => $notices]),
            ...($requires === [] ? [] : ['requires' => $requires]),
            ...($asks === [] ? [] : ['asks' => $asks]),
            ...($accounts === [] ? [] : ['accounts' => $accounts]),
        ];
    }

    /**
     * Whether people.read is asked for but was never agreed under the wider
     * meaning (invites, joins and owner names as well as writers). The plugin
     * still runs; only those surfaces wait for a new yes.
     *
     * @param  array{capabilities?: list<string>, peopleRead?: bool}  $consent
     */
    public static function peopleReadAdded(array $consent, Manifest $manifest): bool
    {
        return in_array('people.read', $manifest->capabilities(), true) && ! self::coversWiderPeopleRead($consent);
    }

    /**
     * Whether people.read was agreed under the wider meaning: invites, joins
     * and draft owner names. An older grant that only named writers has no
     * stamp and returns false.
     *
     * @param  array{peopleRead?: bool}  $consent
     */
    public static function coversWiderPeopleRead(array $consent): bool
    {
        return ($consent['peopleRead'] ?? false) === true;
    }

    /**
     * The permission lines (PluginPermissions::consentLines) the manifest
     * declares that were never agreed.
     *
     * @param  array{permissions?: list<string>}  $consent
     *
     * @return list<string>
     *
     * @since 1.0.0
     */
    public static function permissionsAdded(array $consent, Manifest $manifest): array
    {
        return array_values(array_diff(PluginPermissions::consentLines($manifest), (array) ($consent['permissions'] ?? [])));
    }

    /**
     * The kinds of notice declared that were never agreed to.
     *
     * @param  array<string, mixed>  $consent
     *
     * @return list<string>
     */
    private static function noticesAdded(array $consent, Manifest $manifest): array
    {
        return array_values(array_diff(self::declaredNotices($manifest), (array) ($consent['notices'] ?? [])));
    }

    /**
     * The providers whose connected accounts the manifest uses that were never
     * agreed to, by key.
     *
     * @param  array<string, mixed>  $consent
     *
     * @return list<string>
     *
     * @since 1.23.0
     */
    public static function accountsAdded(array $consent, Manifest $manifest): array
    {
        return array_values(array_diff(array_keys(DeclaredAccounts::of($manifest)), (array) ($consent['accounts'] ?? [])));
    }

    /**
     * The actions the manifest asks other plugins to do, as `code:action`,
     * that were never agreed to.
     *
     * @param  array<string, mixed>  $consent
     *
     * @return list<string>
     *
     * @since 1.20.0
     */
    public static function asksAdded(array $consent, Manifest $manifest): array
    {
        return array_values(array_diff(DeclaredActions::consentLines($manifest), (array) ($consent['asks'] ?? [])));
    }

    /**
     * The plugins required that were never agreed to.
     *
     * @param  array<string, mixed>  $consent
     *
     * @return list<string>
     */
    private static function requiresAdded(array $consent, Manifest $manifest): array
    {
        return array_values(array_diff(self::declaredRequires($manifest), (array) ($consent['requires'] ?? [])));
    }

    /**
     * Each declared public route as `METHOD path`, with `{code}` replaced by
     * the plugin's code and its condition, when it has one, in brackets, in
     * the file's order, then each root file it declares as `GET /name`. The
     * consent screen lists these, so a changed condition or a new root file
     * asks again too.
     *
     * @return list<string>
     *
     * @since 1.0.0
     */
    public static function routeLines(Manifest $manifest): array
    {
        $lines = [];

        foreach ($manifest->routes() as $raw) {
            $route = DeclaredRoute::fromManifest($manifest, $raw);

            if (! is_string($raw['method'] ?? null) || $route->path === '') {
                continue;
            }

            $lines[] = $route->consentLine();
        }

        foreach (RootFile::declaredIn($manifest) as $file) {
            $lines[] = $file->consentLine($manifest);
        }

        return $lines;
    }

    /**
     * The names the manifest declares to import, as the consent record keeps
     * them: without the importer class, and empty when it declares none.
     *
     * @return array{}|array{options: list<string>, postTypes: array<string, list<string>>, userMeta: list<string>, termMeta: list<string>}
     *
     * @since 1.0.0
     */
    public static function declaredImports(Manifest $manifest): array
    {
        $declared = $manifest->imports();
        unset($declared['importer']);

        return $declared['options'] === [] && $declared['postTypes'] === [] && $declared['userMeta'] === [] && $declared['termMeta'] === [] ? [] : $declared;
    }

    /**
     * The names agreed to import, as the consent record keeps them.
     *
     * @param  array{imports?: array<string, mixed>}  $consent
     *
     * @return array{importer: string, options: list<string>, postTypes: array<string, list<string>>, userMeta: list<string>, termMeta: list<string>}
     *
     * @since 1.0.0
     */
    public static function agreedImports(array $consent): array
    {
        return (new Manifest(['imports' => $consent['imports'] ?? []]))->imports();
    }

    /**
     * The names an import may hand the plugin: those its manifest declares
     * now that were also agreed to, the narrower of the two (I-349).
     *
     * @param  array{imports?: array<string, mixed>}  $consent
     *
     * @return array{options: list<string>, postTypes: array<string, list<string>>, userMeta: list<string>, termMeta: list<string>}
     *
     * @since 1.0.0
     */
    public static function imports(array $consent, Manifest $manifest): array
    {
        return self::splitImports($consent, $manifest)[0];
    }

    /**
     * @param  array{imports?: array<string, mixed>}  $consent
     *
     * @return array{}|array{options: list<string>, postTypes: array<string, list<string>>, userMeta: list<string>, termMeta: list<string>}
     */
    private static function importsAdded(array $consent, Manifest $manifest): array
    {
        $added = self::splitImports($consent, $manifest)[1];

        return $added['options'] === [] && $added['postTypes'] === [] && $added['userMeta'] === [] && $added['termMeta'] === [] ? [] : $added;
    }

    /**
     * The declared names split into those agreed and those never agreed.
     *
     * @param  array{imports?: array<string, mixed>}  $consent
     *
     * @return array{0: array{options: list<string>, postTypes: array<string, list<string>>, userMeta: list<string>, termMeta: list<string>}, 1: array{options: list<string>, postTypes: array<string, list<string>>, userMeta: list<string>, termMeta: list<string>}}
     */
    private static function splitImports(array $consent, Manifest $manifest): array
    {
        $declared = $manifest->imports();
        $agreed = self::agreedImports($consent);
        $kept = ['options' => [], 'postTypes' => [], 'userMeta' => [], 'termMeta' => []];
        $new = $kept;

        foreach (['options', 'userMeta', 'termMeta'] as $kind) {
            $kept[$kind] = array_values(array_intersect($declared[$kind], $agreed[$kind]));
            $new[$kind] = array_values(array_diff($declared[$kind], $agreed[$kind]));
        }

        foreach ($declared['postTypes'] as $type => $meta) {
            $agreedMeta = $agreed['postTypes'][$type] ?? null;

            if ($agreedMeta === null) {
                $new['postTypes'][$type] = $meta;

                continue;
            }

            $kept['postTypes'][$type] = array_values(array_intersect($meta, $agreedMeta));

            if (array_diff($meta, $agreedMeta) !== []) {
                $new['postTypes'][$type] = array_values(array_diff($meta, $agreedMeta));
            }
        }

        return [$kept, $new];
    }
}
