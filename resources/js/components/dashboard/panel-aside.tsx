import { createContext, useContext, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

/** The place at the end of a Home panel's heading; null while Customise's controls stand there. */
export const PanelAsidePlace = createContext<HTMLElement | null>(null);

/**
 * What a panel's body puts at the end of its heading, such as the Readers
 * panel's 7 or 28 days: the body holds the choice, the frame its place.
 */
export function PanelAside({ children }: { children: ReactNode }) {
    const place = useContext(PanelAsidePlace);

    return place === null ? null : createPortal(children, place);
}
