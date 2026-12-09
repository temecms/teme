import { defineConfig } from 'vite';
import temePlugin from './vendor/teme/contracts/vite/teme-plugin.js';

// Builds resources/admin/page.jsx to dist/page.js, with the admin's React and kit left out.
export default defineConfig({
    ...temePlugin({ entry: 'resources/admin/page.jsx', fileName: 'page' }),
    esbuild: { jsx: 'automatic' },
});
