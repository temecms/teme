/**
 * The parts a developer tries on Plugins › Try the parts (issue 1789): what
 * each asks for, how it reads as the server's own answer would, and the PHP
 * that makes it.
 */
import { __ } from '@/lib/i18n';
import type { AreaPart, AreaPartButton } from '@/types/plugin-area';

export type TriedKind =
    | 'heading'
    | 'small'
    | 'text'
    | 'bars'
    | 'values'
    | 'copy'
    | 'nothing-yet'
    | 'fold';

export type Tried = {
    id: number;
    kind: TriedKind;
    values: Record<string, string>;
};

export type TriedField = {
    key: string;
    label: string;
    start: string;
    /** Several lines, each "name | value". */
    lines?: boolean;
};

type Sort = { name: string; hint: string; fields: TriedField[] };

/** The most bars, and names and values, one part takes (Part::bars(), Part::values()). */
const MOST_BARS = 12;
const MOST_VALUES = 30;

/** Every part that can be tried, in the order they are offered. */
export function triedSorts(): Record<TriedKind, Sort> {
    const title = (start: string): TriedField => ({
        key: 'title',
        label: __('Title'),
        start,
    });
    const text = (start: string, label = __('Sentence')): TriedField => ({
        key: 'text',
        label,
        start,
    });
    const button = (start: string): TriedField => ({
        key: 'button',
        label: __('Button, or nothing for none'),
        start,
    });

    return {
        heading: {
            name: __('Heading'),
            hint: __('A title, and maybe a sentence'),
            fields: [
                title(__('What links to what')),
                text(__('The articles other articles lean on.')),
            ],
        },
        small: {
            name: __('Small print'),
            hint: __('A quiet line'),
            fields: [text(__('Counted this morning.'), __('Words'))],
        },
        text: {
            name: __('Text with a button'),
            hint: __('A box, a sentence, maybe a button'),
            fields: [
                title(__('Scanned just now')),
                text(__('148 articles read.')),
                button(__('Scan again')),
            ],
        },
        bars: {
            name: __('Bars'),
            hint: __('Values out of a whole'),
            fields: [
                title(__('How well they are joined')),
                {
                    key: 'rows',
                    label: __('One a line: name | percent'),
                    start: `${__('Another article links to it')} | 92\n${__('It links to another article')} | 78`,
                    lines: true,
                },
            ],
        },
        values: {
            name: __('Names and values'),
            hint: __('Facts, one a line'),
            fields: [
                title(__('The last scan')),
                {
                    key: 'rows',
                    label: __('One a line: name | value'),
                    start: `${__('Articles read')} | 148\n${__('It took')} | ${__('4 seconds')}`,
                    lines: true,
                },
            ],
        },
        copy: {
            name: __('Text to copy'),
            hint: __('With a button that copies it'),
            fields: [
                title(__('Put it on a page')),
                text('[map depth="2"]', __('Text')),
            ],
        },
        'nothing-yet': {
            name: __('Nothing yet'),
            hint: __('What shows before there is anything'),
            fields: [
                title(__('Map your site')),
                text(__('Scan once to read your published articles.')),
                button(__('Scan site')),
            ],
        },
        fold: {
            name: __('Fold'),
            hint: __('Shut until somebody opens it'),
            fields: [
                title(__('How it works')),
                text(__('It never changes your articles.'), __('Inside it')),
            ],
        },
    };
}

/** The lines written as "name | value", without the empty ones; a later line of the same name wins, as in a PHP array. */
function rows(written: string, most: number): [string, string][] {
    return written
        .split('\n')
        .map((line): [string, string] => {
            const at = line.indexOf('|');

            return at === -1
                ? [line.trim(), '']
                : [line.slice(0, at).trim(), line.slice(at + 1).trim()];
        })
        .filter(([name]) => name !== '')
        .slice(0, most);
}

/** A percentage as it was written, kept from 0 to 100. */
function percent(written: string): number {
    const value = Number.parseFloat(written);

    return Number.isFinite(value) ? Math.min(100, Math.max(0, value)) : 0;
}

/** Whether a part can be drawn: bars, and names and values, need a line. */
export function canDraw(tried: Tried): boolean {
    return (
        (tried.kind !== 'bars' && tried.kind !== 'values') ||
        rows(tried.values.rows, 1).length > 0
    );
}

function press(label: string): AreaPartButton | null {
    return label.trim() === ''
        ? null
        : {
              label,
              href: null,
              action: 'scan',
              value: '',
              question: '',
              explanation: '',
          };
}

/** One part, as the server would send it. */
function drawn({ kind, values }: Tried): AreaPart {
    const { title = '', text = '' } = values;

    switch (kind) {
        case 'heading':
        case 'copy':
            return { kind, title, text };
        case 'small':
            return { kind, title: '', text };
        case 'text':
        case 'nothing-yet':
            return { kind, title, text, button: press(values.button) };
        case 'bars':
            return {
                kind,
                title,
                bars: rows(values.rows, MOST_BARS).map(([label, value]) => ({
                    label,
                    value: percent(value),
                    outOf: 100,
                    shown: `${Math.round(percent(value))}%`,
                })),
            };
        case 'values':
            return {
                kind,
                title,
                values: [...new Map(rows(values.rows, MOST_VALUES))].map(
                    ([name, value]) => ({ name, value, href: null }),
                ),
            };
        case 'fold':
            return {
                kind,
                label: '',
                inside: [
                    { title, parts: [{ kind: 'small', title: '', text }] },
                ],
            };
    }
}

/** Words as a PHP string. */
function php(words: string): string {
    return `'${words.replaceAll('\\', '\\\\').replaceAll("'", "\\'")}'`;
}

/** The PHP of one part, its first line where it is put. */
function written({ kind, values }: Tried): string {
    const { title = '', text = '' } = values;
    const button =
        (values.button ?? '').trim() === ''
            ? ''
            : `, PartButton::press(${php(values.button)}, 'scan')`;

    switch (kind) {
        case 'heading':
            return `Part::heading(${php(title)}${text === '' ? '' : `, ${php(text)}`})`;
        case 'small':
            return `Part::small(${php(text)})`;
        case 'text':
            return `Part::text(${php(title)}, ${php(text)}${button})`;
        case 'nothing-yet':
            return `Part::nothingYet(${php(title)}, ${php(text)}${button})`;
        case 'copy':
            return `Part::copy(${php(title)}, ${php(text)})`;
        case 'fold':
            return `Part::fold(${php(title)}, Part::small(${php(text)}))`;
        case 'bars':
            return `Part::bars(\n    ${[
                php(title),
                ...rows(values.rows, MOST_BARS).map(
                    ([label, value]) =>
                        `new PartBar(${php(label)}, ${percent(value)})`,
                ),
            ].join(',\n    ')},\n)`;
        case 'values':
            return `Part::values(${php(title)}, [\n${rows(
                values.rows,
                MOST_VALUES,
            )
                .map(([name, value]) => `    ${php(name)} => ${php(value)},\n`)
                .join('')}])`;
    }
}

/** Moves every line but the first in by so many spaces. */
function indented(code: string, by: number): string {
    return code.replaceAll('\n', `\n${' '.repeat(by)}`);
}

/** Whether bars stand right before names and values, so the two can share a row. */
export function pairAt(list: Tried[]): number {
    return list.findIndex(
        (one, at) => one.kind === 'bars' && list[at + 1]?.kind === 'values',
    );
}

/** The page's parts, and the PHP that returns them; `beside` puts the first bars and values next to each other. */
export function tryParts(
    all: Tried[],
    beside: boolean,
): { parts: AreaPart[]; code: string } {
    const list = all.filter(canDraw);
    const pair = beside ? pairAt(list) : -1;
    const parts: AreaPart[] = [];
    const code: string[] = [];

    list.forEach((tried, at) => {
        if (at === pair) {
            const other = list[at + 1];
            parts.push({
                kind: 'side-by-side',
                label: '',
                inside: [tried, other].map((one) => ({
                    title: '',
                    parts: [drawn(one)],
                })),
            });
            code.push(
                `Part::sideBySide(\n    [${indented(written(tried), 4)}],\n    [${indented(written(other), 4)}],\n)`,
            );
        } else if (pair === -1 || at !== pair + 1) {
            parts.push(drawn(tried));
            code.push(written(tried));
        }
    });

    return {
        parts,
        code: `return [\n${code.map((one) => `    ${indented(one, 4)},\n`).join('')}];`,
    };
}
