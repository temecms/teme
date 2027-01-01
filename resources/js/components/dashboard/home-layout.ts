/** A panel's place on Home: its key, its section, and its size. */
export type PanelSize = 'small' | 'medium' | 'large' | 'full';
export type Layout = {
    order: string[];
    hidden: string[];
    sizes: Record<string, PanelSize>;
    /** Two columns, as Home starts: a small panel stands at the side. Without it, the grid of a Home arranged before them (issue 1900). */
    columns?: boolean;
};
export type Section = 'core' | 'plugins';
export type Column = 'main' | 'side';

/** The section a panel sits in: core's own, or From plugins (I-200). */
export function sectionOf(owner: string): Section {
    return owner === 'core' ? 'core' : 'plugins';
}

/** The column a panel stands in on the two-column Home: its size says so. */
export function columnOf(layout: Layout, key: string): Column {
    return layout.sizes[key] === 'small' ? 'side' : 'main';
}

/** The shown keys of one section, in the person's order. */
export function shownIn(
    layout: Layout,
    owners: Record<string, string>,
    section: Section,
): string[] {
    return layout.order.filter(
        (key) =>
            key in owners &&
            sectionOf(owners[key]) === section &&
            !layout.hidden.includes(key),
    );
}

/** The shown keys a panel moves among: its section's, and its column's where Home has two. */
export function peersOf(
    layout: Layout,
    owners: Record<string, string>,
    key: string,
): string[] {
    const shown = shownIn(layout, owners, sectionOf(owners[key]));

    return layout.columns === true
        ? shown.filter((k) => columnOf(layout, k) === columnOf(layout, key))
        : shown;
}

/**
 * Moves a panel to `index` among the shown panels it stands with, and
 * returns the new order. Hidden panels and the others keep their places in
 * the order, so showing a panel again puts it back where it was.
 */
export function moveTo(
    layout: Layout,
    owners: Record<string, string>,
    key: string,
    index: number,
): string[] {
    const shown = peersOf(layout, owners, key);
    const from = shown.indexOf(key);
    const to = Math.max(0, Math.min(index, shown.length - 1));

    if (from === -1 || from === to) {
        return layout.order;
    }

    const next = shown.filter((k) => k !== key);
    next.splice(to, 0, key);

    // Write the group's new sequence back into the slots its shown panels held.
    const slots = layout.order
        .map((k, i) => (shown.includes(k) ? i : -1))
        .filter((i) => i !== -1);
    const order = [...layout.order];
    slots.forEach((slot, i) => {
        order[slot] = next[i];
    });

    return order;
}

/** One step earlier (-1) or later (+1); the same order at either end. */
export function moveBy(
    layout: Layout,
    owners: Record<string, string>,
    key: string,
    step: -1 | 1,
): string[] {
    return moveTo(
        layout,
        owners,
        key,
        peersOf(layout, owners, key).indexOf(key) + step,
    );
}

/**
 * The layout after a panel is dropped before or after another. Dropped in
 * the other column, it takes that column's size: small at the side, and in
 * the main one its declared size, or large when that is small.
 */
export function dropOn(
    layout: Layout,
    owners: Record<string, string>,
    declared: Record<string, PanelSize>,
    key: string,
    target: string,
    after: boolean,
): Layout {
    const crosses =
        layout.columns === true &&
        columnOf(layout, key) !== columnOf(layout, target);
    const size = !crosses
        ? layout.sizes[key]
        : columnOf(layout, target) === 'side'
          ? 'small'
          : declared[key] === 'small'
            ? 'large'
            : declared[key];
    const placed = crosses
        ? { ...layout, sizes: { ...layout.sizes, [key]: size } }
        : layout;
    const shown = peersOf(placed, owners, key);
    const from = shown.indexOf(key);
    const at = shown.indexOf(target);

    if (from === -1 || at === -1) {
        return layout;
    }

    const to = after ? at + 1 : at;

    return {
        ...placed,
        order: moveTo(placed, owners, key, from < to ? to - 1 : to),
    };
}

/** The preferences to save for a layout: sizes only where they differ from the declared one. */
export function toPreferences(
    layout: Layout,
    declared: Record<string, PanelSize>,
): {
    'dashboard.order': string[];
    'dashboard.hidden': string[];
    'dashboard.sizes': string[];
    'dashboard.columns'?: boolean;
} {
    return {
        'dashboard.order': layout.order,
        'dashboard.hidden': layout.hidden,
        'dashboard.sizes': Object.entries(layout.sizes)
            .filter(([key, size]) => declared[key] !== size)
            .map(([key, size]) => `${key}:${size}`),
        ...(layout.columns === true ? { 'dashboard.columns': true } : {}),
    };
}
