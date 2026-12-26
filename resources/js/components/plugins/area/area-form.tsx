import { router } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import type { AdWebsitesBox } from '@/components/fields/ad-websites';
import { CodeField } from '@/components/fields/code-field';
import {
    FieldCell,
    FieldRows,
    HelpMark,
    LookControl,
    OwnControl,
    WithButton,
} from '@/components/fields/field-layout';
import { RepeaterField } from '@/components/fields/repeater-field';
import type { WaitingScript } from '@/components/fields/code-field';
import { FreshPasswordDialog } from '@/components/patterns/fresh-password';
import { AreaSecretControl } from './area-secret-control';
import { ItemsPicker, TermsPicker } from './record-pickers';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { Label } from '@/components/ui/label';
import { ScrollArea } from '@/components/ui/scroll-area';
import { SelectField } from '@/components/ui/select-field';
import { Textarea } from '@/components/ui/textarea';
import { TimeField } from '@/components/ui/time-field';
import { __ } from '@/lib/i18n';
import { visibleKeys } from '@/lib/visible-when';
import type { AreaField } from '@/types/plugin-area';

type Values = Record<string, unknown>;

/**
 * The form's waiting scripts by their field's path, and, for a person who
 * may change site code, how to approve one (the decided Q2).
 */
type AreaScripts = {
    waiting: Record<string, WaitingScript[]>;
    approve?: (id: string) => void;
    busy: boolean;
    /** The websites the plugin's markup may load from (issue 872), shown under each code field that may hold scripts. */
    websites?: AdWebsitesBox;
};

const ScriptsContext = createContext<AreaScripts>({ waiting: {}, busy: false });

/** Hands the form's waiting scripts to every code field under it. */
export const AreaScriptsProvider = ScriptsContext.Provider;

/** The waiting scripts handed down by the nearest AreaScriptsProvider. */
export function useAreaScripts(): AreaScripts {
    return useContext(ScriptsContext);
}

/**
 * A select whose options the plugin lists as the form opens. When it couldn't
 * list them, the select is disabled and shows the saved value, with the
 * line that says so and Try again, which asks the page for the form again.
 * Listing again that works says so in a toast.
 */
function PluginChoicesSelect({
    id,
    field,
    value,
    onChange,
}: {
    id: string;
    field: AreaField;
    value: unknown;
    onChange: (value: unknown) => void;
}) {
    const [retrying, setRetrying] = useState(false);
    const failed = field.choicesFailed != null;
    const wasFailed = useRef(false);
    // A multiselect holds a list; its saved values read as one line while the plugin can't answer (issue 875).
    const multiple = field.type === 'multiselect';
    const saved = multiple
        ? Array.isArray(value)
            ? value.map((item) => String(item)).join(', ')
            : ''
        : text(value);

    useEffect(() => {
        if (wasFailed.current && !failed && retrying === false) {
            toast.success(
                __(':field listed by :plugin.', {
                    field: field.label,
                    plugin: field.plugin ?? '',
                }),
            );
        }

        wasFailed.current = failed;
    }, [failed, retrying, field.label]);

    if (!failed) {
        if (multiple) {
            return (
                <Choices
                    id={id}
                    field={field}
                    value={value}
                    onChange={onChange}
                />
            );
        }

        return (
            <SelectField
                id={id}
                className="w-full"
                options={field.choices}
                value={saved}
                onValueChange={onChange}
            />
        );
    }

    return (
        <div className="grid gap-2">
            <SelectField
                id={id}
                className="w-full"
                disabled
                options={[
                    {
                        value: saved,
                        label: __(':value, as saved', { value: saved }),
                    },
                ]}
                value={saved}
                onValueChange={() => undefined}
            />
            <Notice tone="danger" role="alert">
                <p>{field.choicesFailed}</p>
                <Button
                    type="button"
                    size="sm"
                    variant="secondary"
                    disabled={retrying}
                    onClick={() => {
                        wasFailed.current = true;
                        setRetrying(true);
                        router.reload({
                            only: ['sections'],
                            onFinish: () => setRetrying(false),
                        });
                    }}
                >
                    <RotateCw aria-hidden className="size-4" />
                    {__('Try again')}
                </Button>
            </Notice>
        </div>
    );
}

/**
 * Approves one of a plugin's waiting scripts from its form, asking for the
 * password in place when its window has closed (bootstrap/app.php answers
 * 423), then sending it again, so nothing typed in the form is lost.
 */
export function useScriptApproval(code: string): {
    approve: (id: string) => void;
    busy: boolean;
    password: ReactNode;
} {
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const again = useRef<string | null>(null);

    const approve = (id: string) => {
        setBusy(true);
        router.post(
            PluginAreaController.approveScript.url({ code, script: id }),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                headers: { 'X-Teme-Ask-In-Place': '1' },
                onHttpException: (response) => {
                    if (response.status === 423) {
                        again.current = id;
                        setAsking(true);

                        return false;
                    }
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    return {
        approve,
        busy,
        password: (
            <FreshPasswordDialog
                open={asking}
                onOpenChange={setAsking}
                title={__('Confirm your password')}
                text={__(
                    'Approving a script for the site’s pages asks for your password.',
                )}
                onConfirmed={() => {
                    const id = again.current;
                    again.current = null;

                    if (id !== null) {
                        approve(id);
                    }
                }}
            />
        ),
    };
}

/** A value as a text box shows it. */
function text(value: unknown): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '';
}

/** A value as a list of strings. */
function list(value: unknown): string[] {
    return Array.isArray(value)
        ? value.filter((one): one is string => typeof one === 'string')
        : [];
}

function Choices({
    id,
    field,
    value,
    onChange,
}: {
    id: string;
    field: AreaField;
    value: unknown;
    onChange: (value: unknown) => void;
}) {
    const chosen = list(value);

    if (field.choices.length === 0) {
        return (
            <p id={id} className="text-small text-ink-3">
                {__('Nothing to choose from yet.')}
            </p>
        );
    }

    return (
        <ScrollArea className="max-h-56">
            <ul id={id} aria-label={field.label} className="grid gap-2">
                {field.choices.map((choice) => {
                    const box = `${id}-${choice.value}`;

                    return (
                        <li
                            key={choice.value}
                            className="flex items-center gap-2"
                        >
                            <Checkbox
                                id={box}
                                checked={chosen.includes(choice.value)}
                                onCheckedChange={(checked) =>
                                    onChange(
                                        checked === true
                                            ? [...chosen, choice.value]
                                            : chosen.filter(
                                                  (one) => one !== choice.value,
                                              ),
                                    )
                                }
                            />
                            <Label htmlFor={box} className="text-body text-ink">
                                {choice.label}
                            </Label>
                        </li>
                    );
                })}
            </ul>
        </ScrollArea>
    );
}

/**
 * One field of a plugin record's form (docs/plans/plugin-sockets-2.md, A2):
 * the control its type draws, every value plain text. A repeater draws its
 * items' fields with the same rule, one level down.
 */
export function AreaFieldInput({
    field,
    value,
    onChange,
    errors,
    path,
    item,
}: {
    field: AreaField;
    value: unknown;
    onChange: (value: unknown) => void;
    errors: Record<string, string>;
    /** Where its error is keyed, as in values.name or values.versions.0.code. */
    path: string;
    /** Inside a repeater, what the field's item holds. */
    item?: Values;
}) {
    const scripts = useContext(ScriptsContext);
    const id = `field-${path.replaceAll('.', '-')}`;
    const error = errors[path];
    const describedBy = field.description !== '' ? `${id}-help` : undefined;
    const layout = field.layout ?? null;
    // Its name to the plugin: no `values`, and no item's number.
    const asked = path.replace(/^values\./, '').replace(/\.\d+\./, '.');
    const mark = layout?.help != null && (
        <HelpMark label={field.label} layout={layout} />
    );

    if (field.type === 'boolean' && layout?.control == null) {
        const row = (
            <div className="flex items-start gap-2">
                <div className="flex h-lh items-center">
                    <Checkbox
                        id={id}
                        checked={value === true}
                        onCheckedChange={(checked) =>
                            onChange(checked === true)
                        }
                        aria-describedby={describedBy}
                    />
                </div>
                <div className="grid gap-1">
                    <div className="flex items-center gap-1">
                        <Label htmlFor={id} className="text-body text-ink">
                            {field.label}
                        </Label>
                        {mark}
                    </div>
                    {describedBy !== undefined && (
                        <p id={describedBy} className="text-caption text-ink-3">
                            {field.description}
                        </p>
                    )}
                </div>
            </div>
        );

        return (
            <div className="grid gap-1" data-field={field.key}>
                <WithButton layout={layout} path={asked} item={item} narrow>
                    {row}
                </WithButton>
                {error !== undefined && (
                    <p className="text-small text-danger-ink">{error}</p>
                )}
            </div>
        );
    }

    if (field.type === 'repeater') {
        const items = Array.isArray(value) ? (value as Values[]) : [];
        const empty = Object.fromEntries(
            field.fields.map((sub) => [sub.key, sub.empty]),
        );

        return (
            <div data-field={field.key}>
                <RepeaterField
                    id={id}
                    label={field.label}
                    help={
                        field.description !== '' ? field.description : undefined
                    }
                    error={error}
                    required={field.required}
                    items={items}
                    onChange={onChange}
                    itemLabel={field.itemLabel}
                    itemTitle={field.itemTitle}
                    empty={empty}
                    minItems={field.minItems}
                    maxItems={field.maxItems}
                >
                    {(item, index, change) => {
                        const shown = visibleKeys(field.fields, item);

                        return (
                            <FieldRows fields={field.fields}>
                                {field.fields
                                    .filter((sub) => shown.has(sub.key))
                                    .map((sub) => (
                                        <FieldCell
                                            key={sub.key}
                                            layout={sub.layout}
                                        >
                                            <AreaFieldInput
                                                field={sub}
                                                value={item[sub.key]}
                                                onChange={(next) =>
                                                    change({
                                                        ...item,
                                                        [sub.key]: next,
                                                    })
                                                }
                                                errors={errors}
                                                path={`${path}.${index}.${sub.key}`}
                                                item={item}
                                            />
                                        </FieldCell>
                                    ))}
                            </FieldRows>
                        );
                    }}
                </RepeaterField>
            </div>
        );
    }

    const control = (() => {
        if (layout?.control != null) {
            return (
                <OwnControl
                    id={id}
                    label={field.label}
                    control={layout.control}
                    value={value}
                    onChange={onChange}
                />
            );
        }

        if (layout?.look != null) {
            return (
                <LookControl
                    id={id}
                    layout={layout}
                    label={field.label}
                    options={field.choices}
                    min={field.min}
                    max={field.max}
                    unit={field.unit}
                    value={text(value)}
                    onChange={(next) =>
                        onChange(field.type === 'number' ? Number(next) : next)
                    }
                />
            );
        }

        switch (field.type) {
            case 'textarea':
                return (
                    <Textarea
                        id={id}
                        value={text(value)}
                        onChange={(event) => onChange(event.target.value)}
                        maxLength={field.maxLength ?? undefined}
                    />
                );
            case 'code':
                return (
                    <CodeField
                        id={id}
                        value={text(value)}
                        onChange={onChange}
                        describedBy={describedBy}
                        invalid={error !== undefined}
                        waiting={
                            field.scripts ? (scripts.waiting[path] ?? []) : []
                        }
                        approve={scripts.approve}
                        busy={scripts.busy}
                        websites={field.scripts ? scripts.websites : undefined}
                        unusable={scripts.websites?.unusable?.[path] ?? []}
                        place={field.label}
                    />
                );
            case 'select':
                if (field.fromPlugin) {
                    return (
                        <PluginChoicesSelect
                            id={id}
                            field={field}
                            value={value}
                            onChange={onChange}
                        />
                    );
                }

                return (
                    <SelectField
                        id={id}
                        className="w-full"
                        options={field.choices}
                        value={text(value)}
                        onValueChange={onChange}
                    />
                );

            case 'region':
                return (
                    <SelectField
                        id={id}
                        className="w-full"
                        options={field.choices}
                        emptyLabel={
                            field.type === 'region' ? __('None') : undefined
                        }
                        value={text(value)}
                        onValueChange={onChange}
                    />
                );
            case 'items':
                return (
                    <ItemsPicker
                        id={id}
                        field={field}
                        value={value}
                        onChange={onChange}
                    />
                );
            case 'terms':
                return (
                    <TermsPicker
                        id={id}
                        field={field}
                        value={value}
                        onChange={onChange}
                    />
                );
            case 'multiselect':
                if (field.fromPlugin) {
                    return (
                        <PluginChoicesSelect
                            id={id}
                            field={field}
                            value={value}
                            onChange={onChange}
                        />
                    );
                }

                return (
                    <Choices
                        id={id}
                        field={field}
                        value={value}
                        onChange={onChange}
                    />
                );
            case 'types':
                return (
                    <Choices
                        id={id}
                        field={field}
                        value={value}
                        onChange={onChange}
                    />
                );
            case 'number':
                return (
                    <Input
                        id={id}
                        type="number"
                        inputMode="numeric"
                        value={text(value)}
                        min={field.min ?? undefined}
                        max={field.max ?? undefined}
                        onChange={(event) =>
                            onChange(
                                event.target.value === ''
                                    ? null
                                    : Number(event.target.value),
                            )
                        }
                    />
                );
            case 'time':
                return (
                    <TimeField
                        id={id}
                        aria-label={field.label}
                        value={text(value)}
                        onChange={onChange}
                    />
                );
            case 'datetime':
                return (
                    <Input
                        id={id}
                        type="datetime-local"
                        value={text(value).slice(0, 16)}
                        onChange={(event) => onChange(event.target.value)}
                    />
                );
            case 'color':
                return (
                    <Input
                        id={id}
                        type="text"
                        value={text(value)}
                        placeholder={__('#rrggbb')}
                        onChange={(event) => onChange(event.target.value)}
                    />
                );
            case 'person': {
                // Reuse the settings person picker: several as ticked boxes in
                // the order chosen, one as a select (issue 894).
                const people = field.people ?? [];

                if (field.multiple) {
                    return (
                        <>
                            <Choices
                                id={id}
                                field={{ ...field, choices: people }}
                                value={value}
                                onChange={onChange}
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
                        className="w-full"
                        options={people}
                        emptyLabel={__('Choose a person')}
                        value={
                            people.some(
                                (person) => person.value === text(value),
                            )
                                ? text(value)
                                : ''
                        }
                        onValueChange={onChange}
                    />
                );
            }
            case 'secret':
                return (
                    <AreaSecretControl
                        id={id}
                        fieldKey={field.key}
                        value={value}
                        canGenerate={field.generate === true}
                        onChange={onChange}
                    />
                );
            default:
                return (
                    <Input
                        id={id}
                        type={
                            field.type === 'email'
                                ? 'email'
                                : field.type === 'url'
                                  ? 'url'
                                  : 'text'
                        }
                        value={text(value)}
                        maxLength={field.maxLength ?? undefined}
                        onChange={(event) => onChange(event.target.value)}
                    />
                );
        }
    })();

    return (
        <div data-field={field.key}>
            <Field
                htmlFor={id}
                label={field.label}
                labelMark={mark}
                help={field.description !== '' ? field.description : undefined}
                error={error}
                required={field.required}
            >
                <WithButton
                    layout={layout}
                    path={asked}
                    item={item}
                    narrow={
                        field.type === 'secret' ||
                        layout?.look === 'buttons' ||
                        layout?.look === 'pictures'
                    }
                >
                    {control}
                </WithButton>
            </Field>
        </div>
    );
}
