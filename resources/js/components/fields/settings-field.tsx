import { OctagonAlertIcon } from 'lucide-react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { __ } from '@/lib/i18n';
import type { CardMedia, FieldDefinition, SecretStatus } from '@/types';
import { FieldControl } from './field-control';
import { HelpMark, LookControl, WithButton } from './field-layout';
import { OwnSetting } from './own-setting';

type Props = {
    field: FieldDefinition;
    value: unknown;
    secret?: SecretStatus;
    /** A media setting's chosen image, or null when none or gone. */
    media?: CardMedia | null;
    error?: string;
    /** The control's form name; the settings screen's `values[key]` when not given. */
    name?: string;
    /** Shown but not changeable, and sent with nothing (1.8d). */
    disabled?: boolean;
    /** A select's chosen value, told as it is chosen. */
    onSelect?: (value: string) => void;
    /** Why it does nothing for now, said before its help while a condition greys it. */
    reason?: string;
    /** The control's own id, where the same field may show twice on a page (issue 1670); field-{key} when not given. */
    id?: string;
};

/** A field, and the mark Find a setting puts on the one it lands on. */
const FIELD_CLASS =
    'grid gap-1 rounded-md data-found:bg-accent-soft data-found:-m-2 data-found:p-2';

/**
 * One setting, drawn as a field (docs/architecture/design-system.md, 4.11):
 * the label above, the control, the help, then the error, each line keeping
 * the ids the control points at, made from its own.
 */
export function SettingsField({
    field,
    value,
    secret,
    media,
    error,
    name,
    disabled,
    onSelect,
    reason,
    id = `field-${field.key}`,
}: Props) {
    const controlName =
        name ??
        (field.type === 'secret'
            ? `secrets[${field.key}]`
            : `values[${field.key}]`);

    const hint = (
        <>
            <p
                id={`${id}-hint`}
                className="text-caption text-ink-3 text-pretty"
            >
                {reason !== undefined && (
                    <span className="text-ink-2 block font-medium">
                        {reason}
                    </span>
                )}
                {field.description}
            </p>
        </>
    );
    // Ticked boxes are a group: their name is a line that labels the group, not a label for one control.
    const group =
        field.type === 'multiselect' ||
        field.type === 'switches' ||
        (field.type === 'select' && field.layout?.look != null) ||
        ((field.type === 'term' ||
            field.type === 'type' ||
            field.type === 'person') &&
            field.multiple === true);
    const words = (
        <>
            {field.label}
            {field.required && (
                <>
                    {' '}
                    <span className="text-ink-3 font-normal">
                        {__('Required')}
                    </span>
                </>
            )}
        </>
    );
    const label = group ? (
        <p id={`${id}-label`} className="text-small text-ink-2 font-medium">
            {words}
        </p>
    ) : (
        <Label
            htmlFor={id}
            className={
                field.type === 'boolean'
                    ? 'text-small text-ink group-disabled/greyed:text-ink-3 font-semibold'
                    : undefined
            }
        >
            {words}
        </Label>
    );
    const problem = error !== undefined && error !== '' && (
        <div className="text-small text-danger-ink flex items-start gap-1">
            <span className="flex h-lh shrink-0 items-center">
                <OctagonAlertIcon aria-hidden="true" className="size-4" />
            </span>
            <InputError
                id={`${id}-error`}
                className="text-small"
                message={error}
            />
        </div>
    );
    const invalid = error !== undefined && error !== '';
    const describedBy = `${id}-hint ${id}-error`;
    const own = field.layout?.control ?? null;
    const control =
        own !== null ? (
            <OwnSetting
                id={id}
                field={field}
                control={own}
                name={controlName}
                value={value}
                disabled={disabled}
                aria-describedby={describedBy}
            />
        ) : field.layout?.look != null ? (
            <LookControl
                id={id}
                layout={field.layout}
                label={field.label}
                options={Object.entries(field.options).map(
                    ([option, words]) => ({ value: option, label: words }),
                )}
                min={field.min}
                max={field.max}
                unit={field.unit}
                name={controlName}
                value={
                    typeof value === 'string' || typeof value === 'number'
                        ? String(value)
                        : ''
                }
                disabled={disabled}
                required={field.required}
                aria-describedby={describedBy}
                aria-invalid={invalid}
            />
        ) : (
            <FieldControl
                id={id}
                field={field}
                name={controlName}
                value={value}
                secret={secret}
                media={media}
                disabled={disabled}
                onSelect={onSelect}
                invalid={invalid}
            />
        );
    const help = <HelpMark label={field.label} layout={field.layout} />;

    if (field.type === 'boolean' && own === null) {
        // The switch beside its label; the hint under the switch row.
        return (
            <div data-slot="settings-field" className={FIELD_CLASS}>
                <WithButton layout={field.layout} path={field.key} narrow>
                    <div className="flex items-center gap-2">
                        <div className="flex h-lh items-center">{control}</div>
                        {label}
                        {help}
                    </div>
                </WithButton>
                {hint}
                {problem}
            </div>
        );
    }

    return (
        <div data-slot="settings-field" className={FIELD_CLASS}>
            {field.layout?.help == null ? (
                label
            ) : (
                <div className="flex items-center gap-1">
                    {label}
                    {help}
                </div>
            )}
            <WithButton
                layout={field.layout}
                path={field.key}
                narrow={
                    !['text', 'textarea', 'email', 'url', 'urls'].includes(
                        field.type,
                    ) && field.layout?.look !== 'slider'
                }
            >
                {control}
            </WithButton>
            {hint}
            {problem}
        </div>
    );
}
