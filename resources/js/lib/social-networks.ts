import data from '../../data/social-networks.json';

/** A network's name and its icon's outline, on a 24 by 24 grid. */
export type Network = { name: string; path: string };

const NETWORKS = data as Record<string, Network>;

/** The hosts each network lives at, as the server knows them (SocialNetwork). */
const HOSTS: Record<string, string[]> = {
    mastodon: [
        'mastodon.social',
        'mastodon.online',
        'mastodon.world',
        'fosstodon.org',
        'hachyderm.io',
        'mstdn.social',
        'infosec.exchange',
    ],
    bluesky: ['bsky.app', 'bsky.social'],
    x: ['x.com', 'twitter.com'],
    facebook: ['facebook.com', 'fb.com', 'fb.me'],
    instagram: ['instagram.com'],
    linkedin: ['linkedin.com'],
    youtube: ['youtube.com', 'youtu.be'],
    github: ['github.com'],
    threads: ['threads.net', 'threads.com'],
    tiktok: ['tiktok.com'],
    whatsapp: ['whatsapp.com', 'wa.me'],
    telegram: ['t.me', 'telegram.me'],
    pinterest: ['pinterest.com', 'pin.it'],
};

/** An address's host, without www; empty for one that isn't whole yet. */
export function hostOf(address: string): string {
    try {
        return new URL(address).hostname.toLowerCase().replace(/^www\./, '');
    } catch {
        return '';
    }
}

/** The network an address is at, or the plain link's icon under its host's name. */
export function networkOf(address: string): Network {
    const host = hostOf(address);
    const key = Object.keys(HOSTS).find((network) =>
        HOSTS[network].some(
            (known) => host === known || host.endsWith(`.${known}`),
        ),
    );

    return key === undefined
        ? { name: host, path: NETWORKS.link.path }
        : NETWORKS[key];
}
