// Prints which of these names lucideIcon() finds no icon for, for one JSON
// file of { names }, for PluginIconsTest. Node strips the TypeScript types
// itself; lucide-icons.ts imports only lucide-react.
import { readFileSync } from 'node:fs';
import { lucideIcon } from '../../resources/js/lib/lucide-icons.ts';

const { names } = JSON.parse(readFileSync(process.argv[2], 'utf8'));

process.stdout.write(JSON.stringify(names.filter((name) => lucideIcon(name) === undefined)));
