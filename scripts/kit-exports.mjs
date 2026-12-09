// Writes resources/js/kit/exports.json: the named exports of the modules the admin
// shares with a plugin's own pages (issue 821). Run it after a change to the kit or
// to a shared package's version: `node scripts/kit-exports.mjs`. With `--check` it
// writes nothing and exits 1 when the file differs from the kit (CI runs it).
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

const exportsPath = join(root, 'resources/js/kit/exports.json');
const summary = `kit exports: ${Object.entries(exports)
    .map(([module, names]) => `${module} ${names.length}`)
    .join(', ')}`;

if (process.argv.includes('--check')) {
    // Compare the parsed lists, so the file's layout (formatted by vp) never matters.
    const committed = JSON.parse(readFileSync(exportsPath, 'utf8'));
    const differences = [];

    for (const module of new Set([
        ...Object.keys(exports),
        ...Object.keys(committed),
    ])) {
        const wanted = exports[module] ?? [];
        const have = committed[module] ?? [];

        for (const name of wanted.filter((name) => !have.includes(name))) {
            differences.push(`+ ${module}: ${name}`);
        }

        for (const name of have.filter((name) => !wanted.includes(name))) {
            differences.push(`- ${module}: ${name}`);
        }
    }

    if (differences.length > 0) {
        console.error(differences.join('\n'));
        console.error(
            'resources/js/kit/exports.json is out of date. Run `node scripts/kit-exports.mjs` and commit the result.',
        );
        process.exit(1);
    }

    console.log(`${summary}; the file matches the kit.`);
} else {
    writeFileSync(exportsPath, `${JSON.stringify(exports, null, 4)}\n`);
    console.log(summary);
}
