/**
 * Dates and times in the admin, one way everywhere: on the site's clock and
 * in the admin's language, never the browser's (issue 530). "13 Nov 2026"
 * for a day, "13 Nov 2026, 11:20" for a moment. app.tsx sets the zone and
 * the language from every page, as it sets the words.
 */

/** A moment as the server sends it (ISO 8601), or as milliseconds. */
export type Moment = string | number | Date;

let zone = 'UTC';
let language = 'en-GB';

/**
 * The admin's language as Intl names it. English is written the British
 * way, day before month, as the admin's own words are.
 */
export function intlLocale(locale: string): string {
    const tag = locale.replace('_', '-');

    return tag === 'en' ? 'en-GB' : tag;
}

/** Puts the site's zone and the admin's language in use; either left out keeps the one before. */
export function setDateContext(
    siteZone?: string | null,
    locale?: string | null,
): void {
    if (typeof siteZone === 'string' && siteZone !== '') {
        zone = siteZone;
    }

    if (typeof locale === 'string' && locale !== '') {
        language = intlLocale(locale);
    }
}

/** The site's zone, as an IANA name. */
export function siteZone(): string {
    return zone;
}

/** The admin's language, as Intl names it. */
export function adminLocale(): string {
    return language;
}

/** A day on the site's clock: "13 Nov 2026". */
export function formatDate(at: Moment, inZone: string = zone): string {
    return new Intl.DateTimeFormat(language, {
        timeZone: inZone,
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(at));
}

/** A time of day on the site's clock: "11:20". */
export function formatTime(at: Moment, inZone: string = zone): string {
    return new Intl.DateTimeFormat(language, {
        timeZone: inZone,
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(at));
}

/** A moment on the site's clock: "13 Nov 2026, 11:20". */
export function formatDateTime(at: Moment, inZone: string = zone): string {
    return new Intl.DateTimeFormat(language, {
        timeZone: inZone,
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(at));
}

/** The day a moment falls on, on the site's clock, as "2026-11-13". */
function dayOf(at: Moment, inZone: string): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: inZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date(at));
}

/** The day before one written "2026-11-13", by the calendar alone. */
function dayBefore(day: string): string {
    const [year, month, date] = day.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, date - 1))
        .toISOString()
        .slice(0, 10);
}

/** A moment as short as it can be said without being mistaken: its time today, its day and time before that. */
export function formatSince(
    at: Moment,
    now: Moment = Date.now(),
    inZone: string = zone,
): string {
    return dayOf(at, inZone) === dayOf(now, inZone)
        ? formatTime(at, inZone)
        : formatDateTime(at, inZone);
}

/**
 * A recent moment as people say it, on the site's clock: "Today, 08:52"
 * and "Yesterday, 17:20", and an earlier one as its day, "12 Nov 2026".
 * `words` puts the time into the admin's own sentence for each of the two
 * days, and `now` is the moment to count from.
 */
export function formatRecent(
    at: Moment,
    words: {
        today: (time: string) => string;
        yesterday: (time: string) => string;
    },
    now: Moment = Date.now(),
    inZone: string = zone,
): string {
    const day = dayOf(at, inZone);
    const time = new Intl.DateTimeFormat(language, {
        timeZone: inZone,
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(at));

    if (day === dayOf(now, inZone)) {
        return words.today(time);
    }

    // The calendar's day before, which a clock change makes 23 or 25 hours long (issue 1741).
    if (day === dayBefore(dayOf(now, inZone))) {
        return words.yesterday(time);
    }

    return formatDate(at, inZone);
}

/** How long ago a moment was, or how far off it is, in the admin's language: "3 hours ago", "in 2 days". */
export function formatAgo(at: Moment, now: Moment = Date.now()): string {
    const seconds = (new Date(at).getTime() - new Date(now).getTime()) / 1000;
    const steps: [Intl.RelativeTimeFormatUnit, number][] = [
        ['year', 31_557_600],
        ['month', 2_629_800],
        ['week', 604_800],
        ['day', 86_400],
        ['hour', 3600],
        ['minute', 60],
    ];
    const [unit, length] = steps.find(
        ([, step]) => Math.abs(seconds) >= step,
    ) ?? ['second', 1];

    return new Intl.RelativeTimeFormat(language, { numeric: 'auto' }).format(
        Math.trunc(unit === 'second' ? 0 : seconds / length),
        unit,
    );
}
