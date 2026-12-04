/**
 * Tests for a Custom HTML card's websites by kind (issue 883). Run with:
 *   node --import ./tests/Fixtures/editor-hooks.mjs resources/js/components/editor/cards/site-code-websites.test.mjs
 */
import { cardWebsites, KINDS, websitesOf } from './site-code-websites.ts';

let failed = 0;

function check(name, ok) {
    if (ok) {
        console.log(`ok - ${name}`);
    } else {
        failed += 1;
        console.error(`not ok - ${name}`);
    }
}

const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

// An old card: one host kept from before kinds, which joins every kind.
const old = { origins: ['*.cloudfront.net'], websites: [] };
const shown = websitesOf(old);
check(
    'an old card shows its host under every kind',
    KINDS.every((kind) => same(shown[kind], ['*.cloudfront.net'])),
);

// The person adds a website under Scripts and touches nothing else.
const lines = Object.fromEntries(
    Object.entries(shown).map(([kind, hosts]) => [kind, hosts.join('\n')]),
);
lines.script = '*.cloudfront.net\ntag.adnet.example';
const kept = cardWebsites(lines, old.origins);
check(
    'the old host stays where it was, among the hosts kept from before',
    same(kept.origins, ['*.cloudfront.net']),
);
check(
    'only the new website is named by kind',
    same(kept.websites, { script: ['tag.adnet.example'] }),
);

// The person removes the old host from Frames: it is now each other kind's own.
lines.frame = '';
const changed = cardWebsites(lines, kept.origins);
check(
    'a host removed from one kind leaves the hosts kept from before',
    same(changed.origins, []),
);
check(
    'and stays named under the kinds that still list it',
    same(changed.websites.img, ['*.cloudfront.net']) &&
        changed.websites.frame === undefined,
);

// A new card names websites by kind only.
check(
    'a new card keeps nothing from before',
    same(cardWebsites({ connect: 'bid.adnet.example\n\n' }, []), {
        origins: [],
        websites: { connect: ['bid.adnet.example'] },
    }),
);

if (failed > 0) {
    process.exitCode = 1;
} else {
    console.log('All site-code-websites tests passed.');
}
