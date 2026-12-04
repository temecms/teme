import type { RequestPayload } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { Check, ChevronDown } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ListPanel } from '@/components/list/filter-button';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Kbd } from '@/components/ui/kbd';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { __ } from '@/lib/i18n';
import { savePreferences } from '@/lib/preferences';
import { cn } from '@/lib/utils';
import type { AreaPeriodProps } from '@/types/plugin-area';

/** The longest custom range, both ends counted: two years (issue 891). */
const MOST_DAYS = 731;

/** A custom range's two dates, as Y-m-d. */
export type PeriodRange = { from: string; to: string };

/**
 * The address's period values for a period: its id, and a custom range's
 * dates, so a table's or a tab's own visit keeps the period in force.
 */
export function periodQuery(
    period: AreaPeriodProps | null | undefined,
): Record<string, string> {
    if (period === null || period === undefined) {
        return {};
    }

    return period.id === 'custom' && period.from && period.to
        ? { period: period.id, from: period.from, to: period.to }
        : { period: period.id };
}

/**
 * Choosing a period and switching Compare on a screen: a visit to the same
 * address that reloads only the period and the given blocks, keeping what
 * the page holds, and a background save of the person's Compare switch
 * before the blocks reload. `loading` is true until the blocks are back.
 */
export function usePeriodChange({
    url,
    query,
    only,
}: {
    url: string;
    /** The address's other values to keep, such as a table's asks or the open tab. */
    query: Record<string, unknown>;
    /** The block props to reload. */
    only: string[];
}) {
    const [loading, setLoading] = useState(false);

    const choose = (id: string, range?: PeriodRange) => {
        setLoading(true);
        router.get(url, { ...query, period: id, ...range } as RequestPayload, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['period', 'errors', ...only],
            onFinish: () => setLoading(false),
        });
    };

    const compare = (next: boolean) => {
        setLoading(true);
        void savePreferences({ 'plugins.statistics.compare': next }).then(() =>
            router.reload({
                only: ['period', ...only],
                onFinish: () => setLoading(false),
            }),
        );
    };

    return { loading, choose, compare };
}

/** Today as Y-m-d in the site's time zone. */
function today(timezone: string): string {
    try {
        return new Intl.DateTimeFormat('en-CA', {
            timeZone: timezone,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(new Date());
    } catch {
        return new Date().toISOString().slice(0, 10);
    }
}

/** A Y-m-d date that exists, as days since 1970, or null. */
function dayNumber(ymd: string): number | null {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(ymd);

    if (match === null) {
        return null;
    }

    const time = Date.UTC(
        Number(match[1]),
        Number(match[2]) - 1,
        Number(match[3]),
    );
    const date = new Date(time);

    return date.toISOString().slice(0, 10) === ymd ? time / 86_400_000 : null;
}

/**
 * Why a custom range is refused, in the sentence the server gives too, or
 * null: both dates, a start on or before the end, and two years at most
 * once an end in the future is cut to today.
 */
export function rangeError(
    from: string,
    to: string,
    timezone: string,
): string | null {
    const start = dayNumber(from);
    const end = dayNumber(to);
    const now = dayNumber(today(timezone));

    if (start === null || end === null) {
        return __('Choose both dates.');
    }

    const cut = now === null ? end : Math.min(end, now);

    if (start > cut) {
        return __('Choose a start date on or before the end date.');
    }

    if (cut - start + 1 > MOST_DAYS) {
        return __('Choose a range of two years or less.');
    }

    return null;
}

/** Whether a key press belongs to something else: a field, a held modifier, or an open dialog that isn't this menu. */
function ignored(event: KeyboardEvent, panel: HTMLElement | null): boolean {
    if (
        event.defaultPrevented ||
        event.altKey ||
        event.ctrlKey ||
        event.metaKey ||
        event.shiftKey
    ) {
        return true;
    }

    const target = event.target instanceof HTMLElement ? event.target : null;

    if (
        target !== null &&
        (target.closest('input, textarea, select') !== null ||
            target.isContentEditable)
    ) {
        return true;
    }

    const dialogs = Array.from(
        document.querySelectorAll<HTMLElement>(
            '[role="dialog"], [role="alertdialog"]',
        ),
    );

    return dialogs.some(
        (dialog) =>
            panel === null ||
            (dialog !== panel &&
                !dialog.contains(panel) &&
                !panel.contains(dialog)),
    );
}

/**
 * The statistics period (issue 891): one button at the right of the page's
 * title, opening the periods in groups, each with its key, Custom range…
 * with two dates and Apply, and the Compare with before switch. The keys
 * T, Y, W, M, Q, L, A, R and C work anywhere on the page but in a field,
 * with a modifier held, or while a dialog is open; a key moves no focus.
 */
export function PeriodMenu({
    period,
    refused,
    onChoose,
    onCompare,
}: {
    period: AreaPeriodProps;
    /** The server's sentence for a range it refused, if any. */
    refused?: string | null;
    onChoose: (id: string, range?: PeriodRange) => void;
    onCompare: (next: boolean) => void;
}) {
    const [open, setOpen] = useState(false);
    const [view, setView] = useState<'list' | 'range'>('list');
    const [from, setFrom] = useState(period.from ?? '');
    const [to, setTo] = useState(period.to ?? '');
    const [error, setError] = useState<string | null>(null);
    const panelRef = useRef<HTMLDivElement>(null);
    const groups = period.groups ?? [
        {
            id: 'all',
            label: '',
            options: period.options.map((option) => ({ ...option, key: null })),
        },
    ];
    const compares = period.compares ?? true;
    const label =
        period.label ??
        period.options.find((option) => option.id === period.id)?.label ??
        '';

    const openRange = () => {
        setFrom(period.from ?? '');
        setTo(period.to ?? '');
        setError(null);
        setView('range');
        setOpen(true);
    };

    const choose = (id: string) => {
        if (id === 'custom') {
            openRange();

            return;
        }

        setOpen(false);

        if (id !== period.id) {
            onChoose(id);
        }
    };

    // Kept in a ref so the one listener always sees the period in force.
    const keys = useRef<(event: KeyboardEvent) => void>(() => undefined);

    keys.current = (event: KeyboardEvent) => {
        if (ignored(event, panelRef.current)) {
            return;
        }

        const letter = event.key.toUpperCase();

        if (letter === 'C') {
            event.preventDefault();
            onCompare(!compares);

            return;
        }

        const option = groups
            .flatMap((group) => group.options)
            .find((one) => one.key === letter);

        if (option === undefined) {
            return;
        }

        event.preventDefault();

        if (option.id === 'custom') {
            openRange();
        } else if (option.id !== period.id) {
            setOpen(false);
            onChoose(option.id);
        }
    };

    useEffect(() => {
        const listener = (event: KeyboardEvent) => keys.current(event);

        document.addEventListener('keydown', listener);

        return () => document.removeEventListener('keydown', listener);
    }, []);

    useEffect(() => {
        if (!open) {
            setView('list');
        }
    }, [open]);

    const apply = (event: FormEvent) => {
        event.preventDefault();
        const refusal = rangeError(from, to, period.timezone);

        if (refusal !== null) {
            setError(refusal);

            return;
        }

        setOpen(false);
        onChoose('custom', { from, to });
    };

    const row =
        'hover:bg-surface-3 focus-visible:bg-surface-3 focus-visible:outline-ring text-small flex min-h-8 w-full items-center gap-2 rounded-md px-2 text-start focus-visible:outline-2';

    return (
        <div className="flex flex-col items-end gap-1 max-sm:w-full">
            <ListPanel
                label={__('Period')}
                open={open}
                onOpenChange={setOpen}
                align="end"
                testId="area-period-menu"
                trigger={
                    <Button
                        type="button"
                        variant="outline"
                        id="area-period"
                        data-test="area-period"
                        data-period={period.id}
                        aria-label={__('Period: :period', { period: label })}
                        className="max-sm:w-full"
                    >
                        {label}
                        <ChevronDown aria-hidden="true" className="size-3.5" />
                    </Button>
                }
            >
                <div ref={panelRef} className="w-64">
                    {view === 'list' ? (
                        <>
                            {groups.map((group, index) => (
                                <div
                                    key={group.id}
                                    role="group"
                                    aria-label={group.label || undefined}
                                >
                                    {index > 0 && (
                                        <Separator className="my-1" />
                                    )}
                                    {group.label !== '' && (
                                        <p className="text-ink-2 text-caption px-2 pt-1 pb-1 font-semibold">
                                            {group.label}
                                        </p>
                                    )}
                                    {group.options.map((option) => (
                                        <Button
                                            key={option.id}
                                            type="button"
                                            variant="ghost"
                                            data-test="area-period-option"
                                            data-period={option.id}
                                            aria-current={
                                                option.id === period.id
                                                    ? 'true'
                                                    : undefined
                                            }
                                            aria-keyshortcuts={
                                                option.key ?? undefined
                                            }
                                            onClick={() => choose(option.id)}
                                            className={cn(
                                                row,
                                                'text-ink justify-start font-normal',
                                            )}
                                        >
                                            <span className="flex-1">
                                                {option.label}
                                            </span>
                                            {option.id === period.id && (
                                                <Check
                                                    aria-hidden="true"
                                                    className="size-3.5"
                                                />
                                            )}
                                            {option.key !== null && (
                                                <Kbd aria-hidden="true">
                                                    {option.key}
                                                </Kbd>
                                            )}
                                        </Button>
                                    ))}
                                </div>
                            ))}
                            <Separator className="my-1" />
                            <label
                                className={cn(row, 'cursor-pointer')}
                                data-test="area-period-compare"
                            >
                                <span className="flex-1">
                                    {__('Compare with before')}
                                </span>
                                <Switch
                                    checked={compares}
                                    aria-keyshortcuts="C"
                                    onCheckedChange={(next) => onCompare(next)}
                                />
                                <Kbd aria-hidden="true">C</Kbd>
                            </label>
                        </>
                    ) : (
                        <form
                            onSubmit={apply}
                            noValidate
                            className="grid gap-3 p-2"
                            data-test="area-period-range-form"
                        >
                            <h3 className="text-small font-semibold">
                                {__('Custom range')}
                            </h3>
                            <div className="grid grid-cols-2 gap-2">
                                <div className="grid gap-1">
                                    <Label htmlFor="area-period-from">
                                        {__('From')}
                                    </Label>
                                    <Input
                                        id="area-period-from"
                                        data-test="area-period-from"
                                        type="date"
                                        value={from}
                                        onChange={(event) =>
                                            setFrom(event.target.value)
                                        }
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="area-period-to">
                                        {__('To')}
                                    </Label>
                                    <Input
                                        id="area-period-to"
                                        data-test="area-period-to"
                                        type="date"
                                        value={to}
                                        onChange={(event) =>
                                            setTo(event.target.value)
                                        }
                                    />
                                </div>
                            </div>
                            {error !== null && (
                                <p
                                    role="alert"
                                    className="text-small text-danger-ink"
                                    data-test="area-period-range-error"
                                >
                                    {error}
                                </p>
                            )}
                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    data-test="area-period-back"
                                    onClick={() => setView('list')}
                                >
                                    {__('Back')}
                                </Button>
                                <Button
                                    type="submit"
                                    data-test="area-period-apply"
                                >
                                    {__('Apply')}
                                </Button>
                            </div>
                        </form>
                    )}
                </div>
            </ListPanel>
            {refused ? (
                <p
                    role="alert"
                    className="text-small text-danger-ink"
                    data-test="area-period-refused"
                >
                    {refused}
                </p>
            ) : null}
        </div>
    );
}
