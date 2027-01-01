/** An item of a type that nests, with those under it, as TreeRows gives it. */
export type TreeNode = {
    id: string;
    title: string;
    slug: string;
    status: string;
    /** Null for the site's default language. */
    language: string | null;
    /** Its address on the site; null when readers can't open it. */
    address: string | null;
    children: TreeNode[];
};

/** Where an item is: the list it is in, its place there, and what it is under, the outermost first. */
export type TreeSpot = {
    node: TreeNode;
    list: TreeNode[];
    at: number;
    parents: TreeNode[];
};

/** Where an item goes: under which (null for the top level), and first, last or right after another. */
export type TreeMove = { parent: string | null; after: string };

/** The moves of the menu and of the handle's arrow keys; each is null when there is nowhere to go. */
export type TreeMoves = Record<'up' | 'down' | 'into' | 'out', TreeMove | null>;

/** How many items sit under one, at every depth. */
export const under = (node: TreeNode): number =>
    node.children.reduce((total, child) => total + 1 + under(child), 0);

/** Whether the node or anything under it has these words in its title. */
export const matches = (node: TreeNode, words: string): boolean =>
    node.title.toLowerCase().includes(words) ||
    node.children.some((child) => matches(child, words));

/** Every node that has children, at every depth. */
export const parentIds = (nodes: TreeNode[]): string[] =>
    nodes.flatMap((node) =>
        node.children.length > 0 ? [node.id, ...parentIds(node.children)] : [],
    );

/** Where the item is, or null when it is not in the tree. */
export function spotOf(
    nodes: TreeNode[],
    id: string,
    parents: TreeNode[] = [],
): TreeSpot | null {
    for (const [at, node] of nodes.entries()) {
        if (node.id === id) {
            return { node, list: nodes, at, parents };
        }

        const found = spotOf(node.children, id, [...parents, node]);

        if (found !== null) {
            return found;
        }
    }

    return null;
}

/** The ID of what the item is under, or null at the top level. */
export const parentOf = (spot: TreeSpot): string | null =>
    spot.parents.at(-1)?.id ?? null;

/** Whether the item is the other, or anywhere above it. */
export const isWithin = (node: TreeNode, id: string): boolean =>
    node.id === id || node.children.some((child) => isWithin(child, id));

/** Where the item can go from where it is. */
export function movesOf(spot: TreeSpot): TreeMoves {
    const { list, at, parents } = spot;
    const parent = parentOf(spot);
    const above = list[at - 1];

    return {
        up: at === 0 ? null : { parent, after: list[at - 2]?.id ?? 'first' },
        down:
            at === list.length - 1 ? null : { parent, after: list[at + 1].id },
        // Under the item right above it, after those already there.
        into: above === undefined ? null : { parent: above.id, after: 'last' },
        // Beside the item it is under, right after it.
        out:
            parent === null
                ? null
                : { parent: parents.at(-2)?.id ?? null, after: parent },
    };
}

/** Where dropping the item on another puts it; null when it is there already or may not go there. */
export function dropOn(
    nodes: TreeNode[],
    id: string,
    target: string,
    how: 'before' | 'after' | 'in',
): TreeMove | null {
    const from = spotOf(nodes, id);
    const to = spotOf(nodes, target);

    if (from === null || to === null || isWithin(from.node, target)) {
        return null;
    }

    if (how === 'in') {
        return to.node.children.at(-1)?.id === id
            ? null
            : { parent: target, after: 'last' };
    }

    const others = to.list.filter((node) => node.id !== id);
    const place = others.findIndex((node) => node.id === target);
    const at = how === 'after' ? place + 1 : place;

    if (from.list === to.list && from.at === at) {
        return null;
    }

    return { parent: parentOf(to), after: others[at - 1]?.id ?? 'first' };
}

/**
 * The address the item would have under the other (null for the top level),
 * worked out from the one it has; null when it can't be told here, as for an
 * item with no address yet or a home page.
 */
export function addressUnder(
    nodes: TreeNode[],
    id: string,
    parent: string | null,
): string | null {
    const spot = spotOf(nodes, id);

    if (spot === null || spot.node.address === null) {
        return null;
    }

    // Only the ones readers can open are part of an address.
    const chain = (above: TreeNode[]): string =>
        above
            .filter((node) => node.address !== null)
            .map((node) => `${node.slug}/`)
            .join('');
    const own = `/${chain(spot.parents)}${spot.node.slug}/`;

    if (!spot.node.address.endsWith(own)) {
        return null;
    }

    const to = parent === null ? null : spotOf(nodes, parent);

    return `${spot.node.address.slice(0, -own.length)}/${chain(to === null ? [] : [...to.parents, to.node])}${spot.node.slug}/`;
}
