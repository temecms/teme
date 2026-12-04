/**
 * The websites a Custom HTML card names, by kind (issue 883), as its
 * settings show them and write them back. Hosts kept from before kinds,
 * in `origins`, join every kind; they stay there, as they were, while every
 * kind still lists them, so an old card never meets the newer rules for
 * hosts nobody changed.
 */

/** Each kind a card may name websites for, in the order its fields show. */
export const KINDS = [
    'script',
    'connect',
    'frame',
    'img',
    'style',
    'font',
    'media',
    'form',
] as const;

/** The hosts in a list a card keeps, leaving out anything else. */
export function hostsOf(value: unknown): string[] {
    return Array.isArray(value)
        ? value.filter((host): host is string => typeof host === 'string')
        : [];
}

/**
 * Each kind's websites as the card shows them: those it names for the
 * kind, then the hosts kept from before kinds, which join every kind.
 */
export function websitesOf(
    attrs: Record<string, unknown>,
): Record<string, string[]> {
    const named =
        typeof attrs.websites === 'object' &&
        attrs.websites !== null &&
        !Array.isArray(attrs.websites)
            ? (attrs.websites as Record<string, unknown>)
            : {};
    const kept = hostsOf(attrs.origins);

    return Object.fromEntries(
        KINDS.map((kind) => [
            kind,
            [...new Set([...hostsOf(named[kind]), ...kept])],
        ]),
    );
}

/** A kind's lines as typed, made the hosts a card keeps. */
export function linesToHosts(lines: string): string[] {
    return lines
        .split('\n')
        .map((host) => host.trim())
        .filter((host) => host !== '');
}

/**
 * What a card keeps from each kind's lines: a host kept from before stays
 * in `origins` while every kind still lists it; the rest are each kind's
 * own websites, a kind with none left out.
 */
export function cardWebsites(
    lines: Record<string, string>,
    kept: string[],
): { origins: string[]; websites: Record<string, string[]> } {
    const hosts = Object.fromEntries(
        KINDS.map((kind) => [kind, linesToHosts(lines[kind] ?? '')]),
    );
    const origins = kept.filter((host) =>
        KINDS.every((kind) => hosts[kind].includes(host)),
    );

    return {
        origins,
        websites: Object.fromEntries(
            KINDS.map(
                (kind) =>
                    [
                        kind,
                        hosts[kind].filter((host) => !origins.includes(host)),
                    ] as const,
            ).filter(([, listed]) => listed.length > 0),
        ),
    };
}
