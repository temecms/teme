import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { RadioGroup, RadioGroupChoice } from '@/components/ui/radio-group';
import { __ } from '@/lib/i18n';
import { addressUnder, parentOf, spotOf } from '@/lib/page-tree';
import type { TreeNode } from '@/lib/page-tree';
import { shownTitle } from '@/lib/titles';

/** The value of the choice for the top level, which is no page. */
const TOP = 'top';

/**
 * "Move under…" of the tree (issue 57): every page this one may go under, as
 * the tree has them, and what becomes of its address, before it is moved.
 */
export function MoveUnderDialog({
    nodes,
    node,
    addressFollows,
    onClose,
    onMove,
}: {
    nodes: TreeNode[];
    node: TreeNode;
    /** Whether an address is its parents' and then its own last part, so the new one can be shown. */
    addressFollows: boolean;
    onClose: () => void;
    onMove: (parent: string | null) => void;
}) {
    const spot = spotOf(nodes, node.id);
    const now = spot === null ? null : parentOf(spot);
    const [chosen, setChosen] = useState(now ?? TOP);
    const parent = chosen === TOP ? null : chosen;
    const address = addressFollows
        ? addressUnder(nodes, node.id, parent)
        : null;

    // Drawn as the tree is, each level a step in. A page and what is under it share a language.
    const choices = (siblings: TreeNode[]): ReactNode => {
        const offered = siblings.filter(
            (each) => each.id !== node.id && each.language === node.language,
        );

        return offered.length === 0 ? null : (
            <div className="grid gap-3 ps-5">
                {offered.map((each) => (
                    <Fragment key={each.id}>
                        <RadioGroupChoice
                            id={`move-under-${each.id}`}
                            value={each.id}
                            label={shownTitle(each.title)}
                        />
                        {choices(each.children)}
                    </Fragment>
                ))}
            </div>
        );
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <ResponsiveDialogContent
                size="sm"
                data-test="move-under-dialog"
                aria-describedby="move-under-address"
            >
                <DialogHeader>
                    <DialogTitle>
                        {__('Move “:title” under…', {
                            title: shownTitle(node.title),
                        })}
                    </DialogTitle>
                </DialogHeader>
                <RadioGroup
                    value={chosen}
                    onValueChange={setChosen}
                    aria-label={__('Under which page')}
                    className="grid gap-3"
                >
                    <RadioGroupChoice
                        id="move-under-top"
                        value={TOP}
                        label={__('No page: the top level')}
                    />
                    {choices(nodes)}
                </RadioGroup>
                <DialogFooter className="grid gap-3 sm:grid">
                    <p
                        id="move-under-address"
                        role="status"
                        className="text-small text-ink-2 wrap-anywhere"
                    >
                        {node.address === null
                            ? __(
                                  'It has no address yet. Publishing gives it one.',
                              )
                            : address === node.address ||
                                chosen === (now ?? TOP)
                              ? __('Its address stays the same.')
                              : address !== null
                                ? __(
                                      'Its address becomes :address. The old one leads there.',
                                      { address },
                                  )
                                : __(
                                      'Its address may change. The old one leads to the new one.',
                                  )}
                    </p>
                    <div className="flex justify-end gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="neutral">
                                {__('Cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            disabled={chosen === (now ?? TOP)}
                            onClick={() => onMove(parent)}
                        >
                            {__('Move')}
                        </Button>
                    </div>
                </DialogFooter>
            </ResponsiveDialogContent>
        </Dialog>
    );
}
