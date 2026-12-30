import { ConfirmAction } from '@/components/confirm-action';
import { router } from '@inertiajs/react';
import { useCallback, useContext, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import PluginActionController from '@/actions/App/Http/Admin/PluginActionController';
import { CodeApproval } from '@/components/fields/code-approval';
import { CodeField } from '@/components/fields/code-field';
import {
    HelpMark,
    PluginFormContext,
    WithButton,
} from '@/components/fields/field-layout';
import type { PluginForm } from '@/components/fields/field-layout';
import { HoldValue, sent } from '@/components/fields/own-setting';
import { SettingsPanel } from '@/components/fields/settings-panel';
import { DataTable } from '@/components/list/data-table';
import type { Column } from '@/components/list/data-table';
import { pluginHolds } from '@/components/list/holds';
import { PluginCell } from '@/components/list/plugin-cell';
import { AreaFieldInput } from '@/components/plugins/area/area-form';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';
import { shows, visibleKeys } from '@/lib/visible-when';
import type {
    FieldDefinition,
    PluginActionOffer,
    PluginListShown,
} from '@/types';
import type { AreaField } from '@/types/plugin-area';

/** One row of a plugin's list, by its place. */
type PluginListRow = { index: number; cells: PluginListShown['rows'][number] };

/** A key's current value in the form, as a condition reads it. */
function formValue(data: FormData, field: FieldDefinition): unknown {
    const one = data.getAll(`values[${field.key}]`);
    const many = data.getAll(`values[${field.key}][]`);

    if (field.type === 'boolean') {
        return one.at(-1) === '1';
    }

    if (many.length > 0) {
        return many.filter((item) => item !== '');
    }

    return one.at(-1) ?? null;
}

/** What the form holds as a plugin is told it: numbers as numbers, and no secret. */
export function toldValues(
    fields: FieldDefinition[],
    current: Record<string, unknown>,
): Record<string, unknown> {
    return Object.fromEntries(
        fields
            .filter((field) => field.type !== 'secret')
            .map((field) => {
                const value = current[field.key] ?? null;

                return [
                    field.key,
                    field.type === 'number' &&
                    typeof value === 'string' &&
                    value !== ''
                        ? Number(value)
                        : value,
                ];
            }),
    );
}

/** The secrets newly typed in the form; one only saved is never among them. */
function typedSecrets(
    data: FormData,
    fields: FieldDefinition[],
): Record<string, unknown> {
    return Object.fromEntries(
        fields
            .filter((field) => field.type === 'secret')
            .map((field) => [field.key, data.get(`secrets[${field.key}]`)])
            .filter(
                ([, secret]) => typeof secret === 'string' && secret !== '',
            ),
    ) as Record<string, unknown>;
}

/**
 * A plugin's settings with conditions (docs/plans/plugin-sockets-2.md, A4):
 * it follows the form's values as they change and tells its children which
 * settings show. A hidden setting stays in the form, switched off (Hidden),
 * and the server leaves it as stored. A button beside a field reads the whole
 * form through it.
 */
export function SettingsConditions({
    code = null,
    fields,
    values,
    follows = false,
    disabled = false,
    children,
}: {
    /** The plugin's code; left out for one of Teme's own groups. */
    code?: string | null;
    fields: FieldDefinition[];
    values: Record<string, unknown>;
    /** Follow every change although no setting has a condition, for a preview. */
    follows?: boolean;
    /** For someone who may only look. */
    disabled?: boolean;
    children: (
        shown: Set<string>,
        enabled: Set<string>,
        current: Record<string, unknown>,
    ) => ReactNode;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const [current, setCurrent] = useState(values);
    // What no form event tells: a repeater's items, and what a plugin's own controls hold.
    const held = useRef<Record<string, unknown>>(
        Object.fromEntries(
            fields
                .filter(
                    (field) =>
                        field.type === 'repeater' ||
                        field.layout?.control != null,
                )
                .map((field) => [field.key, values[field.key]]),
        ),
    );
    const hold = useCallback((key: string, value: unknown) => {
        held.current = { ...held.current, [key]: value };
        setCurrent((now) => ({ ...now, [key]: value }));
    }, []);
    const form = useMemo<PluginForm | null>(
        () =>
            code === null
                ? null
                : {
                      code,
                      form: 'settings',
                      disabled,
                      read: () => {
                          const element = ref.current?.closest('form');

                          if (element == null) {
                              return {};
                          }

                          const data = new FormData(element);

                          return {
                              ...toldValues(fields, {
                                  ...Object.fromEntries(
                                      fields.map((field) => [
                                          field.key,
                                          formValue(data, field),
                                      ]),
                                  ),
                                  ...held.current,
                              }),
                              ...typedSecrets(data, fields),
                          };
                      },
                  },
        [code, disabled, fields],
    );
    const conditional =
        follows ||
        fields.some(
            (field) =>
                Object.keys(field.visibleWhen ?? {}).length > 0 ||
                Object.keys(field.enabledWhen ?? {}).length > 0,
        );

    const follow = useCallback(() => {
        const form = ref.current?.closest('form');

        if (form === null || form === undefined) {
            return;
        }

        const data = new FormData(form);

        setCurrent({
            ...Object.fromEntries(
                fields.map((field) => [field.key, formValue(data, field)]),
            ),
            ...held.current,
        });
    }, [fields]);

    const shown = visibleKeys(
        fields.map((field) => ({
            key: field.key,
            visibleWhen: field.visibleWhen ?? {},
        })),
        current,
    );

    return (
        <div
            ref={ref}
            className="contents"
            onInput={conditional ? follow : undefined}
            onChange={conditional ? follow : undefined}
            onClick={conditional ? () => queueMicrotask(follow) : undefined}
        >
            <PluginFormContext value={form}>
                <HoldValue value={hold}>
                    {children(
                        shown,
                        new Set(
                            fields
                                .filter((field) =>
                                    shows(field.enabledWhen ?? {}, current),
                                )
                                .map((field) => field.key),
                        ),
                        current,
                    )}
                </HoldValue>
            </PluginFormContext>
        </div>
    );
}

/**
 * A setting a condition greys: shown, but switched off like a
 * hidden one, so the browser sends nothing and the server leaves it as stored.
 */
export function Greyed({
    greyed,
    children,
}: {
    greyed: boolean;
    children: ReactNode;
}) {
    return (
        <fieldset
            disabled={greyed}
            className="group/greyed contents"
            data-test={greyed ? 'setting-greyed' : undefined}
        >
            {children}
        </fieldset>
    );
}

/**
 * A setting a condition hides: kept in the form, switched off, so the
 * browser neither checks nor sends it and the server leaves it as stored.
 * The same element either way, so what was typed stays when it shows again.
 */
export function Hidden({
    hidden,
    children,
}: {
    hidden: boolean;
    children: ReactNode;
}) {
    return (
        <fieldset
            hidden={hidden}
            disabled={hidden}
            className={hidden ? undefined : 'contents'}
            data-test={hidden ? 'setting-hidden' : undefined}
        >
            {children}
        </fieldset>
    );
}

/** A settings definition as the area's field input draws it. */
function asAreaField(field: FieldDefinition): AreaField {
    return {
        key: field.key,
        type: field.type as AreaField['type'],
        label: field.label,
        description: field.description,
        required: field.required,
        min: field.min,
        max: field.max,
        maxLength: field.maxLength,
        visibleWhen: field.visibleWhen ?? {},
        scripts: false,
        choices: Object.entries(field.options).map(([value, label]) => ({
            value,
            label,
        })),
        fields: (field.fields ?? []).map(asAreaField),
        minItems: field.min ?? 0,
        maxItems: field.max ?? 20,
        itemLabel: field.itemLabel ?? '',
        itemTitle: field.itemTitle ?? null,
        empty:
            field.type === 'boolean'
                ? false
                : field.type === 'number'
                  ? null
                  : '',
        // Settings never hold record pickers: no slug storage, chips or stale slugs.
        storeAs: null,
        chips: [],
        stale: [],
        taxonomy: null,
        multiple: field.multiple ?? false,
        people: field.people ?? [],
        removed: field.removed ?? 0,
        unit: field.unit,
        layout: field.layout ?? null,
    };
}

/**
 * A plugin's repeater setting (A5): its items drawn as a repeater, each
 * item's fields by the area's rules, sent as the form's hidden values.
 */
export function RepeaterSetting({
    field,
    value,
    errors,
}: {
    field: FieldDefinition;
    value: unknown;
    errors: Record<string, string>;
}) {
    const [items, setItems] = useState<unknown>(
        Array.isArray(value) ? value : [],
    );
    const hold = useContext(HoldValue);
    const area = asAreaField(field);
    const list = Array.isArray(items) ? items : [];

    return (
        <div className="grid gap-1" data-test="repeater-setting">
            <AreaFieldInput
                field={area}
                value={items}
                onChange={(next) => {
                    setItems(next);
                    hold(field.key, next);
                }}
                errors={errors}
                path={`values.${field.key}`}
            />
            {list.length === 0 ? (
                <input type="hidden" name={`values[${field.key}]`} value="" />
            ) : (
                sent(`values[${field.key}]`, list)
            )}
        </div>
    );
}

/**
 * A plugin's code setting: markup in a monospace box, with the inline
 * scripts it holds that wait for approval listed under it.
 */
export function CodeSetting({
    field,
    value,
    error,
}: {
    field: FieldDefinition;
    value: unknown;
    error?: string;
}) {
    const id = `field-${field.key}`;

    return (
        <div>
            <Field
                htmlFor={id}
                label={field.label}
                help={field.description !== '' ? field.description : undefined}
                labelMark={
                    field.layout?.help != null && (
                        <HelpMark label={field.label} layout={field.layout} />
                    )
                }
                error={error}
                required={field.required}
            >
                <WithButton layout={field.layout} path={field.key}>
                    <CodeField
                        id={id}
                        name={`values[${field.key}]`}
                        defaultValue={typeof value === 'string' ? value : ''}
                        invalid={error !== undefined}
                    />
                </WithButton>
            </Field>
            <CodeApproval
                id={id}
                path={`values.${field.key}`}
                place={field.label}
            />
        </div>
    );
}

/**
 * A plugin's actions on its settings page (round 1, A5): each a button that
 * queues the job the plugin declared for it.
 */
export function PluginActionsPanel({
    code,
    actions,
}: {
    code: string;
    actions: PluginActionOffer[];
}) {
    const [running, setRunning] = useState<string | null>(null);
    const [confirming, setConfirming] = useState<PluginActionOffer | null>(
        null,
    );

    if (actions.length === 0) {
        return null;
    }

    const run = (action: PluginActionOffer) =>
        router.post(
            PluginActionController.run.url({ code, action: action.id }),
            action.confirm === null ? {} : { confirmed: true },
            {
                preserveScroll: true,
                onStart: () => setRunning(action.id),
                onFinish: () => setRunning(null),
            },
        );

    return (
        <SettingsPanel as="section" title={__('Actions')} bare>
            <ul
                className="divide-line grid divide-y"
                data-test="plugin-actions"
            >
                {actions.map((action) => (
                    <li
                        key={action.id}
                        className="flex flex-wrap items-center justify-between gap-3 px-6 py-4"
                    >
                        <div className="grid min-w-0 flex-1 gap-0.5">
                            <span className="text-body font-medium">
                                {action.label}
                            </span>
                            {action.description !== null && (
                                <span className="text-small text-ink-2">
                                    {action.description}
                                </span>
                            )}
                        </div>
                        <Button
                            type="button"
                            variant="neutral"
                            loading={running === action.id}
                            data-test={`plugin-action-${action.id}`}
                            onClick={() =>
                                action.confirm === null
                                    ? run(action)
                                    : setConfirming(action)
                            }
                        >
                            {action.label}
                        </Button>
                    </li>
                ))}
            </ul>
            {confirming?.confirm != null && (
                <ConfirmAction
                    open
                    onOpenChange={(open) => !open && setConfirming(null)}
                    title={confirming.confirm.title}
                    description={confirming.confirm.text}
                    confirmLabel={confirming.confirm.button}
                    cancelLabel={confirming.confirm.cancel}
                    onConfirm={() => run(confirming)}
                />
            )}
        </SettingsPanel>
    );
}

/**
 * A plugin's lists on its settings page (round 1, A6): each core's table of
 * its columns and rows, every value plain text, or its one line when it
 * couldn't be shown.
 */
export function PluginListsPanel({ lists }: { lists: PluginListShown[] }) {
    return (
        <>
            {lists.map((list) => (
                <SettingsPanel
                    key={list.id}
                    as="section"
                    title={list.label}
                    description={list.description ?? undefined}
                    bare
                >
                    <div data-test="plugin-list" data-list={list.id}>
                        {list.failed !== null ? (
                            <Notice tone="warn" className="m-6">
                                {list.failed}
                            </Notice>
                        ) : (
                            <DataTable
                                columns={list.columns.map(
                                    (column): Column<PluginListRow> => ({
                                        id: column.id,
                                        owner: 'plugin',
                                        header: column.label,
                                        holds: pluginHolds(column.kind),
                                        className:
                                            column.kind === 'number'
                                                ? 'text-right tabular-nums'
                                                : undefined,
                                        cell: (row) => (
                                            <PluginCell
                                                value={row.cells[column.id]}
                                            />
                                        ),
                                    }),
                                )}
                                rows={list.rows.map((cells, index) => ({
                                    index,
                                    cells,
                                }))}
                                rowKey={(row) => row.index}
                                caption={list.label}
                                empty={
                                    <p className="text-body text-ink-2 px-6 py-4">
                                        {__('Nothing here yet.')}
                                    </p>
                                }
                            />
                        )}
                    </div>
                </SettingsPanel>
            ))}
        </>
    );
}
