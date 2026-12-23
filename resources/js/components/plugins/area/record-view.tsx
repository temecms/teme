import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { FormPanel } from '@/components/patterns/form-page';
import { Notice } from '@/components/ui/notice';
import { formatDateTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import { visibleKeys } from '@/lib/visible-when';
import type { AreaField, PluginRecordPageProps } from '@/types/plugin-area';

const LINK =
    'text-accent-ink font-medium underline-offset-2 hover:underline [overflow-wrap:anywhere]';

/** Several values, one a line. */
function List({ children }: { children: ReactNode[] }) {
    return <ul className="grid gap-1.5">{children}</ul>;
}

/** The names of what a choice field holds, in its order; a value with no name as it is. */
function names(value: unknown, choices: { value: string; label: string }[]) {
    return (Array.isArray(value) ? value : [value])
        .map((one) => String(one ?? ''))
        .filter((one) => one !== '')
        .map(
            (one) =>
                choices.find((choice) => choice.value === one)?.label ?? one,
        );
}

/** One field's value to read, or null when there is nothing to show. */
function shownValue(field: AreaField, value: unknown): ReactNode {
    if (field.type === 'boolean') {
        return value === true ? __('Yes') : __('No');
    }

    if (field.type === 'repeater') {
        const items = (Array.isArray(value) ? value : []).filter(
            (item): item is Record<string, unknown> =>
                typeof item === 'object' && item !== null,
        );

        return items.length === 0 ? null : (
            <List>
                {items.map((item, index) => (
                    <li key={index} className="flex flex-wrap gap-x-2">
                        {field.fields
                            .filter((sub) =>
                                visibleKeys(field.fields, item).has(sub.key),
                            )
                            .map((sub, at) => ({
                                key: sub.key,
                                at,
                                shown: shownValue(sub, item[sub.key]),
                            }))
                            .filter((sub) => sub.shown !== null)
                            .map((sub) => (
                                <span
                                    key={sub.key}
                                    className={
                                        sub.at === 0 ? undefined : 'text-ink-3'
                                    }
                                >
                                    {sub.shown}
                                </span>
                            ))}
                    </li>
                ))}
            </List>
        );
    }

    if (field.type === 'items' || field.type === 'terms') {
        const held = Array.isArray(value) ? value.map(String) : [];
        const chips = field.chips.filter(
            (chip) => held.includes(chip.value) && (chip.label ?? '') !== '',
        );

        return chips.length === 0 ? null : (
            <List>
                {chips.map((chip) => (
                    <li key={chip.value}>
                        {chip.href === undefined ? (
                            chip.label
                        ) : (
                            <Link href={chip.href} className={LINK}>
                                {chip.label}
                            </Link>
                        )}
                    </li>
                ))}
            </List>
        );
    }

    if (
        ['select', 'multiselect', 'types', 'region', 'person'].includes(
            field.type,
        )
    ) {
        const held = names(
            value,
            field.type === 'person' ? (field.people ?? []) : field.choices,
        );

        return held.length === 0 ? null : held.join(', ');
    }

    const text =
        typeof value === 'string' || typeof value === 'number'
            ? String(value)
            : '';

    if (text === '') {
        return null;
    }

    switch (field.type) {
        case 'number':
            return new Intl.NumberFormat().format(Number(text));
        case 'datetime':
            return Number.isNaN(Date.parse(text)) ? text : formatDateTime(text);
        case 'url':
            return /^https?:\/\//i.test(text) ? (
                <a
                    href={text}
                    target="_blank"
                    rel="noopener noreferrer"
                    className={LINK}
                >
                    {text}
                    <span className="sr-only">
                        {__('(opens in a new tab)')}
                    </span>
                </a>
            ) : (
                text
            );
        case 'code':
            return (
                <code className="text-small block font-mono [overflow-wrap:anywhere] whitespace-pre-wrap">
                    {text}
                </code>
            );
        case 'textarea':
            return <span className="whitespace-pre-line">{text}</span>;
        default:
            return text;
    }
}

/**
 * A report in a plugin's area (issue 1187): the record's fields to read, with
 * no input and no Save. A field with nothing in it says None.
 */
export function RecordView({
    sections,
    shown,
    values,
    failed,
}: {
    sections: PluginRecordPageProps['sections'];
    shown: Set<string>;
    values: Record<string, unknown>;
    failed: string | null;
}) {
    return (
        <div data-test="record-view">
            {failed !== null && (
                <Notice tone="danger" className="mb-4">
                    {failed}
                </Notice>
            )}
            {sections.map((section) => (
                <FormPanel
                    key={section.id}
                    title={
                        sections.length > 1 && section.label !== ''
                            ? section.label
                            : undefined
                    }
                    description={
                        section.description !== ''
                            ? section.description
                            : undefined
                    }
                >
                    <dl className="grid gap-x-5 gap-y-1 sm:grid-cols-[10rem_minmax(0,1fr)] sm:gap-y-3.5">
                        {section.fields
                            .filter((field) => shown.has(field.key))
                            .map((field) => (
                                <div key={field.key} className="contents">
                                    <dt className="text-small text-ink-3 pt-px">
                                        {field.label}
                                    </dt>
                                    <dd
                                        className="text-body text-ink min-w-0 [overflow-wrap:anywhere] max-sm:mb-3"
                                        data-field={field.key}
                                    >
                                        {shownValue(
                                            field,
                                            values[field.key],
                                        ) ?? (
                                            <span className="text-ink-3">
                                                {__('None')}
                                            </span>
                                        )}
                                    </dd>
                                </div>
                            ))}
                    </dl>
                </FormPanel>
            ))}
        </div>
    );
}
