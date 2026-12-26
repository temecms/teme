import { CircleHelp } from 'lucide-react';
import {
    cloneElement,
    createContext,
    useContext,
    useId,
    useMemo,
    useState,
} from 'react';
import type { CSSProperties, ReactElement, ReactNode } from 'react';
import PluginFieldButtonController from '@/actions/App/Http/Admin/PluginFieldButtonController';
import { PluginSpot } from '@/components/plugins/plugin-spot';
import type {
    FieldPartProps,
    FormPreviewProps,
    PluginSpotEntry,
} from '@/components/plugins/spot-props';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Separator } from '@/components/ui/separator';
import { xsrfToken } from '@/kit/use-plugin-page';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { FieldLayout } from '@/types';

/*
 * How a plugin's fields look on the forms Teme draws
 * (docs/guides/developers/plugins/form-layout.md): the same parts for its
 * settings, its records' forms and a repeater's items. A field that declares no
 * layout is drawn as it always was.
 */

/** The form a field stands in: whose it is, what it is called, and what it holds now. */
export type PluginForm = {
    code: string;
    /** `settings`, or the record's id. */
    form: string;
    /** What is typed, by key, with a secret only when a new one is. */
    read: () => Record<string, unknown>;
    /** For someone who may only look. */
    disabled?: boolean;
};

export const PluginFormContext = createContext<PluginForm | null>(null);

type Laid = { layout?: FieldLayout | null };

/** Whether the fields around this one share rows. */
const InRows = createContext(false);

/**
 * A section's fields in order. Where one of them takes part of a row they stand in
 * a grid of six, once the section itself is wide enough; a phone always gives each
 * the whole row.
 */
export function FieldRows({
    fields,
    children,
}: {
    fields: Laid[];
    children: ReactNode;
}) {
    if (!fields.some((field) => field.layout?.width != null)) {
        return <InRows value={false}>{children}</InRows>;
    }

    return (
        <InRows value={true}>
            <div className="@container min-w-0" data-test="field-rows">
                <div className="grid items-start gap-5 @sm:grid-cols-6">
                    {children}
                </div>
            </div>
        </InRows>
    );
}

const SPAN = {
    whole: 'min-w-0 @sm:col-span-6',
    half: 'min-w-0 @sm:col-span-3',
    third: 'min-w-0 @sm:col-span-2',
};

/** One field in its section: what stands above it, then the field, as wide as it asks. */
export function FieldCell({
    layout,
    children,
}: Laid & { children: ReactNode }) {
    const rows = useContext(InRows);
    const above = (layout?.above ?? []).map((thing, index) => (
        <Above key={index} thing={thing} className={rows ? SPAN.whole : ''} />
    ));

    return (
        <>
            {above}
            {rows ? (
                <div
                    className={cn('grid gap-2', SPAN[layout?.width ?? 'whole'])}
                >
                    {children}
                </div>
            ) : (
                children
            )}
        </>
    );
}

/** A heading, a note, a line or a picture above a field. */
function Above({
    thing,
    className,
}: {
    thing: FieldLayout['above'][number];
    className: string;
}) {
    switch (thing.kind) {
        case 'heading':
            return (
                <div className={cn('grid gap-1', className)}>
                    <h3 className="text-body text-ink font-semibold text-balance">
                        {thing.label}
                    </h3>
                    {thing.text !== null && (
                        <p className="text-small text-ink-2 text-pretty">
                            {thing.text}
                        </p>
                    )}
                </div>
            );
        case 'note':
            return (
                <p
                    className={cn(
                        'text-small text-ink-2 text-pretty',
                        className,
                    )}
                >
                    {thing.text}
                </p>
            );
        case 'line':
            return <Separator className={className} />;
        case 'picture':
            return thing.image === null ? null : (
                <div className={className}>
                    <img
                        src={thing.image}
                        alt={thing.alt ?? ''}
                        className="h-auto max-w-full rounded-md"
                    />
                </div>
            );
    }
}

/** A field's longer help, behind a question mark beside its label. */
export function HelpMark({ label, layout }: { label: string } & Laid) {
    if (layout?.help == null) {
        return null;
    }

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    className="text-ink-3 -my-2"
                    aria-label={__('More about :field', { field: label })}
                >
                    <CircleHelp aria-hidden="true" />
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-72 max-w-full">
                <p className="text-small text-ink whitespace-pre-line">
                    {layout.help}
                </p>
            </PopoverContent>
        </Popover>
    );
}

/**
 * A control with the plugin's button beside it, and its answer below. The plugin
 * is given what is typed; nothing is saved.
 */
export function WithButton({
    layout,
    path,
    item,
    narrow = false,
    children,
    ...tied
}: Laid & {
    /** For a control that doesn't fill its row, such as a few buttons: Teme's button stands right after it. */
    narrow?: boolean;
    /** The field's key; inside a repeater, `repeater.field`. */
    path: string;
    /** Inside a repeater, what the item holds. */
    item?: Record<string, unknown>;
    children: ReactElement<Record<string, unknown>>;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
}) {
    const form = useContext(PluginFormContext);
    const [asking, setAsking] = useState(false);
    const [answer, setAnswer] = useState<{
        good: boolean;
        text: string;
    } | null>(null);
    const control =
        Object.keys(tied).length > 0 ? cloneElement(children, tied) : children;

    if (layout?.button == null || form === null) {
        return control;
    }

    const press = async () => {
        setAsking(true);
        setAnswer(null);

        try {
            const response = await fetch(
                PluginFieldButtonController.url({ code: form.code }),
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    body: JSON.stringify({
                        form: form.form,
                        field: path,
                        values: item ?? form.read(),
                    }),
                },
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            setAnswer((await response.json()) as typeof answer);
        } catch {
            setAnswer({
                good: false,
                text: __('That didn’t get an answer. Try again.'),
            });
        } finally {
            setAsking(false);
        }
    };

    return (
        <div className="grid gap-2">
            <div
                className={cn(
                    'flex flex-wrap gap-2',
                    narrow ? 'items-center' : 'items-start',
                )}
            >
                <div className={narrow ? 'min-w-0' : 'min-w-40 flex-1'}>
                    {control}
                </div>
                <Button
                    type="button"
                    variant="neutral"
                    loading={asking}
                    disabled={form.disabled}
                    data-test="field-button"
                    onClick={() => void press()}
                >
                    {layout.button}
                </Button>
            </div>
            <p
                role="status"
                className={cn(
                    'text-small empty:hidden',
                    answer?.good === true ? 'text-ok-ink' : 'text-danger-ink',
                )}
                data-test="field-answer"
            >
                {answer?.text}
            </p>
        </div>
    );
}

type LookProps = {
    id: string;
    layout: FieldLayout;
    label: string;
    options: { value: string; label: string }[];
    min: number | null;
    max: number | null;
    unit?: string | null;
    /** Its name in a form the browser sends. */
    name?: string;
    value: string;
    /** Told each change; without it the control keeps its own value, for a form the browser sends. */
    onChange?: (value: string) => void;
    disabled?: boolean;
    required?: boolean;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
};

/** A choice as a row of buttons or as pictures, or a number as a slider. */
export function LookControl(props: LookProps) {
    return props.layout.look === 'slider' ? (
        <Slider {...props} />
    ) : (
        <Choice {...props} />
    );
}

function Choice({
    id,
    layout,
    label,
    options,
    name,
    value,
    onChange,
    disabled,
    required,
    'aria-describedby': describedBy,
}: LookProps) {
    const own = useId();
    const pictures = layout.look === 'pictures';

    return (
        <div
            id={id}
            role="radiogroup"
            aria-label={label}
            aria-describedby={describedBy}
            data-test={`look-${layout.look ?? ''}`}
            className={
                pictures
                    ? 'flex flex-wrap gap-3'
                    : 'bg-surface-3 flex w-fit max-w-full flex-wrap items-center gap-0.5 rounded-md p-0.5'
            }
        >
            {options.map((option) => {
                const input = (
                    <input
                        type="radio"
                        name={name ?? own}
                        value={option.value}
                        {...(onChange === undefined
                            ? { defaultChecked: option.value === value }
                            : {
                                  checked: option.value === value,
                                  onChange: () => onChange(option.value),
                              })}
                        disabled={disabled}
                        required={required}
                        className={
                            pictures
                                ? 'accent-accent size-4 shrink-0'
                                : 'sr-only'
                        }
                    />
                );
                const picture = layout.pictures[option.value];

                return pictures ? (
                    <label
                        key={option.value}
                        className="inset-ring-edge has-checked:bg-accent-soft has-checked:inset-ring-accent grid w-36 cursor-pointer content-between gap-2 rounded-md p-2 inset-ring has-disabled:cursor-not-allowed has-disabled:opacity-55"
                    >
                        {picture != null && (
                            <img
                                src={picture}
                                alt=""
                                className="aspect-video w-full rounded-sm object-contain"
                            />
                        )}
                        <span className="text-small text-ink flex items-center gap-2">
                            {input}
                            {option.label}
                        </span>
                    </label>
                ) : (
                    <label
                        key={option.value}
                        className="text-small text-ink-2 hover:text-ink has-checked:bg-surface has-checked:text-ink has-checked:shadow-raised has-focus-visible:outline-ring relative inline-flex min-h-(--ctl-h-xs) cursor-pointer items-center rounded-sm px-3 font-medium has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-disabled:cursor-not-allowed has-disabled:opacity-55"
                    >
                        {input}
                        {option.label}
                    </label>
                );
            })}
        </div>
    );
}

function Slider({
    id,
    label,
    min,
    max,
    unit,
    name,
    value,
    onChange,
    disabled,
    'aria-describedby': describedBy,
    'aria-invalid': invalid,
}: LookProps) {
    const [kept, setKept] = useState(value);
    // A slider always stands somewhere: with nothing chosen, at its least, and says so.
    const chosen = onChange === undefined ? kept : value;
    const now = chosen || String(min ?? 0);

    return (
        <div className="flex max-w-md items-center gap-3">
            <input
                id={id}
                type="range"
                name={name}
                min={min ?? undefined}
                max={max ?? undefined}
                value={now}
                onChange={(event) => {
                    setKept(event.target.value);
                    onChange?.(event.target.value);
                }}
                disabled={disabled}
                aria-label={label}
                aria-describedby={describedBy}
                aria-invalid={invalid || undefined}
                className="accent-accent h-(--ctl-h) min-w-0 flex-1 cursor-pointer disabled:cursor-not-allowed"
            />
            <output
                htmlFor={id}
                className="text-body text-ink-2 shrink-0 tabular-nums"
            >
                {chosen === '' && onChange !== undefined
                    ? __('Not set')
                    : unit != null
                      ? `${now} ${unit}`
                      : now}
            </output>
        </div>
    );
}

/** The plugin's own control for one field; Teme still draws its label and help, checks it and saves it. */
export function OwnControl({
    id,
    label,
    control,
    value,
    onChange,
    'aria-describedby': describedBy,
}: {
    id: string;
    label: string;
    control: PluginSpotEntry;
    value: unknown;
    onChange: (value: unknown) => void;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
}) {
    return (
        <PluginSpot<FieldPartProps>
            spot={control}
            failure={__(
                ':plugin couldn’t show :field. What is saved in it is kept.',
                { plugin: control.plugin, field: label },
            )}
            given={{
                id,
                describedBy,
                value: value ?? null,
                onChange,
                editor: null,
            }}
        />
    );
}

/** The fields, and the preview's fixed column beside them. */
const PREVIEW_COLUMNS = {
    '--preview-cols': 'minmax(0, 1fr) 18rem',
} as CSSProperties;

/** A section's fields with the plugin's preview of them beside, or under them where there is no room. */
export function WithPreview({
    preview,
    values,
    children,
}: {
    preview?: PluginSpotEntry | null;
    values: Record<string, unknown>;
    children: ReactNode;
}) {
    // The part is given a new object only when a value changes.
    const written = JSON.stringify(values);
    const given = useMemo<FormPreviewProps>(
        () => ({ values: JSON.parse(written) as Record<string, unknown> }),
        [written],
    );

    if (preview == null) {
        return children;
    }

    return (
        <div className="@container min-w-0">
            <div
                className="grid items-start gap-6 @2xl:grid-cols-(--preview-cols)"
                style={PREVIEW_COLUMNS}
            >
                <div className="grid min-w-0 gap-5">{children}</div>
                <section
                    aria-label={preview.label}
                    className="bg-surface-2 grid min-w-0 gap-3 rounded-md p-4 @2xl:sticky @2xl:top-4"
                    data-test="section-preview"
                >
                    <h3 className="text-small text-ink-2 font-medium">
                        {preview.label}
                    </h3>
                    <PluginSpot<FormPreviewProps>
                        spot={preview}
                        failure={__(
                            ':plugin couldn’t show this preview. The settings beside it still work.',
                            { plugin: preview.plugin },
                        )}
                        given={given}
                    />
                </section>
            </div>
        </div>
    );
}
