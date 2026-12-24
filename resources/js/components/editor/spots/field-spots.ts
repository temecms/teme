import { createContext } from 'react';
import type {
    PluginEditor,
    PluginSpotEntry,
} from '@/components/plugins/spot-props';

/** The controls plugins draw for their own fields, and the article they are in (issue 1362). */
export const FieldSpots = createContext<{
    spots: PluginSpotEntry[];
    editor: PluginEditor | null;
}>({ spots: [], editor: null });
