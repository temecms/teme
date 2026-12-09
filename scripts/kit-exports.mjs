// Writes resources/js/kit/exports.json: the named exports of the modules the admin
// shares with a plugin's own pages (issue 821). Run it after a change to the kit or
// to a shared package's version: `node scripts/kit-exports.mjs`.
//
// The kit's names are read from resources/js/kit/index.ts; each package's names are
// read from the package itself, so a plugin's named import never misses a name.

import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const require = createRequire(join(root, 'package.json'));

const kitSource = readFileSync(join(root, 'resources/js/kit/index.ts'), 'utf8');
const kitNames = [];

for (const [, block] of kitSource.matchAll(/export\s*\{([^}]*)\}\s*from/g)) {
    for (const part of block.split(',')) {
        const name = part.trim().replace(/^type\s+/, '');

        if (name !== '' && !kitNames.includes(name)) {
            kitNames.push(name);
        }
    }
}

const inertia = await import('@inertiajs/react');

const exports = {
    react: ['default', ...Object.keys(require('react'))],
    'react-dom': ['default', ...Object.keys(require('react-dom'))],
    'react-jsx-runtime': Object.keys(require('react/jsx-runtime')),
    inertia: Object.keys(inertia),
    kit: [...kitNames, 'toast'].filter(
        (name, index, all) => all.indexOf(name) === index,
    ),
};

writeFileSync(
    join(root, 'resources/js/kit/exports.json'),
    `${JSON.stringify(exports, null, 4)}\n`,
);
console.log(
    `kit exports: ${Object.entries(exports)
        .map(([module, names]) => `${module} ${names.length}`)
        .join(', ')}`,
);
