import { useImperativeHandle, useRef, useState } from 'react';
import type { KeyboardEvent, Ref } from 'react';
import { adminLocale } from '@/lib/dates';
import { cn } from '@/lib/utils';

type Part = 'hour' | 'minute' | 'dayPeriod';

/** What the box holds: the hour as shown (0–23, or 1–12 with a period), the minute, and am or pm. */
type Parts = { hour: number | null; minute: number | null; pm: boolean | null };

/** How the admin's language writes a time: its parts in order, what sits between them, and its am and pm. */
type Clock = {
    twelve: boolean;
    order: { part: Part; before: string }[];
    after: string;
    am: string;
    pm: string;
    names: Record<Part, string>;
};

/** The admin language's clock, read from Intl: 12- or 24-hour, the parts' order, and its own am and pm. */
function clockOf(locale: string): Clock {
    const cycle = new Intl.DateTimeFormat(locale, {
        hour: 'numeric',
    }).resolvedOptions().hourCycle;
    const twelve = cycle === 'h11' || cycle === 'h12';
    const period = (hour: number): string =>
        new Intl.DateTimeFormat(locale, {
            hour: 'numeric',
            hourCycle: 'h12',
            timeZone: 'UTC',
        })
            .formatToParts(Date.UTC(2026, 0, 1, hour))
            .find((part) => part.type === 'dayPeriod')?.value ??
        (hour < 12 ? 'AM' : 'PM');
    const order: Clock['order'] = [];
    let between = '';

    for (const part of new Intl.DateTimeFormat(locale, {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: twelve ? 'h12' : 'h23',
        timeZone: 'UTC',
    }).formatToParts(Date.UTC(2026, 0, 1, 21, 30))) {
        if (
            part.type === 'hour' ||
            part.type === 'minute' ||
            part.type === 'dayPeriod'
        ) {
            order.push({ part: part.type, before: between.trim() });
            between = '';
        } else {
            between += part.value;
        }
    }

    const field = new Intl.DisplayNames(locale, { type: 'dateTimeField' });

    return {
        twelve,
        order,
        after: between.trim(),
        am: period(9),
        pm: period(21),
        names: {
            hour: field.of('hour') ?? 'hour',
            minute: field.of('minute') ?? 'minute',
            dayPeriod: field.of('dayPeriod') ?? 'AM/PM',
        },
    };
}

/** A time as stored: hours 00 to 23, minutes 00 to 59. */
const STORED = /^([01]\d|2[0-3]):([0-5]\d)$/;

/** A stored "HH:MM" as the box shows it, or every part empty for anything else. */
function partsOf(value: string, twelve: boolean): Parts {
    const match = STORED.exec(value);

    if (match === null) {
        return { hour: null, minute: null, pm: null };
    }

    const hour = Number(match[1]);
    const minute = Number(match[2]);

    return twelve
        ? { hour: hour % 12 === 0 ? 12 : hour % 12, minute, pm: hour >= 12 }
        : { hour, minute, pm: null };
}

const pad = (part: number): string => String(part).padStart(2, '0');

/** The parts as stored: "HH:MM", or empty while any part is (12:00 am is 00:00). */
function textOf(parts: Parts, twelve: boolean): string {
    if (
        parts.hour === null ||
        parts.minute === null ||
        (twelve && parts.pm === null)
    ) {
        return '';
    }

    const hour = twelve ? (parts.hour % 12) + (parts.pm ? 12 : 0) : parts.hour;

    return `${pad(hour)}:${pad(parts.minute)}`;
}

/** What a caller may do with the field: put the cursor in its first part. */
export type TimeFieldHandle = { focus: () => void };

type Props = {
    /** The first part's id, so a label's `for` reaches the box. */
    id: string;
    ref?: Ref<TimeFieldHandle>;
    /** Posts the value under this name, for a form that isn't controlled. */
    name?: string;
    /** The stored "HH:MM", when the caller holds it. */
    value?: string;
    /** The stored "HH:MM" to start from, when the field holds it itself. */
    defaultValue?: string;
    /** The new "HH:MM", or an empty string when the box is empty or half filled. */
    onChange?: (value: string) => void;
    disabled?: boolean;
    required?: boolean;
    'aria-label'?: string;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
    className?: string;
};

/**
 * A time of day in the admin's language and its own clock, 12- or 24-hour,
 * never the browser's (issue 895). Hour and minute are parts of one box,
 * with am and pm only where the language uses them: digits move to the next
 * part, Up and Down change one, Backspace empties it. The value stays
 * "HH:MM", and a box that isn't whole holds nothing.
 */
export function TimeField({
    id,
    ref,
    name,
    value,
    defaultValue = '',
    onChange,
    disabled,
    required,
    'aria-label': ariaLabel,
    'aria-describedby': describedBy,
    'aria-invalid': invalid,
    className,
}: Props) {
    const [clock] = useState(() => clockOf(adminLocale()));
    const [own, setOwn] = useState(defaultValue);
    // A value that isn't a time, such as "24:00" from an import, counts as none.
    const held = value ?? own;
    const text = STORED.test(held) ? held : '';
    const [parts, setParts] = useState(() => partsOf(text, clock.twelve));
    // The first digit of an hour or a minute, waiting for its second.
    const typed = useRef<{ part: Part; digit: number } | null>(null);
    const boxes = useRef<Partial<Record<Part, HTMLInputElement | null>>>({});
    const order = clock.order.map(({ part }) => part);

    // Follow a value the caller changed; a half-filled box is left as it is.
    if (textOf(parts, clock.twelve) !== text) {
        setParts(partsOf(text, clock.twelve));
    }

    useImperativeHandle(ref, () => ({
        focus: () => boxes.current[order[0]]?.focus(),
    }));

    const change = (next: Parts) => {
        setParts(next);
        const stored = textOf(next, clock.twelve);

        if (value === undefined) {
            setOwn(stored);
        }

        onChange?.(stored);
    };

    const move = (from: Part, by: number) => {
        typed.current = null;
        boxes.current[order[order.indexOf(from) + by]]?.focus();
    };

    const range = (part: 'hour' | 'minute'): [number, number] =>
        part === 'minute' ? [0, 59] : clock.twelve ? [1, 12] : [0, 23];

    const step = (part: Part, by: number) => {
        if (part === 'dayPeriod') {
            change({ ...parts, pm: parts.pm === null ? by > 0 : !parts.pm });

            return;
        }

        const [low, high] = range(part);
        const now = parts[part];
        let next = now === null ? (by > 0 ? low : high) : now + by;

        if (next > high) {
            next = low;
        } else if (next < low) {
            next = high;
        }

        change({ ...parts, [part]: next });
    };

    const digit = (part: Part, number: number) => {
        if (part === 'dayPeriod') {
            return;
        }

        const [low, high] = range(part);
        const first = typed.current?.part === part ? typed.current.digit : null;
        const both = first === null ? null : first * 10 + number;

        if (both !== null && both >= low && both <= high) {
            change({ ...parts, [part]: both });
            move(part, 1);
        } else if (number * 10 > high) {
            // No second digit could follow this one, so the part is whole.
            change({ ...parts, [part]: Math.max(number, low) });
            move(part, 1);
        } else {
            change({ ...parts, [part]: number < low ? null : number });
            typed.current = { part, digit: number };
        }
    };

    /** Am or pm, from the first letter of its word, when only one of them starts with it. */
    const letter = (typedLetter: string) => {
        const first = typedLetter.toLocaleLowerCase();
        const am = clock.am.toLocaleLowerCase().startsWith(first);
        const pm = clock.pm.toLocaleLowerCase().startsWith(first);

        if (am !== pm) {
            change({ ...parts, pm });
        }
    };

    const key = (part: Part, event: KeyboardEvent<HTMLInputElement>) => {
        if (
            event.metaKey ||
            event.ctrlKey ||
            event.altKey ||
            // A letter, a digit and the keys below are the field's; F5, Tab and every other are the browser's (issue 1708).
            (event.key.length !== 1 &&
                ![
                    'ArrowUp',
                    'ArrowDown',
                    'ArrowRight',
                    'ArrowLeft',
                    'Backspace',
                    'Delete',
                ].includes(event.key))
        ) {
            return;
        }

        event.preventDefault();

        if (/^\d$/.test(event.key)) {
            digit(part, Number(event.key));
        } else if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
            typed.current = null;
            step(part, event.key === 'ArrowUp' ? 1 : -1);
        } else if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            move(part, event.key === 'ArrowRight' ? 1 : -1);
        } else if (event.key === 'Backspace' || event.key === 'Delete') {
            typed.current = null;
            const field = part === 'dayPeriod' ? 'pm' : part;

            if (parts[field] === null) {
                move(part, -1);
            } else {
                change({ ...parts, [field]: null });
            }
        } else if (part === 'dayPeriod' && event.key.length === 1) {
            letter(event.key);
        }
    };

    /** A part's number for a screen reader: the hour or minute, or 0 for am and 1 for pm. */
    const valueOf = (part: Part): number | null => {
        if (part === 'dayPeriod') {
            return parts.pm === null ? null : Number(parts.pm);
        }

        return parts[part];
    };

    const shown = (part: Part): string => {
        if (part === 'dayPeriod') {
            if (parts.pm === null) {
                return '';
            }

            return parts.pm ? clock.pm : clock.am;
        }

        const number = parts[part];

        return number === null ? '' : pad(number);
    };

    return (
        <div
            role="group"
            aria-label={ariaLabel}
            aria-describedby={describedBy}
            data-test="time-field"
            data-value={text}
            data-disabled={disabled || undefined}
            className={cn(
                'border-edge bg-surface text-body text-ink inline-flex h-(--ctl-h) w-fit items-center rounded-md border px-2 tabular-nums',
                'focus-within:border-ring',
                'has-aria-invalid:border-danger data-disabled:bg-surface-2 data-disabled:text-ink-3 data-disabled:cursor-not-allowed',
                className,
            )}
        >
            {clock.order.map(({ part, before }, index) => (
                <span key={part} className="contents">
                    {before !== '' && (
                        <span aria-hidden="true" className="text-ink-3 px-1">
                            {before}
                        </span>
                    )}
                    <input
                        ref={(element) => {
                            boxes.current[part] = element;
                        }}
                        id={index === 0 ? id : `${id}-${part}`}
                        type="text"
                        inputMode={part === 'dayPeriod' ? 'text' : 'numeric'}
                        autoComplete="off"
                        role="spinbutton"
                        aria-label={clock.names[part]}
                        aria-valuemin={part === 'dayPeriod' ? 0 : range(part)[0]}
                        aria-valuemax={part === 'dayPeriod' ? 1 : range(part)[1]}
                        aria-valuenow={valueOf(part) ?? undefined}
                        aria-valuetext={shown(part) || undefined}
                        aria-invalid={invalid || undefined}
                        // An empty part of a required time is marked, so Teme's Form puts the cursor there.
                        required={required && shown(part) === ''}
                        data-part={part}
                        placeholder={
                            part === 'dayPeriod'
                                ? clock.am.replace(/./g, '–')
                                : '––'
                        }
                        value={shown(part)}
                        onChange={(event) => {
                            const typedText = event.target.value.trim();

                            // A whole time pasted in, written the stored way, fills every part.
                            if (/^\d\d:\d\d$/.test(typedText)) {
                                typed.current = null;
                                change(partsOf(typedText, clock.twelve));

                                return;
                            }

                            // A phone's keyboard may type without a key event.
                            const last = typedText.slice(-1);

                            if (/^\d$/.test(last)) {
                                digit(part, Number(last));
                            } else if (part === 'dayPeriod' && last !== '') {
                                letter(last);
                            }
                        }}
                        onClick={
                            part === 'dayPeriod'
                                ? () =>
                                      change({
                                          ...parts,
                                          pm:
                                              parts.pm === null
                                                  ? false
                                                  : !parts.pm,
                                      })
                                : undefined
                        }
                        onKeyDown={(event) => key(part, event)}
                        onFocus={(event) => {
                            typed.current = null;
                            event.target.select();
                        }}
                        disabled={disabled}
                        size={
                            part === 'dayPeriod'
                                ? Math.max(clock.am.length, clock.pm.length)
                                : 2
                        }
                        className="placeholder:text-ink-3 focus:bg-accent focus:text-on-accent focus:placeholder:text-on-accent focus-visible:outline-ring h-7 min-w-7 rounded-sm bg-transparent text-center outline-none focus-visible:outline-2 focus-visible:outline-offset-1 disabled:cursor-not-allowed"
                    />
                </span>
            ))}
            {clock.after !== '' && (
                <span aria-hidden="true" className="text-ink-3 px-1">
                    {clock.after}
                </span>
            )}
            {name !== undefined && (
                <input
                    type="hidden"
                    name={name}
                    value={text}
                    disabled={disabled}
                />
            )}
        </div>
    );
}
