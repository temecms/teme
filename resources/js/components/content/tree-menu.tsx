import { Link } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import {
    ResponsiveMenu,
    ResponsiveMenuContent,
    ResponsiveMenuItem,
    ResponsiveMenuSeparator,
    ResponsiveMenuTrigger,
} from '@/components/patterns/responsive-menu';
import { Button } from '@/components/ui/button';
import { DropdownMenuContent } from '@/components/ui/dropdown-menu';
import { __ } from '@/lib/i18n';
import type { TreeMove, TreeMoves, TreeSpot } from '@/lib/page-tree';
import { shownTitle } from '@/lib/titles';
import { edit as contentEdit } from '@/routes/content';

/**
 * A page's "…" in the tree (issue 57): each move said in words, for whoever
 * doesn't drag, then the page in the editor and on the site.
 */
export function TreeMenu({
    spot,
    moves,
    canMove,
    canOrder,
    onMove,
    onMoveUnder,
}: {
    spot: TreeSpot;
    moves: TreeMoves;
    canMove: boolean;
    /** Whether every page is here, so that one may be put before or after another. */
    canOrder: boolean;
    onMove: (move: TreeMove) => void;
    onMoveUnder: () => void;
}) {
    const { node, list, at, parents } = spot;
    const above = list[at - 1];
    const parent = parents.at(-1);
    const label = __('More for :title', { title: shownTitle(node.title) });
    const item = (words: string, move: TreeMove | null) => (
        <ResponsiveMenuItem
            disabled={move === null}
            onSelect={() => move !== null && onMove(move)}
        >
            {words}
        </ResponsiveMenuItem>
    );

    return (
        <ResponsiveMenu modal={false}>
            <ResponsiveMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-label={label}
                    data-tree="more"
                    className="text-ink-3"
                >
                    <MoreHorizontal aria-hidden="true" />
                </Button>
            </ResponsiveMenuTrigger>
            <ResponsiveMenuContent
                title={label}
                align="end"
                renderDesktop={(children) => (
                    <DropdownMenuContent align="end">
                        {children}
                    </DropdownMenuContent>
                )}
            >
                {canMove && canOrder && (
                    <>
                        {item(__('Move up'), moves.up)}
                        {item(__('Move down'), moves.down)}
                        {above !== undefined &&
                            item(
                                __('Put it under “:title”', {
                                    title: shownTitle(above.title),
                                }),
                                moves.into,
                            )}
                        {parent !== undefined &&
                            item(
                                __('Take it out of “:title”', {
                                    title: shownTitle(parent.title),
                                }),
                                moves.out,
                            )}
                    </>
                )}
                {canMove && (
                    <>
                        <ResponsiveMenuItem onSelect={onMoveUnder}>
                            {__('Move under…')}
                        </ResponsiveMenuItem>
                        <ResponsiveMenuSeparator />
                    </>
                )}
                <ResponsiveMenuItem asChild>
                    <Link href={contentEdit(node.id).url}>{__('Edit')}</Link>
                </ResponsiveMenuItem>
                {node.address !== null && (
                    <ResponsiveMenuItem asChild>
                        <a href={node.address}>{__('View')}</a>
                    </ResponsiveMenuItem>
                )}
            </ResponsiveMenuContent>
        </ResponsiveMenu>
    );
}
