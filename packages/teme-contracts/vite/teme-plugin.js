/**
 * The Vite preset for a plugin's own admin pages (issue 821): it marks the names the admin
 * shares as external, so a built page imports the admin's own React and kit instead of
 * bundling them, and builds one ES module with no chunks. It has no dependencies, so a
 * plugin's build needs none beyond Vite itself.
 *
 * Usage, in a plugin's vite.config.js:
 *
 *     import { defineConfig } from 'vite';
 *     import temePlugin from './vendor/teme/contracts/vite/teme-plugin.js';
 *     export default defineConfig(temePlugin({ entry: 'resources/admin/page.jsx', fileName: 'page' }));
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

/** The names a plugin's page imports from the admin, never bundled (the admin's import map resolves them). */
export const SHARED = [
    'react',
    'react-dom',
    'react/jsx-runtime',
    '@inertiajs/react',
    '@teme/kit',
];

/**
 * The Vite configuration for one page: an ES module at dist/{fileName}.js, its shared names external.
 *
 * @param {{ entry: string, fileName?: string, outDir?: string }} options
 */
export default function temePlugin({
    entry,
    fileName = 'page',
    outDir = 'dist',
}) {
    return {
        build: {
            outDir,
            emptyOutDir: false,
            lib: {
                entry,
                formats: ['es'],
                fileName: () => `${fileName}.js`,
            },
            rollupOptions: {
                external: (id) => SHARED.includes(id),
                output: { inlineDynamicImports: true },
            },
        },
    };
}
