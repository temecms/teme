import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { RadioGroup, RadioGroupChoice } from '@/components/ui/radio-group';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __ } from '@/lib/i18n';
import { inTreeOrder } from '@/lib/term-tree';

/** Every item has the term, none has it, or some have. */
export type TriState = 'on' | 'off' | 'mixed';

/** Past this many people, a box to find one by name. */
const FIND_PAST = 8;

/** Whether a name has the letters typed, whatever their case. */
const has = (name: string, typed: string): boolean =>
    name.toLocaleLowerCase().includes(typed.trim().toLocaleLowerCase());

/**
 * One thing a bulk edit can change, on a line of its own: its name, and "No
 * change" until something is chosen, which the line then says. It opens to
 * the choices.
 */
export function BulkEditRow({
    name,
    change,
    open,
    onOpen,
    testId,
    children,
}: {
    name: string;
    /** What is chosen, in words; empty for no change. */
    change: string;
    open: boolean;
    onOpen: (open: boolean) => void;
    testId: string;
    children: ReactNode;
}) {
    return (
        <Collapsible
            open={open}
            onOpenChange={onOpen}
            data-test={`bulk-edit-${testId}`}
            className="border-line border-t first:border-t-0"
        >
            <CollapsibleTrigger className="group hover:bg-surface-2 focus-visible:outline-ring flex min-h-12 w-full cursor-pointer items-center gap-4 px-6 py-2 text-start outline-none focus-visible:outline-2 focus-visible:-outline-offset-2">
                <span className="grid min-w-0 flex-1 sm:grid-cols-2 sm:gap-4">
                    <span className="text-body font-semibold">{name}</span>
                    <span
                        data-test="bulk-edit-change"
                        className={
                            change === ''
                                ? 'text-body text-ink-3'
                                : 'text-body text-accent-ink font-medium break-words'
                        }
                    >
                        {change === '' ? __('No change') : change}
                    </span>
                </span>
                <ChevronDown
                    aria-hidden="true"
                    className="text-ink-3 size-4 shrink-0 transition-transform duration-(--dur-1) group-data-[state=open]:rotate-180"
                />
            </CollapsibleTrigger>
            <CollapsibleContent className="grid gap-3 px-6 pt-1 pb-5">
                {children}
            </CollapsibleContent>
        </Collapsible>
    );
}

/** One of a few answers, or no change. */
export function BulkChoice({
    id,
    name,
    value,
    options,
    note,
    disabled,
    onChange,
}: {
    id: string;
    name: string;
    value: string;
    options: { value: string; label: string }[];
    /** What the choice means for these items. */
    note?: string;
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    return (
        <>
            <RadioGroup
                aria-label={name}
                value={value}
                onValueChange={onChange}
                disabled={disabled}
                className="flex flex-wrap gap-x-6 gap-y-2"
            >
                {[{ value: '', label: __('No change') }, ...options].map(
                    (option) => (
                        <RadioGroupChoice
                            key={option.value}
                            id={`${id}-${option.value}`}
                            value={option.value}
                            label={option.label}
                        />
                    ),
                )}
            </RadioGroup>
            {note !== undefined && (
                <p role="status" className="text-small text-ink-2">
                    {note}
                </p>
            )}
        </>
    );
}

/** One person of many: a line each in a list that scrolls, with a box to find one once there are more than a few. */
export function BulkPerson({
    id,
    name,
    people,
    value,
    disabled,
    onChange,
}: {
    id: string;
    name: string;
    people: { value: number; label: string }[];
    value: string;
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    const [typed, setTyped] = useState('');
    const found = people.filter((person) => has(person.label, typed));

    return (
        <>
            {people.length > FIND_PAST && (
                <Input
                    type="search"
                    value={typed}
                    aria-label={__('Find a person')}
                    placeholder={__('Find one of :count people', {
                        count: people.length.toLocaleString(),
                    })}
                    onChange={(event) => setTyped(event.target.value)}
                />
            )}
            <ScrollArea className="border-line max-h-56 rounded-md border p-3">
                <RadioGroup
                    aria-label={name}
                    value={value}
                    onValueChange={onChange}
                    disabled={disabled}
                    className="gap-3"
                >
                    {typed.trim() === '' && (
                        <RadioGroupChoice
                            id={`${id}-none`}
                            value=""
                            label={__('No change')}
                        />
                    )}
                    {found.map((person) => (
                        <RadioGroupChoice
                            key={person.value}
                            id={`${id}-${person.value}`}
                            value={String(person.value)}
                            label={person.label}
                        />
                    ))}
                </RadioGroup>
                {found.length === 0 && (
                    <p className="text-small text-ink-2">
                        {__('Nobody has those letters.')}
                    </p>
                )}
            </ScrollArea>
        </>
    );
}

/** What a term's box says of all the items, beside its name. */
function stateWords(state: TriState, touched: boolean, some: boolean): string {
    if (state === 'mixed') {
        return some ? __('Some have it') : '';
    }

    if (!touched) {
        return '';
    }

    return state === 'on' ? __('Added to all') : __('Removed from all');
}

/** A taxonomy that nests, as its tree, with a box to find one: each box adds the term to all, removes it from all, or leaves each as it is. */
export function BulkTerms({
    id,
    name,
    terms,
    stateOf,
    touched,
    known,
    disabled,
    onPress,
}: {
    id: string;
    name: string;
    terms: { id: string; name: string; parentId: string | null }[];
    stateOf: (termId: string) => TriState;
    /** Whether the person changed this term's box. */
    touched: (termId: string) => boolean;
    /** Whether the page knows which of the items have each term; not while every match is chosen. */
    known: boolean;
    disabled: boolean;
    onPress: (termId: string) => void;
}) {
    const [typed, setTyped] = useState('');
    const found = inTreeOrder(terms).filter(({ term }) =>
        has(term.name, typed),
    );

    return (
        <>
            {terms.length > FIND_PAST && (
                <Input
                    type="search"
                    value={typed}
                    aria-label={__('Find in :name', { name })}
                    placeholder={__('Find one')}
                    onChange={(event) => setTyped(event.target.value)}
                />
            )}
            <ScrollArea className="border-line max-h-56 rounded-md border p-2">
                <ul aria-label={name}>
                    {found.map(({ term, depth }) => {
                        const state = stateOf(term.id);

                        return (
                            <li
                                key={term.id}
                                className="flex min-h-8 items-center gap-2 ps-(--indent)"
                                style={
                                    {
                                        '--indent': `${typed.trim() === '' ? depth * 20 : 0}px`,
                                    } as CSSProperties
                                }
                            >
                                <Checkbox
                                    id={`${id}-${term.id}`}
                                    disabled={disabled}
                                    checked={
                                        state === 'mixed'
                                            ? 'indeterminate'
                                            : state === 'on'
                                    }
                                    onCheckedChange={() => onPress(term.id)}
                                />
                                <label
                                    htmlFor={`${id}-${term.id}`}
                                    className="text-body min-w-0 flex-1 cursor-pointer break-words"
                                >
                                    {term.name}
                                </label>
                                <span className="text-small text-ink-3 shrink-0">
                                    {stateWords(state, touched(term.id), known)}
                                </span>
                            </li>
                        );
                    })}
                </ul>
                {found.length === 0 && (
                    <p className="text-small text-ink-2 p-1">
                        {terms.length === 0
                            ? __('There are none yet.')
                            : __('None has those letters.')}
                    </p>
                )}
            </ScrollArea>
            <p className="text-small text-ink-3">
                {__(
                    'Press once to add it to all, again to remove it from all, and again to leave each as it is.',
                )}
            </p>
        </>
    );
}
