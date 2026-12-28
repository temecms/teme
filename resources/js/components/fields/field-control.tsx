import { ContentField } from '@/components/fields/content-field';
import { useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { SelectField } from '@/components/ui/select-field';
import { Switch } from '@/components/ui/switch';
import { TimeField } from '@/components/ui/time-field';
import { __ } from '@/lib/i18n';
import TextLink from '@/components/text-link';
import type { CardMedia, FieldDefinition, SecretStatus } from '@/types';
import { HoursSetting } from './hours-setting';
import { MediaSetting } from './media-setting';
import { PairsSetting } from './pairs-setting';
import { SecretControl } from './secret-control';
import { SwitchesSetting } from './switches-setting';

const controlClass =
    'border-edge bg-surface text-body focus-visible:outline-ring w-full rounded-md border px-3 py-2 focus-visible:outline-2 focus-visible:outline-offset-0';

type Props = {
    /** The control's own id, which SettingsField's label points at. */
    id: string;
    field: FieldDefinition;
    name: string;
    value: unknown;
    secret?: SecretStatus;
    /** A media setting's chosen image, or null when none or gone. */
    media?: CardMedia | null;
    /** Shown but not changeable; a disabled control sends nothing (1.8d). */
    disabled?: boolean;
    /** A select's chosen value, told as it is chosen, for a form that keeps it without waiting on the control's hidden input. */
    onSelect?: (value: string) => void;
    /** The server found a problem with this value, which SettingsField draws under it. */
    invalid?: boolean;
};

export function FieldControl({
    id,
    field,
    name,
    value,
    secret,
    media,
    disabled,
    onSelect,
    invalid,
}: Props) {
    // SettingsField draws the hint and the error under these ids.
    const describedBy = `${id}-hint ${id}-error`;
    const text =
        typeof value === 'string' || typeof value === 'number'
            ? String(value)
            : '';

    switch (field.type) {
        case 'textarea':
            return (
                <textarea
                    id={id}
                    aria-describedby={describedBy}
                    aria-invalid={invalid || undefined}
                    name={name}
                    defaultValue={text}
                    required={field.required}
                    maxLength={field.maxLength ?? undefined}
                    rows={4}
                    disabled={disabled}
                    className={controlClass}
                />
            );
        case 'time':
            // Teme's own picker, in the admin's language; the value is HH:MM (issue 895).
            return (
                <TimeField
                    id={id}
                    aria-label={field.label}
                    aria-describedby={describedBy}
                    aria-invalid={invalid || undefined}
                    name={name}
                    defaultValue={text}
                    required={field.required}
                    disabled={disabled}
                />
            );
        case 'number':
            return (
                <div className="flex items-center gap-2">
                    <Input
                        id={id}
                        aria-describedby={describedBy}
                        aria-invalid={invalid || undefined}
                        type="number"
                        name={name}
                        // A number with an example reads 0 as empty: the example says what that means, such as "No minimum".
                        defaultValue={
                            field.example && Number(value) === 0 ? '' : text
                        }
                        placeholder={field.example ?? undefined}
                        required={field.required}
                        min={field.min ?? undefined}
                        max={field.max ?? undefined}
                        disabled={disabled}
                        className="w-32 tabular-nums"
                    />
                    {field.unit !== null && field.unit !== undefined && (
                        <span
                            data-test="field-unit"
                            className="text-body text-ink-2"
                        >
                            {field.unit}
                        </span>
                    )}
                </div>
            );
        case 'boolean':
            return (
                <div className="flex items-center gap-2">
                    <input
                        type="hidden"
                        name={name}
                        value="0"
                        disabled={disabled}
                    />
                    <Switch
                        id={id}
                        aria-describedby={describedBy}
                        aria-invalid={invalid || undefined}
                        name={name}
                        value="1"
                        defaultChecked={value === true}
                        disabled={disabled}
                    />
                </div>
            );
        case 'select': {
            const choices = Object.entries(field.options).map(
                ([optionValue, label]) => ({ value: optionValue, label }),
            );

            return (
                <SelectField
                    id={id}
                    aria-describedby={describedBy}
                    aria-invalid={invalid || undefined}
                    name={name}
                    options={choices}
                    defaultValue={text}
                    onValueChange={onSelect}
                    disabled={disabled}
                    className="w-80 max-w-full"
                />
            );
        }
        case 'timezone':
            return (
                <TimezoneControl
                    id={id}
                    name={name}
                    options={field.options}
                    value={text}
                    describedBy={describedBy}
                    disabled={disabled}
                />
            );
        case 'switches':
            return (
                <SwitchesSetting
                    id={id}
                    name={name}
                    choices={field.choices ?? []}
                    value={value}
                    disabled={disabled}
                />
            );
        case 'multiselect':
            return (
                <Choices
                    id={id}
                    name={name}
                    options={field.options}
                    value={value}
                    disabled={disabled}
                    unavailable={field.unavailable}
                />
            );
        case 'term':
        case 'type': {
            if (
                field.multiple &&
                (field.type === 'term' || field.type === 'type')
            ) {
                return (
                    <Choices
                        id={id}
                        name={name}
                        options={field.options}
                        value={value}
                        disabled={disabled}
                    />
                );
            }

            // The site's own terms or types; one that is gone shows as none
            // chosen, so a save asks for one the site has.
            const choices = Object.entries(field.options).map(
                ([optionValue, label]) => ({ value: optionValue, label }),
            );

            return (
                <SelectField
                    id={id}
                    aria-describedby={describedBy}
                    aria-invalid={invalid || undefined}
                    name={name}
                    options={choices}
                    emptyLabel={
                        field.type === 'term'
                            ? __('Choose a term')
                            : __('Choose a type')
                    }
                    defaultValue={
                        choices.some((choice) => choice.value === text)
                            ? text
                            : ''
                    }
                    disabled={disabled}
                />
            );
        }
        case 'media':
            return (
                <MediaSetting
                    id={id}
                    field={field}
                    name={name}
                    value={value}
                    media={media}
                    disabled={disabled}
                />
            );
        case 'pairs':
            return (
                <PairsSetting
                    field={field}
                    name={name}
                    value={value}
                    disabled={disabled}
                />
            );
        case 'urls':
            return (
                <textarea
                    id={id}
                    aria-describedby={describedBy}
                    aria-invalid={invalid || undefined}
                    name={name}
                    defaultValue={
                        Array.isArray(value)
                            ? value
                                  .filter((line) => typeof line === 'string')
                                  .join('\n')
                            : text
                    }
                    rows={4}
                    spellCheck={false}
                    autoComplete="off"
                    placeholder="https://"
                    disabled={disabled}
                    className={`${controlClass} font-mono`}
                />
            );
        case 'person': {
            // A person whose account is gone shows as nobody chosen, so a
            // save asks for someone rather than sending their ID.
            const people = field.people ?? [];

            if (field.multiple) {
                // Several people, ticked, in the order chosen; the accounts
                // that are gone were dropped from the list (issue 858).
                return (
                    <>
                        <Choices
                            id={id}
                            name={name}
                            options={Object.fromEntries(
                                people.map((person) => [
                                    person.value,
                                    person.label,
                                ]),
                            )}
                            value={value}
                            disabled={disabled}
                        />
                        {(field.removed ?? 0) > 0 && (
                            <p className="text-small text-warn-ink mt-2">
                                {__(
                                    'Removed :count person whose account is gone. Save to keep the list as shown.',
                                    { count: String(field.removed) },
                                )}
                            </p>
                        )}
                    </>
                );
            }

            return (
                <SelectField
                    id={id}
                    aria-describedby={describedBy}
                    aria-invalid={invalid || undefined}
                    name={name}
                    options={people}
                    emptyLabel="Choose a person"
                    defaultValue={
                        people.some((person) => person.value === text)
                            ? text
                            : ''
                    }
                    disabled={disabled}
                />
            );
        }
        case 'content':
            return (
                <ContentField
                    id={id}
                    name={name}
                    value={text}
                    describedBy={describedBy}
                    disabled={disabled}
                />
            );
        case 'hours':
            return (
                <HoursSetting
                    field={field}
                    name={name}
                    value={value}
                    disabled={disabled}
                />
            );
        case 'secret':
            return (
                <SecretControl
                    id={id}
                    name={name}
                    describedBy={describedBy}
                    secret={secret}
                    disabled={disabled}
                    generate={field.generate ?? null}
                />
            );
        default:
            return (
                <Input
                    id={id}
                    aria-describedby={describedBy}
                    aria-invalid={invalid || undefined}
                    type={
                        field.type === 'email'
                            ? 'email'
                            : field.type === 'url'
                              ? 'url'
                              : 'text'
                    }
                    name={name}
                    defaultValue={text}
                    required={field.required}
                    maxLength={field.maxLength ?? undefined}
                    placeholder={field.example ?? undefined}
                    disabled={disabled}
                    className={field.type === 'email' ? 'w-full' : undefined}
                />
            );
    }
}

/**
 * A time zone, chosen from a list typed into: there are hundreds. Each
 * reads as the server names it, such as "Africa/Lagos (WAT, UTC+1)".
 */
function TimezoneControl({
    id,
    name,
    options,
    value,
    describedBy,
    disabled,
}: {
    id: string;
    name: string;
    options: Record<string, string>;
    value: string;
    describedBy: string;
    disabled?: boolean;
}) {
    const choices: ComboboxOption[] = Object.entries(options).map(
        ([optionValue, label]) => ({ value: optionValue, label }),
    );
    const [chosen, setChosen] = useState<ComboboxOption | null>(
        choices.find((choice) => choice.value === value) ?? null,
    );

    return (
        <div className="w-80 max-w-full">
            <Combobox
                id={id}
                options={choices}
                value={chosen}
                onValueChange={setChosen}
                placeholder={__('Choose a time zone')}
                searchPlaceholder={__('Find a time zone')}
                emptyText={__('No time zone matches.')}
                aria-describedby={describedBy}
                disabled={disabled}
            />
            <input
                type="hidden"
                name={name}
                value={chosen?.value ?? ''}
                disabled={disabled}
            />
        </div>
    );
}

/** The most options drawn as ticked boxes. */
const MOST_BOXES = 12;

/**
 * Several of a long list of options: the chosen ones, each with its cross,
 * under a list to search and tick. What was chosen and is no longer offered
 * is left out, as an unticked box would be.
 */
function LongChoices({
    id,
    name,
    options,
    value,
    disabled,
}: {
    id: string;
    name: string;
    options: Record<string, string>;
    value: unknown;
    disabled?: boolean;
}) {
    const choices: ComboboxOption[] = Object.entries(options).map(
        ([optionValue, label]) => ({
            value: optionValue,
            label,
            keywords: [optionValue],
        }),
    );
    const [chosen, setChosen] = useState<ComboboxOption[]>(() =>
        Array.isArray(value)
            ? choices.filter((choice) => value.includes(choice.value))
            : [],
    );

    return (
        <div
            role="group"
            aria-labelledby={`${id}-label`}
            className="w-80 max-w-full"
            data-test="long-choices"
        >
            {/* Sent when nothing is chosen, so clearing the selection saves. */}
            <input
                type="hidden"
                name={`${name}[]`}
                value=""
                disabled={disabled}
            />
            <Combobox
                multiple
                id={id}
                options={choices}
                value={chosen}
                onValueChange={setChosen}
                placeholder={__('None chosen')}
                searchPlaceholder={__('Find one')}
                triggerLabel={
                    chosen.length === 0
                        ? undefined
                        : __(':count chosen', { count: chosen.length })
                }
                removeLabel={(option) =>
                    __('Remove :name', { name: option.label })
                }
                name={disabled ? undefined : `${name}[]`}
                aria-describedby={`${id}-hint ${id}-error`}
                disabled={disabled}
            />
        </div>
    );
}

/**
 * Ticked boxes for a setting that holds several of its options; more than
 * three sit in two columns, and a long list is a picker. The group is named by the field's label.
 */
function Choices({
    id,
    name,
    options,
    value,
    disabled,
    unavailable,
}: {
    id: string;
    name: string;
    options: Record<string, string>;
    value: unknown;
    disabled?: boolean;
    unavailable?: FieldDefinition['unavailable'];
}) {
    const columns = Object.keys(options).length > 3;

    // A long list, such as every country, is searched, never hundreds of boxes (issue 1758).
    if (Object.keys(options).length > MOST_BOXES && unavailable === undefined) {
        return (
            <LongChoices
                id={id}
                name={name}
                options={options}
                value={value}
                disabled={disabled}
            />
        );
    }

    return (
        <div
            id={id}
            role="group"
            aria-labelledby={`${id}-label`}
            aria-describedby={`${id}-hint ${id}-error`}
            className={`grid gap-2 ${columns ? 'sm:grid-cols-2' : ''}`}
        >
            {/* Sent when nothing is ticked, so clearing the selection saves. */}
            <input
                type="hidden"
                name={`${name}[]`}
                value=""
                disabled={disabled}
            />
            {Object.entries(options).map(([optionValue, label]) => {
                const blocked = unavailable?.[optionValue];
                const ticked =
                    Array.isArray(value) && value.includes(optionValue);

                if (blocked) {
                    // Greyed and unticked with its reason; an earlier choice rides along unchanged.
                    return (
                        <div key={optionValue} className="grid gap-1">
                            <label className="text-body text-ink-3 flex items-center gap-2">
                                <Checkbox
                                    checked={false}
                                    disabled
                                    aria-describedby={`${id}-${optionValue}-why`}
                                />
                                {label}
                            </label>
                            {ticked && (
                                <input
                                    type="hidden"
                                    name={`${name}[]`}
                                    value={optionValue}
                                    disabled={disabled}
                                />
                            )}
                            <p
                                id={`${id}-${optionValue}-why`}
                                className="text-small text-ink-3"
                            >
                                {blocked.reason}{' '}
                                {blocked.href !== null &&
                                    blocked.linkLabel !== null && (
                                        <TextLink href={blocked.href}>
                                            {blocked.linkLabel}
                                        </TextLink>
                                    )}
                            </p>
                        </div>
                    );
                }

                return (
                    <label
                        key={optionValue}
                        className="text-body text-ink flex items-center gap-2"
                    >
                        <Checkbox
                            name={`${name}[]`}
                            value={optionValue}
                            defaultChecked={ticked}
                            disabled={disabled}
                        />
                        {label}
                    </label>
                );
            })}
        </div>
    );
}
