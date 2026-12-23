/**
 * What comes across: each kind with its count, and when choosing, a tick to
 * leave it behind (issue 656).
 */

import { useEffect, useMemo, useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { __ } from '@/lib/i18n';
import { CategoryChoice, postsIn } from '@/components/import/category-choice';
import type { ImportCategory, ImportKindRow } from '@/types/import';

/** The kind whose row holds the choice of categories. */
const POSTS = 'posts';

/** Plain words under an unticked row: what that does to the rest. */
function effectOf(key: string): string {
    switch (key) {
        case 'posts':
        case 'pages':
            return __(
                'Their old addresses answer “not found” after the switch. Links to them in other items stay as links to the old site.',
            );
        case 'media':
            return __(
                'Pictures stay on the old site as links; featured images keep showing from there.',
            );
        case 'categories':
        case 'tags':
            return __(
                'Posts come without them, and their old addresses get no redirect.',
            );
        case 'people':
            return __(
                'Every item belongs to the person chosen under “Items whose author is gone”.',
            );
        case 'comments':
            return __('Comments are not brought across.');
        case 'menus':
            return __('Menus are not brought across.');
        case 'redirects':
            return __('Redirect rules are not brought across.');
        case 'settings':
            return __('Site settings are not brought across.');
        default:
            return __('These are not brought across.');
    }
}

/** A custom type or taxonomy Teme has: always brought, so it has no tick. */
function isFixed(key: string): boolean {
    return key.startsWith('type.') || key.startsWith('taxonomy.');
}

/** What stands for a kind's count when only what the chosen posts use comes. */
function usedOnly(key: string): string | null {
    switch (key) {
        case 'media':
        case 'categories':
        case 'tags':
            return __('only what’s used');
        case 'people':
        case 'comments':
            return __('only theirs');
        default:
            return null;
    }
}

/**
 * Shared list of kinds for the plan and Choose: ticks when selectable,
 * yellow lines under unticked rows, and a summary of what is left behind.
 */
export function KindList({
    kinds,
    left: initialLeft = [],
    selectable = false,
    name = 'left',
    inputs = true,
    onLeftChange,
    categories = [],
    chosen = null,
    onChosenChange,
}: {
    kinds: ImportKindRow[];
    left?: string[];
    selectable?: boolean;
    name?: string;
    /** Whether the list draws its own hidden left[] inputs; off when a form elsewhere sends them. */
    inputs?: boolean;
    onLeftChange?: (left: string[]) => void;
    /** The old site's categories, to bring only some posts; empty for no such choice. */
    categories?: ImportCategory[];
    /** The categories ticked, or null for every one. */
    chosen?: string[] | null;
    onChosenChange?: (chosen: string[] | null) => void;
}) {
    const [left, setLeft] = useState<string[]>(initialLeft);

    useEffect(() => {
        setLeft(initialLeft);
    }, [initialLeft.join('|')]);

    const forcedComments = left.includes('posts') && left.includes('pages');

    const effective = useMemo(() => {
        if (forcedComments && !left.includes('comments')) {
            return [...left, 'comments'];
        }

        return left;
    }, [left, forcedComments]);

    useEffect(() => {
        onLeftChange?.(effective);
    }, [effective.join('|')]);

    const toggle = (key: string, on: boolean) => {
        if (key === 'comments' && forcedComments && !on) {
            return;
        }

        setLeft((current) =>
            on
                ? current.filter((kind) => kind !== key)
                : current.includes(key)
                  ? current
                  : [...current, key],
        );
    };

    const postTotal = kinds.find((row) => row.key === POSTS)?.count ?? null;
    // Choosing categories means nothing while the posts themselves stay behind.
    const picked = effective.includes('posts') ? null : chosen;

    const countOf = (row: ImportKindRow): string => {
        if (picked !== null && row.key === POSTS && row.count !== null) {
            return __(':count of :total', {
                count: postsIn(categories, picked, row.count).toLocaleString(),
                total: row.count.toLocaleString(),
            });
        }

        return (
            (picked === null ? null : usedOnly(row.key)) ??
            (row.count === null
                ? __('Not counted in the report')
                : row.count.toLocaleString())
        );
    };

    const leftLabels = kinds
        .filter((row) => effective.includes(row.key))
        .map((row) => row.label);

    return (
        <div
            data-test="import-kinds"
            className="grid w-full gap-2 sm:max-w-(--form-max)"
        >
            <ul className="grid gap-2">
                {kinds.map((row) => {
                    const fixed = isFixed(row.key);
                    const behind = !fixed && effective.includes(row.key);
                    const locked =
                        selectable && row.key === 'comments' && forcedComments;

                    return (
                        <li key={row.key} className="grid gap-1">
                            <div className="flex items-center gap-3">
                                {selectable && !fixed ? (
                                    <Checkbox
                                        id={`import-kind-${row.key}`}
                                        checked={!behind}
                                        disabled={locked}
                                        data-test={`import-kind-${row.key}`}
                                        onCheckedChange={(checked) =>
                                            toggle(row.key, checked === true)
                                        }
                                    />
                                ) : (
                                    <span
                                        className="size-4 shrink-0"
                                        aria-hidden
                                    />
                                )}
                                <label
                                    htmlFor={
                                        selectable && !fixed
                                            ? `import-kind-${row.key}`
                                            : undefined
                                    }
                                    className="text-ink-2 min-w-0 flex-1"
                                >
                                    {row.label}
                                </label>
                                <span className="shrink-0 text-end tabular-nums">
                                    {countOf(row)}
                                </span>
                            </div>
                            {selectable && behind && (
                                <p
                                    className="text-warn-ink text-small ps-8"
                                    data-test={`import-kind-effect-${row.key}`}
                                >
                                    {locked
                                        ? __(
                                              'Comments stay behind when posts and pages both do.',
                                          )
                                        : effectOf(row.key)}
                                </p>
                            )}
                            {selectable &&
                                row.key === POSTS &&
                                !behind &&
                                categories.length > 0 &&
                                onChosenChange !== undefined && (
                                    <CategoryChoice
                                        categories={categories}
                                        total={postTotal}
                                        chosen={chosen}
                                        onChange={onChosenChange}
                                    />
                                )}
                        </li>
                    );
                })}
            </ul>
            {selectable &&
                inputs &&
                effective.map((kind) => (
                    <input
                        key={kind}
                        type="hidden"
                        name={`${name}[]`}
                        value={kind}
                    />
                ))}
            {selectable && (
                <p
                    className="text-small text-ink-2"
                    data-test="import-kinds-summary"
                >
                    {picked !== null &&
                        (picked.length === 0
                            ? __('Choose at least one category to start')
                            : __(
                                  'Bringing posts from :count of :total categories',
                                  {
                                      count: picked.length.toLocaleString(),
                                      total: categories.length.toLocaleString(),
                                  },
                              ))}
                    {picked !== null && leftLabels.length > 0 && ' · '}
                    {leftLabels.length === 0
                        ? picked === null && __('Bringing everything')
                        : __('Leaving behind: :kinds', {
                              kinds: leftLabels.join(', '),
                          })}
                </p>
            )}
            {selectable && (
                <p className="text-small text-ink-2">
                    {picked === null
                        ? __(
                              'Changing the kinds later means importing again, not a catch-up.',
                          )
                        : __('A later catch-up keeps these categories.')}
                </p>
            )}
        </div>
    );
}
