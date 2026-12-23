/**
 * Which posts come: those of every category, or only of the ones ticked
 * (issue 1325), under Posts on What comes across.
 */

import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupChoice } from '@/components/ui/radio-group';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __, __n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ImportCategory } from '@/types/import';

/** How far in a category sits, by how many are above it. */
const INSET = ['', 'ps-6', 'ps-12', 'ps-16', 'ps-20', 'ps-24', 'ps-28'];

/**
 * About how many posts the ticked categories hold: a post in two of them is
 * counted in both, so never more than the site has.
 */
export function postsIn(
    categories: ImportCategory[],
    chosen: string[],
    total: number | null,
): number {
    const sum = categories
        .filter((row) => chosen.includes(row.slug))
        .reduce((all, row) => all + row.count, 0);

    return total === null ? sum : Math.min(sum, total);
}

/** A category with every one under it: those that follow it, further in. */
function withThoseUnder(categories: ImportCategory[], slug: string): string[] {
    const at = categories.findIndex((row) => row.slug === slug);
    const slugs = [slug];

    for (
        let next = at + 1;
        at >= 0 &&
        next < categories.length &&
        categories[next].depth > categories[at].depth;
        next++
    ) {
        slugs.push(categories[next].slug);
    }

    return slugs;
}

/** The categories chosen before that the old site still has; null for every one. */
export function stillThere(
    categories: ImportCategory[],
    before: string[] | null,
): string[] | null {
    if (before === null || categories.length === 0) {
        return null;
    }

    return categories
        .map((row) => row.slug)
        .filter((slug) => before.includes(slug));
}

/** The hidden inputs of the choice, for the form that starts the import. */
export function CategoryInputs({ chosen }: { chosen: string[] | null }) {
    if (chosen === null) {
        return null;
    }

    return (
        <>
            <input type="hidden" name="only_categories" value="1" />
            {chosen.map((slug) => (
                <input
                    key={slug}
                    type="hidden"
                    name="categories[]"
                    value={slug}
                />
            ))}
        </>
    );
}

/** The choice itself; null means every category. */
export function CategoryChoice({
    categories,
    total,
    chosen,
    onChange,
}: {
    categories: ImportCategory[];
    /** The posts the site has; null when its report doesn't count them. */
    total: number | null;
    chosen: string[] | null;
    onChange: (chosen: string[] | null) => void;
}) {
    const [query, setQuery] = useState('');
    // Kept while “Every category” is chosen, so going back loses nothing.
    const [ticked, setTicked] = useState<string[]>(chosen ?? []);
    const wanted = query.trim().toLocaleLowerCase();
    const shown = categories.filter((row) =>
        row.name.toLocaleLowerCase().includes(wanted),
    );
    const about = postsIn(categories, ticked, total);

    const pick = (slugs: string[]) => {
        setTicked(slugs);
        onChange(slugs);
    };

    const toggle = (slug: string, on: boolean) => {
        const slugs = withThoseUnder(categories, slug);

        pick(
            on
                ? [...new Set([...ticked, ...slugs])]
                : ticked.filter((each) => !slugs.includes(each)),
        );
    };

    return (
        <div data-test="import-categories" className="grid gap-3 py-2 ps-8">
            <RadioGroup
                value={chosen === null ? 'every' : 'chosen'}
                onValueChange={(value) =>
                    onChange(value === 'chosen' ? ticked : null)
                }
                aria-label={__('Which posts')}
            >
                <RadioGroupChoice
                    id="import-categories-every"
                    value="every"
                    label={__('Every category')}
                />
                <RadioGroupChoice
                    id="import-categories-chosen"
                    value="chosen"
                    label={__('Only the categories I choose')}
                />
            </RadioGroup>

            {chosen !== null && (
                <>
                    <div className="flex flex-wrap items-center gap-2">
                        <Input
                            type="search"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            // Enter would send the whole form.
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                }
                            }}
                            aria-label={__('Find a category')}
                            placeholder={__('Find a category')}
                            className="min-w-0 flex-1"
                            data-test="import-categories-find"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-test="import-categories-all"
                            onClick={() =>
                                pick(categories.map((row) => row.slug))
                            }
                        >
                            {__('Tick all')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-test="import-categories-none"
                            onClick={() => pick([])}
                        >
                            {__('Untick all')}
                        </Button>
                    </div>

                    {shown.length === 0 ? (
                        <p className="text-ink-2">
                            {__('No category matches “:words”.', {
                                words: query.trim(),
                            })}
                        </p>
                    ) : (
                        <ScrollArea
                            className="max-h-80"
                            data-test="import-categories-list"
                        >
                            <ul className="grid gap-2 p-1">
                                {shown.map((row) => {
                                    const id = `import-category-${categories.indexOf(row)}`;

                                    return (
                                        <li
                                            key={row.slug}
                                            className={cn(
                                                'flex items-center gap-3',
                                                INSET[row.depth] ??
                                                    INSET[INSET.length - 1],
                                            )}
                                        >
                                            <Checkbox
                                                id={id}
                                                checked={ticked.includes(
                                                    row.slug,
                                                )}
                                                data-test={`import-category-${row.slug}`}
                                                onCheckedChange={(checked) =>
                                                    toggle(
                                                        row.slug,
                                                        checked === true,
                                                    )
                                                }
                                            />
                                            <label
                                                htmlFor={id}
                                                className="text-ink-2 min-w-0 flex-1 break-words"
                                            >
                                                {row.name}
                                            </label>
                                            <span className="shrink-0 text-end tabular-nums">
                                                {row.count.toLocaleString()}
                                            </span>
                                        </li>
                                    );
                                })}
                            </ul>
                        </ScrollArea>
                    )}

                    <p role="status" data-test="import-categories-total">
                        {ticked.length === 0
                            ? __('No posts yet: tick a category')
                            : total === null
                              ? __n(
                                    'About :count post|About :count posts',
                                    about,
                                    { count: about.toLocaleString() },
                                )
                              : __('About :count of :total posts', {
                                    count: about.toLocaleString(),
                                    total: total.toLocaleString(),
                                })}
                    </p>
                    {ticked.length > 0 && (
                        <p className="text-warn-ink text-small">
                            {__(
                                'The other posts’ old addresses answer “not found” after the switch.',
                            )}
                        </p>
                    )}
                </>
            )}
        </div>
    );
}
