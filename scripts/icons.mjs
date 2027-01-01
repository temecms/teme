// Writes resources/data/icons.json: the shapes of every Lucide icon the admin's
// icon picker offers, under the same names, so the site can draw one with no
// script. Run `npm run icons` after lucide-react changes; IconsTest fails until
// it is. Lucide is under the ISC licence, which the file carries.
import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { pathToFileURL } from 'node:url';

const root = join(import.meta.dirname, '..');
const lucide = dirname(
    createRequire(import.meta.url).resolve('lucide-react/package.json'),
);
const { version } = JSON.parse(
    readFileSync(join(lucide, 'package.json'), 'utf8'),
);
const icons = join(lucide, 'dist/esm/icons');

/** As resources/js/lib/lucide-icons.ts names them, which is what is stored. */
const storedName = (key) =>
    key
        .replace(/([a-z0-9])([A-Z])/g, '$1-$2')
        .replace(/([A-Z])([A-Z][a-z])/g, '$1-$2')
        .toLowerCase();

const shape = ([tag, { key: _key, ...attributes }]) =>
    `<${tag}${Object.entries(attributes)
        .map(([name, value]) => ` ${name}="${value}"`)
        .join('')}/>`;

const index = readFileSync(join(icons, 'index.js'), 'utf8');
const found = new Map();

for (const [, key, file] of index.matchAll(
    /default as (\w+) } from '\.\/([^']+)'/g,
)) {
    const { __iconNode } = await import(pathToFileURL(join(icons, file)).href);
    found.set(storedName(key), __iconNode.map(shape).join(''));
}

const lines = [...found]
    .sort(([left], [right]) => (left < right ? -1 : 1))
    .map(
        ([name, shapes]) =>
            `    ${JSON.stringify(name)}: ${JSON.stringify(shapes)}`,
    );
const licence = readFileSync(join(lucide, 'LICENSE'), 'utf8').trim();

// One icon on each line: Icons.php reads the one line it needs.
writeFileSync(
    join(root, 'resources/data/icons.json'),
    `{\n${[
        `    "_version": ${JSON.stringify(version)}`,
        `    "_licence": ${JSON.stringify(licence)}`,
        ...lines,
    ].join(',\n')}\n}\n`,
);

console.log(`Wrote ${lines.length} icons from Lucide ${version}.`);
