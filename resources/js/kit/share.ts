/**
 * Puts the admin's own React, react-dom, the JSX runtime, Inertia and the kit on
 * one frozen object before any plugin's page loads (issue 821). The admin's
 * import map names each one, and each `/admin/_kit/{file}.js` module re-exports
 * its entry, so a plugin never bundles a second React.
 *
 * @package Teme
 * @since   1.21.0
 * @license MIT
 */

import * as Inertia from '@inertiajs/react';
import * as kit from '@/kit';
import * as React from 'react';
import * as ReactDOM from 'react-dom';
import * as jsxRuntime from 'react/jsx-runtime';

declare global {
    // eslint-disable-next-line no-var
    var __TEME_KIT__: Readonly<Record<string, unknown>> | undefined;
}

/** Shares the admin's modules once: a second call keeps the first object. */
export function shareKit(): void {
    if (globalThis.__TEME_KIT__ !== undefined) {
        return;
    }

    globalThis.__TEME_KIT__ = Object.freeze({
        react: React,
        'react-dom': ReactDOM,
        'react-jsx-runtime': jsxRuntime,
        inertia: Inertia,
        kit,
    });
}
