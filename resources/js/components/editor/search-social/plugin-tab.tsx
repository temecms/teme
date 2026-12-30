import { useState } from 'react';
import { DecimalInput } from '@/components/editor/decimal-input';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PluginMark } from '@/components/ui/plugin-mark';
import { SelectField } from '@/components/ui/select-field';
import { TextButton } from '@/components/ui/text-button';
import { Textarea } from '@/components/ui/textarea';
import { __ } from '@/lib/i18n';
import type {
    PluginCheckResult,
    PluginSearchField,
    PluginSearchTab,
} from '@/types/editor';
import { OwnFieldControl } from '@/components/editor/spots/own-field-control';
import { BoxRow } from './box-row';

type Values = Record<string, unknown>;

/** A field's id on the page, so a check can put the cursor on it. */
export function pluginFieldId(tab: string, key: string): string {
    return `editor-${tab}-${key}`;
}

/** The tab's values as the item's fields keep them: one object, or none yet. */
export function tabValues(value: unknown): Values {
    return value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Values)
        : {};
}

/** A stored value as text: a string, a number or a yes or no; '' for anything else. */
function asText(value: unknown): string {
    return typeof value === 'string' ||
        typeof value === 'number' ||
        typeof value === 'boolean'
        ? String(value)
        : '';
}

/** One value in words, for the summary; null when it says nothing. */
function said(field: PluginSearchField, value: unknown): string | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    if (field.type === 'boolean') {
        return value === true ? __('Yes') : null;
    }

    if (field.type === 'select') {
        return (
            field.options.find((option) => option.value === asText(value))
                ?.label ?? asText(value)
        );
    }

    if (Array.isArray(value)) {
        const entries = value
            .map((entry) =>
                field.type === 'multiselect'
                    ? (field.options.find(
                          (option) => option.value === asText(entry),
                      )?.label ?? asText(entry))
                    : asText(entry),
            )
            .filter((entry) => entry !== '');

        return entries.length === 0 ? null : entries.join(', ');
    }

    return asText(value);
}

/**
 * The tab's one-line summary (docs/guides/developers/plugins/seo.md): each
 * summary field that holds a value, by its label; else that none is set.
 */
export function tabSummary(tab: PluginSearchTab, value: unknown): string {
    const values = tabValues(value);
    const parts = tab.fields
        .filter((field) => field.summary)
        .flatMap((field) => {
            const words = said(field, values[field.key]);

            return words === null ? [] : [`${field.label}: ${words}`];
        });

    return parts.length === 0 ? __('Nothing set yet.') : parts.join(' · ');
}

/**
 * A plugin's tab in Search and social, drawn by core from what its manifest
 * declares, marked as the plugin's: its line, its summary, then its fields
 * as the box's rows. Its values are saved with the item's revision.
 */
export function PluginTab({
    tab,
    value,
    onChange,
}: {
    tab: PluginSearchTab;
    value: unknown;
    onChange: (next: Values) => void;
}) {
    return (
        <div
            className="divide-line grid grid-cols-1 divide-y"
            data-test={`search-tab-${tab.code}`}
        >
            <div className="grid gap-1 px-6 py-5">
                <PluginMark name={tab.plugin} />
                {tab.description !== '' && (
                    <p className="text-ink-2 text-caption">{tab.description}</p>
                )}
                <p
                    className="text-small"
                    data-test={`search-tab-summary-${tab.code}`}
                >
                    {tabSummary(tab, value)}
                </p>
            </div>
            <PluginRows tab={tab} value={value} onChange={onChange} />
        </div>
    );
}

/**
 * A plugin's own fields as the box's rows: in its tab, or on the Search tab
 * under the result preview (issue 1933), where each row carries the plugin's
 * mark and, under the field, what the plugin's check of it says.
 */
export function PluginRows({
    tab,
    value,
    onChange,
    checks,
    onSeeChecks,
}: {
    tab: PluginSearchTab;
    value: unknown;
    onChange: (next: Values) => void;
    /** The plugin's checks, given on the Search tab, where the rows stand among core's. */
    checks?: PluginCheckResult[];
    /** Opens the checks at this plugin's. */
    onSeeChecks?: () => void;
}) {
    const values = tabValues(value);
    const set = (key: string, next: unknown) => {
        const changed: Values = { ...values, [key]: next };

        if (
            next === null ||
            next === '' ||
            next === false ||
            (Array.isArray(next) && next.length === 0)
        ) {
            delete changed[key];
        }

        onChange(changed);
    };

    // A check speaks of the version saved last, so it says nothing of what was typed since.
    const [checked, setChecked] = useState({ checks, values });

    if (checked.checks !== checks) {
        setChecked({ checks, values });
    }

    const typedSince = (key: string) =>
        JSON.stringify(checked.values[key]) !== JSON.stringify(values[key]);

    return (
        <>
            {tab.fields.map((field) => {
                const id = pluginFieldId(tab.key, field.key);
                const hint =
                    field.description !== '' ? `${id}-hint` : undefined;
                const said = checks?.find(
                    (check) => check.ownField === field.key,
                );
                const described = [
                    hint,
                    said === undefined ? undefined : `${id}-check`,
                ]
                    .filter((each) => each !== undefined)
                    .join(' ');

                return (
                    <BoxRow
                        key={field.key}
                        guide={
                            <>
                                {field.type !== 'boolean' && (
                                    <Label htmlFor={id}>{field.label}</Label>
                                )}
                                {hint !== undefined && (
                                    <p
                                        id={hint}
                                        className="text-ink-2 text-caption"
                                    >
                                        {field.description}
                                    </p>
                                )}
                                {checks !== undefined && (
                                    <PluginMark name={tab.plugin} />
                                )}
                            </>
                        }
                    >
                        <OwnFieldControl
                            code={tab.code}
                            plugin={tab.plugin}
                            id={id}
                            hint={described === '' ? undefined : described}
                            field={field}
                            value={values[field.key]}
                            onChange={(next) => set(field.key, next)}
                        />
                        {checks !== undefined && (
                            <p
                                role="status"
                                data-test={`search-field-check-${tab.code}-${field.key}`}
                                className="text-small text-ink-2"
                            >
                                {said !== undefined && (
                                    <>
                                        <span id={`${id}-check`}>
                                            {typedSince(field.key)
                                                ? __(
                                                      'Checked again when you save.',
                                                  )
                                                : said.message}
                                        </span>{' '}
                                        {checks.length > 1 && (
                                            <TextButton onClick={onSeeChecks}>
                                                {__('See all')}
                                            </TextButton>
                                        )}
                                    </>
                                )}
                            </p>
                        )}
                    </BoxRow>
                );
            })}
        </>
    );
}

/**
 * A select's options, with the saved value among them when the plugin, which
 * lists them itself, doesn't list it now: it stays until someone changes it.
 */
function optionsWith(
    field: PluginSearchField,
    value: string,
): PluginSearchField['options'] {
    return field.choices === 'plugin' &&
        value !== '' &&
        !field.options.some((option) => option.value === value)
        ? [
              { value, label: __(':value, as saved', { value }) },
              ...field.options,
          ]
        : field.options;
}

/** A stored list as its entries' text; none for anything else. */
function entriesOf(value: unknown): string[] {
    return Array.isArray(value) ? value.map((entry) => asText(entry)) : [];
}

/**
 * One of a plugin's own fields as a control, by its kind; also drawn in the
 * side panel's section (PluginSideSection).
 */
export function PluginFieldControl({
    id,
    hint,
    field,
    value,
    onChange,
}: {
    id: string;
    hint: string | undefined;
    field: PluginSearchField;
    value: unknown;
    onChange: (next: unknown) => void;
}) {
    switch (field.type) {
        case 'boolean':
            return (
                <div className="flex min-h-6 items-center gap-2">
                    <Checkbox
                        id={id}
                        aria-describedby={hint}
                        checked={value === true}
                        onCheckedChange={(next) => onChange(next === true)}
                    />
                    <Label htmlFor={id}>{field.label}</Label>
                </div>
            );
        case 'select':
            return (
                <SelectField
                    id={id}
                    aria-describedby={hint}
                    options={optionsWith(field, asText(value))}
                    emptyLabel={__('None')}
                    value={asText(value)}
                    onValueChange={(next) =>
                        onChange(next === '' ? null : next)
                    }
                />
            );
        case 'multiselect': {
            const chosen = entriesOf(value);

            return (
                <div
                    id={id}
                    role="group"
                    aria-label={field.label}
                    aria-describedby={hint}
                    className="grid gap-2"
                >
                    {field.options.map((option) => (
                        <div
                            key={option.value}
                            className="flex min-h-6 items-center gap-2"
                        >
                            <Checkbox
                                id={`${id}-${option.value}`}
                                checked={chosen.includes(option.value)}
                                onCheckedChange={(next) =>
                                    onChange(
                                        next === true
                                            ? [...chosen, option.value]
                                            : chosen.filter(
                                                  (each) =>
                                                      each !== option.value,
                                              ),
                                    )
                                }
                            />
                            <Label htmlFor={`${id}-${option.value}`}>
                                {option.label}
                            </Label>
                        </div>
                    ))}
                </div>
            );
        }
        case 'list':
            return (
                <Textarea
                    id={id}
                    aria-describedby={hint}
                    rows={3}
                    placeholder={__('One on each line')}
                    value={entriesOf(value).join('\n')}
                    onChange={(event) =>
                        onChange(
                            event.target.value === ''
                                ? null
                                : event.target.value.split('\n'),
                        )
                    }
                />
            );
        case 'date':
            return (
                <Input
                    id={id}
                    aria-describedby={hint}
                    type="date"
                    value={typeof value === 'string' ? value : ''}
                    onChange={(event) => onChange(event.target.value)}
                />
            );
        case 'textarea':
            return (
                <Textarea
                    id={id}
                    aria-describedby={hint}
                    rows={3}
                    maxLength={field.maxLength ?? undefined}
                    value={typeof value === 'string' ? value : ''}
                    onChange={(event) => onChange(event.target.value)}
                />
            );
        case 'number':
            return (
                <DecimalInput
                    id={id}
                    aria-describedby={hint}
                    min={field.min ?? undefined}
                    max={field.max ?? undefined}
                    value={value}
                    onChange={onChange}
                />
            );
        default:
            return (
                <Input
                    id={id}
                    aria-describedby={hint}
                    type={
                        field.type === 'url' || field.type === 'email'
                            ? field.type
                            : 'text'
                    }
                    maxLength={field.maxLength ?? undefined}
                    value={typeof value === 'string' ? value : ''}
                    onChange={(event) => onChange(event.target.value)}
                />
            );
    }
}
