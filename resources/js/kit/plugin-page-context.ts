import { createContext } from 'react';
import type { PluginPage } from './use-plugin-page';

/**
 * What usePluginPage answers inside a spot of the editor (issue 1362): the
 * data and the actions of the part drawn there. Null on a page of the
 * plugin's own, which reads the page's props.
 */
export const PluginPageContext = createContext<PluginPage<unknown> | null>(
    null,
);
