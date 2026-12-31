import type { ReactNode } from 'react';
import { ScrollArea } from '@/components/ui/scroll-area';

/**
 * The full-screen workspace (docs/architecture/design-system.md, section 5):
 * a layer over the admin with its own top bar, a column on the left that
 * scrolls on its own with a foot bar under it, and the rest of the window
 * for what the person is working on. Below 1024px the two stack.
 */
export function Workspace({
    top,
    side,
    foot,
    label,
    children,
}: {
    /** The bar across the top. */
    top: ReactNode;
    /** The left column's body, which scrolls. */
    side: ReactNode;
    /** The bar under the left column. */
    foot: ReactNode;
    /** The pane's name: it scrolls on a phone and may hold nothing to focus, so the keyboard reaches the pane itself. */
    label: string;
    /** The pane beside it. */
    children: ReactNode;
}) {
    return (
        <div
            data-test="workspace"
            className="bg-page fixed inset-0 z-(--z-workspace) flex flex-col"
        >
            {top}
            <div className="flex min-h-0 flex-1 max-lg:flex-col">
                <div className="border-edge flex min-h-0 w-full flex-col border-r max-lg:max-h-1/2 lg:w-(--rail-w)">
                    <ScrollArea className="min-h-0 flex-1">{side}</ScrollArea>
                    {foot}
                </div>
                <ScrollArea
                    axis="both"
                    label={label}
                    className="min-h-0 min-w-0 flex-1 focus-visible:-outline-offset-2"
                >
                    {children}
                </ScrollArea>
            </div>
        </div>
    );
}
