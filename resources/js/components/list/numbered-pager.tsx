import { Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { __ } from '@/lib/i18n';
import { savePreferences } from '@/lib/preferences';
import type { ListPages } from '@/types/list-pages';

/** The most rows a numbered page may skip, as the server holds it (ListPages::ROW_CAP). */
const ROW_CAP = 100_000;

/** How many steps past the cap the address says this page is, from the pager's own `past`; 0 on a numbered page. */
function stepsPastCap(url: string): number {
    const value = new URLSearchParams(url.split('?')[1] ?? '').get('past');
    const steps = Number(value);

    return Number.isInteger(steps) && steps > 0 ? steps : 0;
}

/**
 * The page numbers to draw: the first, the last, the current one and one
 * either side, with null for each gap.
 */
export function numbersFor(current: number, last: number): (number | null)[] {
    const wanted = new Set(
        [1, last, current - 1, current, current + 1].filter(
            (number) => number >= 1 && number <= last,
        ),
    );
    const sorted = [...wanted].sort((a, b) => a - b);
    const numbers: (number | null)[] = [];

    sorted.forEach((number, at) => {
        if (at > 0 && number - sorted[at - 1] > 1) {
            numbers.push(null);
        }

        numbers.push(number);
    });

    return numbers;
}

/**
 * A list's numbered pager (I-3421; docs/architecture/design-system.md,
 * section 4.26): where the rows sit, then Previous, the page numbers, Next
 * and a "Go to" box. Every page is numbered to the last; the count stops at
 * the row cap, so the total and the last number read "100,000+" and "5,000+"
 * when more lie beyond, and past it Previous and Next page by keyset. On a
 * phone, Previous, "Page [3] of 736" with an editable box, and Next. Every
 * link keeps the list's other query values.
 */
export function NumberedPager({
    pages,
    href,
    rows = true,
}: {
    pages: ListPages;
    /** The list's address with these values added to the ones it keeps. */
    href: (query: Record<string, string>) => string;
    /** Whether the person sets how many rows a page holds here; false on a list with its own number. */
    rows?: boolean;
}) {
    const { url } = usePage();
    const past = stepsPastCap(url);
    const { number: page, last, more } = pages;
    const lastLabel = more
        ? `${last.toLocaleString()}+`
        : last.toLocaleString();

    const previous =
        page === null
            ? past <= 1 || pages.newer === null
                ? href({ page: String(last) })
                : href({ before: pages.newer, past: String(past - 1) })
            : page > 1
              ? href({ page: String(page - 1) })
              : null;
    const next =
        page === null
            ? pages.older !== null
                ? href({ after: pages.older, past: String(past + 1) })
                : null
            : page < last
              ? href({ page: String(page + 1) })
              : more && pages.older !== null
                ? href({ after: pages.older, past: '1' })
                : null;

    const where =
        pages.from === null || pages.to === null
            ? null
            : pages.total !== null
              ? __(':from to :to of :total', {
                    from: pages.from.toLocaleString(),
                    to: pages.to.toLocaleString(),
                    total: pages.total.toLocaleString(),
                })
              : __(':from to :to of :total+', {
                    from: pages.from.toLocaleString(),
                    to: pages.to.toLocaleString(),
                    total: ROW_CAP.toLocaleString(),
                });

    if (page === 1 && last === 1 && !more && pages.from === null) {
        return null;
    }

    return (
        <div
            data-slot="numbered-pager"
            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-4"
        >
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <p className="text-small text-ink-3 hidden tabular-nums sm:block">
                    {where}
                </p>
                {rows && <RowsBox href={href} />}
            </div>
            <nav
                aria-label={__('Pages')}
                className="flex w-full items-center justify-between gap-1 sm:w-auto sm:justify-end"
            >
                <Step
                    href={previous}
                    label={__('Previous page')}
                    icon={<ChevronLeft aria-hidden="true" />}
                />
                {page === null ? (
                    <span className="text-small text-ink-3 px-2">
                        {__('Past page :last', { last: last.toLocaleString() })}
                    </span>
                ) : (
                    <>
                        <span
                            data-test="pager-phone"
                            className="text-small text-ink-2 flex items-center gap-2 px-2 tabular-nums sm:hidden"
                        >
                            {__('Page')}
                            <PageBox
                                key={page}
                                page={page}
                                last={last}
                                href={href}
                                label={__('Page number')}
                            />
                            {__('of :last', { last: lastLabel })}
                        </span>
                        <ol className="hidden items-center gap-1 sm:flex">
                            {numbersFor(page, last).map((number, at) =>
                                number === null ? (
                                    <li
                                        key={`gap-${at}`}
                                        className="text-ink-3 px-1"
                                    >
                                        <span aria-hidden="true">…</span>
                                        <span className="sr-only">
                                            {__('and more')}
                                        </span>
                                    </li>
                                ) : (
                                    <li key={number}>
                                        <Button
                                            asChild
                                            variant="ghost"
                                            size="sm"
                                            className="aria-[current=page]:bg-surface-3 aria-[current=page]:text-ink min-w-8 tabular-nums"
                                        >
                                            <Link
                                                href={href({
                                                    page: String(number),
                                                })}
                                                aria-current={
                                                    number === page
                                                        ? 'page'
                                                        : undefined
                                                }
                                                aria-label={
                                                    number === last && more
                                                        ? __(
                                                              'Page :page of more than :last',
                                                              {
                                                                  page: number.toLocaleString(),
                                                                  last: last.toLocaleString(),
                                                              },
                                                          )
                                                        : __('Page :page', {
                                                              page: number.toLocaleString(),
                                                          })
                                                }
                                            >
                                                {number === last
                                                    ? lastLabel
                                                    : number.toLocaleString()}
                                            </Link>
                                        </Button>
                                    </li>
                                ),
                            )}
                        </ol>
                    </>
                )}
                <Step
                    href={next}
                    label={__('Next page')}
                    icon={<ChevronRight aria-hidden="true" />}
                />
                {page !== null && (
                    <label
                        data-test="pager-go-to"
                        className="text-small text-ink-3 ms-3 hidden items-center gap-2 sm:flex"
                    >
                        {__('Go to')}
                        <PageBox
                            key={page}
                            page={null}
                            last={last}
                            href={href}
                            label={__('Go to page')}
                        />
                    </label>
                )}
            </nav>
        </div>
    );
}

/** Previous or Next: a link, or a disabled button when there is nowhere to go. */
function Step({
    href,
    label,
    icon,
}: {
    href: string | null;
    label: string;
    icon: ReactNode;
}) {
    return href === null ? (
        <Button
            type="button"
            variant="ghost"
            size="icon-sm"
            aria-label={label}
            disabled
        >
            {icon}
        </Button>
    ) : (
        <Button asChild variant="ghost" size="icon-sm">
            <Link href={href} aria-label={label}>
                {icon}
            </Link>
        </Button>
    );
}

/** How many rows a page holds, from 1 to 100, for this person on every list (issue 1363). */
function RowsBox({
    href,
}: {
    href: (query: Record<string, string>) => string;
}) {
    const perPage = usePage().props.preferences['lists.per_page'];
    const [value, setValue] = useState(String(perPage));
    // From Enter until the new rows are there, both requests long (issue 2043).
    const [busy, setBusy] = useState(false);

    const apply = async () => {
        if (busy) {
            return;
        }

        const typed = Number.parseInt(value, 10);

        if (!Number.isFinite(typed)) {
            setValue(String(perPage));

            return;
        }

        const chosen = Math.min(100, Math.max(1, typed));
        setValue(String(chosen));

        if (chosen === perPage) {
            return;
        }

        setBusy(true);

        if (await savePreferences({ 'lists.per_page': chosen })) {
            router.visit(href({ page: '1' }), {
                preserveScroll: true,
                onFinish: () => setBusy(false),
            });
        } else {
            setBusy(false);
            setValue(String(perPage));
            toast.error(__('Couldn’t save. Try again in a moment.'));
        }
    };

    return (
        <label
            data-test="pager-rows"
            className="text-small text-ink-3 flex items-center gap-2"
        >
            {__('Rows on a page')}
            <Input
                type="text"
                inputMode="numeric"
                pattern="[0-9]*"
                value={value}
                onChange={(event) =>
                    setValue(event.target.value.replace(/\D/g, '').slice(0, 3))
                }
                onBlur={() => void apply()}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        void apply();
                    }
                }}
                readOnly={busy}
                className="h-8 w-14 px-2 text-center tabular-nums"
            />
            {busy && (
                <span
                    role="status"
                    data-test="pager-rows-busy"
                    className="flex items-center gap-2"
                >
                    <Spinner role={undefined} aria-hidden="true" />
                    {__('Loading…')}
                </span>
            )}
        </label>
    );
}

/**
 * A small numeric box for a page number: Enter goes to that page, and so
 * does leaving the box, since an iPhone's number pad has only Done (issue
 * 1683). A number past the last goes to the last. On a phone it holds the
 * current page; beside the numbers it starts empty.
 */
function PageBox({
    page,
    last,
    href,
    label,
}: {
    page: number | null;
    last: number;
    href: (query: Record<string, string>) => string;
    label: string;
}) {
    const [value, setValue] = useState(page === null ? '' : String(page));

    const go = () => {
        const number = Math.min(Number.parseInt(value, 10), last);

        if (!Number.isFinite(number) || number < 1 || number === page) {
            setValue(page === null ? '' : String(page));

            return;
        }

        // Beside the numbers the box is empty again, so leaving it goes nowhere twice.
        setValue(page === null ? '' : String(number));
        router.visit(href({ page: String(number) }));
    };

    return (
        <Input
            type="text"
            inputMode="numeric"
            pattern="[0-9]*"
            aria-label={label}
            value={value}
            onChange={(event) =>
                setValue(event.target.value.replace(/\D/g, '').slice(0, 6))
            }
            onBlur={go}
            onKeyDown={(event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    go();
                }
            }}
            className="h-8 w-14 px-2 text-center tabular-nums"
        />
    );
}
