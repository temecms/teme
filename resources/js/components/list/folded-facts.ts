import { createContext } from 'react';

/**
 * What a row's folded columns say (issue 1364), one line for its title cell
 * to draw under the title; empty when every column has room.
 */
export const FoldedFacts = createContext('');
