import { useState } from 'react';

/** The text a number is shown as, or the empty string for none. */
function textFor(value: unknown): string {
    return typeof value === 'number' ? String(value) : '';
}

/** The number typed text stands for: a whole one only when `whole` is true, null for anything else. */
function numberFor(typed: string, whole: boolean): number | null {
    const text = typed.trim();

    if (whole) {
        return /^\d+$/.test(text) ? Number(text) : null;
    }

    return text !== '' && Number.isFinite(Number(text)) ? Number(text) : null;
}

/** A stored value as its number, also when it is kept as text; null for anything else. */
export function numberOf(value: unknown): number | null {
    return typeof value === 'number'
        ? value
        : typeof value === 'string'
          ? numberFor(value, false)
          : null;
}

/**
 * The text of a number box, and what to call with each change of it, which
 * gives the number it stands for. What the person types stays as typed, so
 * 1.0 is on its way to 1.05 (issue 1672); a value changed elsewhere, as by a
 * plugin's suggestion or its undo, takes its place (issue 1671).
 */
export function useTypedNumber(
    value: unknown,
    whole = false,
): [string, (typed: string) => number | null] {
    const [text, setText] = useState(() => textFor(value));
    const [seen, setSeen] = useState(value);

    if (value !== seen) {
        setSeen(value);

        // The person's own typing comes back as the number it stands for.
        if (
            (typeof value === 'number' ? value : null) !==
            numberFor(text, whole)
        ) {
            setText(textFor(value));
        }
    }

    return [
        text,
        (typed) => {
            setText(typed);

            return numberFor(typed, whole);
        },
    ];
}
