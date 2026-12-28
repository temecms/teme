import { Link, useHttp } from '@inertiajs/react';
import type { ReactNodeViewProps } from '@tiptap/react';
import { Palette, Plug } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import PluginCardChoicesController from '@/actions/App/Http/Admin/Contents/PluginCardChoicesController';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { SettingsField } from '@/components/fields/settings-field';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { IconTile } from '@/components/ui/icon-tile';
import { Label } from '@/components/ui/label';
import { __ } from '@/lib/i18n';
import { ulid } from '@/lib/ulid';
import type {
    DeclaredCardEntry,
    FieldDefinition,
    PluginCardEntry,
    ThemeCardEntry,
} from '@/types';
import { CARD_ACTION_EVENT, requestCardAction } from './card-actions';
import { CardFrame } from './card-frame';
import { useCardEnvironment } from './card-environment';
import type { CardSettingsProps } from './card-environment';
import { settingWords } from './setting-words';

/** One of a plugin card's fields: a setting's, or a choice. */
type CardField = PluginCardEntry['fields'][number];

/** The plugin's card this node holds, from the manifest; null while its plugin isn't running. */
function usePluginCard(key: string): PluginCardEntry | null {
    return (
        useCardEnvironment().manifest.pluginCards.find(
            (card) => card.key === key,
        ) ?? null
    );
}

/** The card a plugin declares, running or not: what a kept card says while its plugin is off. */
function useDeclaredCard(key: string): DeclaredCardEntry | null {
    return (
        useCardEnvironment().manifest.declaredCards.find(
            (card) => card.key === key,
        ) ?? null
    );
}

/** What a kept card says while its plugin is off (approved wording). */
function offLine(declared: DeclaredCardEntry | null, key: string): string {
    if (declared === null) {
        return __(':plugin is off; readers see nothing.', {
            plugin: codeOf(key),
        });
    }

    const head = `${declared.label} — ${declared.plugin}`;

    if (declared.as === 'quote') {
        return __(':head is off; readers see a plain quote.', { head });
    }

    if (declared.as === 'paragraph') {
        return __(':head is off; readers see a plain paragraph.', { head });
    }

    return __(':head is off; readers see nothing.', { head });
}

/** A card's values, as stored: an object of the fields' values. */
function valuesOf(attrs: Record<string, unknown>): Record<string, unknown> {
    const values = attrs.values;

    return values !== null &&
        typeof values === 'object' &&
        !Array.isArray(values)
        ? (values as Record<string, unknown>)
        : {};
}

/** The plugin's code, the part of the card's key before the colon. */
function codeOf(key: string): string {
    return key.split(':')[0] ?? key;
}

/** A field's value read back from the form its controls write into, as the server stores it. */
function readField(form: FormData, field: CardField): unknown {
    const name = `values[${field.key}]`;

    if (
        field.type === 'multiselect' ||
        (field.type === 'term' && field.multiple === true)
    ) {
        return form
            .getAll(`${name}[]`)
            .map(String)
            .filter((item) => item !== '');
    }

    const all = form.getAll(name).map(String);
    const last = all.length === 0 ? null : all[all.length - 1];

    if (field.type === 'boolean') {
        return last === '1';
    }

    if (last === null || last === '') {
        return null;
    }

    return field.type === 'number' ? Number(last) : last;
}

/**
 * A plugin's card in a theme's region (docs/guides/developers/plugins/cards.md):
 * its plugin's name and its fields, drawn as plugin settings are. While its
 * plugin is off, the card is kept, greyed, read-only, and can be removed.
 */
export function PluginCardView({
    node,
    selected,
    updateAttributes,
    deleteNode,
    editor,
    getPos,
}: ReactNodeViewProps) {
    const key = (node.attrs.card as string | null) ?? '';
    const card = usePluginCard(key);
    const declared = useDeclaredCard(key);
    // Filled in in the side panel alone, while that panel is there (issue 1150).
    const elsewhere =
        useCardEnvironment().panelBeside === true && card?.edit === 'panel';
    // A card whose fields are only in the article shows them at once.
    const inArticle =
        useCardEnvironment().panelBeside !== undefined &&
        card?.edit === 'inline';
    const act = useRef<Record<string, () => void>>({});
    act.current = {
        remove: deleteNode,
        duplicate: () => {
            const at = getPos();

            if (at !== undefined) {
                editor
                    .chain()
                    .insertContentAt(at + node.nodeSize, {
                        type: node.type.name,
                        attrs: { ...node.attrs, id: ulid() },
                    })
                    .run();
            }
        },
    };

    // The rail's buttons ask this card, by its id (card-actions.ts).
    useEffect(() => {
        const handle = (event: Event): void => {
            const detail = (event as CustomEvent).detail as
                | { id?: string; action?: string }
                | undefined;

            if (detail !== undefined && detail.id === node.attrs.id) {
                act.current[detail.action ?? '']?.();
            }
        };

        window.addEventListener(CARD_ACTION_EVENT, handle);

        return () => window.removeEventListener(CARD_ACTION_EVENT, handle);
    }, [node.attrs.id]);

    const values = valuesOf(node.attrs);
    const first = card?.fields.find(
        (field) =>
            typeof values[field.key] === 'string' && values[field.key] !== '',
    );

    if (card === null) {
        return (
            <CardFrame
                label={__('Plugin card')}
                selected={selected}
                onRemove={deleteNode}
                settings={
                    <PluginCardSettings
                        attrs={node.attrs}
                        update={updateAttributes}
                    />
                }
            >
                <div
                    data-test="plugin-card-off"
                    className="flex min-w-0 items-start gap-3 opacity-60"
                >
                    <IconTile icon={Plug} />
                    <p className="text-ink-2 text-small min-w-0">
                        {offLine(declared, key)}
                    </p>
                </div>
            </CardFrame>
        );
    }

    return (
        <CardFrame
            label={card.label}
            selected={selected}
            onRemove={deleteNode}
            defaultOpen={
                card.fields.length > 0 &&
                (Object.keys(values).length === 0 || inArticle)
            }
            preview={
                first === undefined ? undefined : String(values[first.key])
            }
            settings={
                elsewhere ? null : (
                    <PluginCardSettings
                        attrs={node.attrs}
                        update={updateAttributes}
                    />
                )
            }
        >
            <div className="flex min-w-0 items-start gap-3">
                <IconTile icon={Plug} />
                <div className="grid min-w-0 gap-1">
                    <p className="text-ink truncate font-semibold">
                        {first === undefined
                            ? card.label
                            : String(values[first.key])}
                    </p>
                    <p className="text-ink-2 text-small">
                        {__('From the :plugin plugin', { plugin: card.plugin })}
                    </p>
                </div>
            </div>
        </CardFrame>
    );
}

/** A plugin card's fields, in the card's panel or the rail's inspector. */
export function PluginCardSettings({ attrs, update }: CardSettingsProps) {
    const key = (attrs.card as string | null) ?? '';
    const card = usePluginCard(key);
    const values = valuesOf(attrs);

    if (card === null) {
        return <KeptCardRail attrs={attrs} />;
    }

    return (
        <CardFields
            cardKey={key}
            fields={card.fields}
            values={values}
            update={update}
        />
    );
}

/**
 * A plugin card's part of the side panel: its fields, or, for a card filled
 * in in the article (issue 1150), what it is and what can be done with it.
 */
export function PluginCardRail({ attrs, update }: CardSettingsProps) {
    const card = usePluginCard((attrs.card as string | null) ?? '');
    const environment = useCardEnvironment();
    const id = typeof attrs.id === 'string' ? attrs.id : '';

    if (
        card === null ||
        environment.panelBeside === undefined ||
        card.edit !== 'inline' ||
        card.fields.length === 0
    ) {
        return <PluginCardSettings attrs={attrs} update={update} />;
    }

    return (
        <div className="grid gap-3" data-test="plugin-card-in-article">
            <p className="text-ink-2 text-small">{card.description}</p>
            <p className="text-ink-2 text-small">
                {__('Fill it in in the article.')}
            </p>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="neutral"
                    size="sm"
                    onClick={() => requestCardAction(id, 'duplicate')}
                >
                    {__('Duplicate')}
                </Button>
                <Button
                    type="button"
                    variant="danger-quiet"
                    size="sm"
                    onClick={() => requestCardAction(id, 'remove')}
                >
                    {__('Remove the block')}
                </Button>
            </div>
        </div>
    );
}

/**
 * A kept card's rail while its plugin is off: its settings read only, and the
 * two ways out, Open Plugins and Remove the block (issue 471).
 */
function KeptCardRail({ attrs }: { attrs: Record<string, unknown> }) {
    const id = typeof attrs.id === 'string' ? attrs.id : '';
    const values = valuesOf(attrs);
    const entries = Object.entries(values);

    return (
        <div className="grid gap-3">
            <p className="text-ink-2 text-small">
                {__(
                    'Its plugin is off, so its settings can’t be changed here.',
                )}
            </p>
            <dl className="text-small grid gap-2">
                {entries.map(([field, value]) => (
                    <div key={field}>
                        <dt className="text-ink-2">{field}</dt>
                        <dd className="break-words">{settingWords(value)}</dd>
                    </div>
                ))}
            </dl>
            <div className="flex flex-wrap gap-2">
                <Button asChild variant="outline" size="sm">
                    <Link href={PluginsController.index.url()}>
                        {__('Open Plugins')}
                    </Link>
                </Button>
                <Button
                    type="button"
                    variant="danger-quiet"
                    size="sm"
                    onClick={() => requestCardAction(id, 'remove')}
                >
                    {__('Remove the block')}
                </Button>
            </div>
        </div>
    );
}

/**
 * A plugin's or theme's card's fields, drawn as plugin settings are: the
 * controls write into a form, and after each change the card keeps what the
 * form holds; a choice field writes its own value.
 */
function CardFields({
    cardKey,
    fields,
    values,
    update,
}: {
    cardKey: string;
    fields: CardField[];
    values: Record<string, unknown>;
    update: CardSettingsProps['update'];
}) {
    const form = useRef<HTMLFormElement>(null);
    // Two cards of one plugin have the same fields, so each card's have ids of their own (issue 1670).
    const prefix = useId();

    // The latest values, so a deferred read never writes back a choice made since its render.
    // It follows the card's values only when they change, so a render of the old ones doesn't undo a choice.
    const latest = useRef(values);
    const seen = useRef(values);

    if (seen.current !== values) {
        seen.current = values;
        latest.current = values;
    }

    // A select shows its declared default until a value is chosen; only what was chosen is kept.
    const selected = (field: CardField): unknown =>
        values[field.key] ?? field.default ?? null;

    // What each control held as the settings opened: one still so, and never stored, is one nobody touched.
    const untouched = useRef<Record<string, string>>({});

    useEffect(() => {
        if (form.current !== null) {
            const data = new FormData(form.current);

            untouched.current = Object.fromEntries(
                fields.map((field) => [
                    field.key,
                    JSON.stringify(readField(data, field)),
                ]),
            );
        }
        // Once, before anything is typed.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // Controls write into the form; after each change, the card keeps what the form holds. A click or a key that
    // changes nothing writes nothing (issue 1662).
    const sync = (): void => {
        window.setTimeout(() => {
            if (form.current === null) {
                return;
            }

            const data = new FormData(form.current);
            const next: Record<string, unknown> = {};
            const held: Record<string, unknown> = {};

            for (const field of fields) {
                const kept = latest.current[field.key];
                const read =
                    field.type === 'choice' || field.type === 'select'
                        ? kept
                        : readField(data, field);
                const value =
                    kept === undefined &&
                    JSON.stringify(read) === untouched.current[field.key]
                        ? undefined
                        : read;

                if (value !== null && value !== undefined && value !== '') {
                    next[field.key] = value;
                }

                if (kept !== null && kept !== undefined && kept !== '') {
                    held[field.key] = kept;
                }
            }

            if (JSON.stringify(next) !== JSON.stringify(held)) {
                update({ values: next });
            }
        }, 0);
    };

    return (
        <form
            noValidate
            ref={form}
            className="grid gap-4"
            onSubmit={(event: FormEvent) => event.preventDefault()}
            onInput={sync}
            onChange={sync}
            onClickCapture={sync}
            onKeyUpCapture={sync}
        >
            {fields.map((field) =>
                field.type === 'choice' ? (
                    <ChoiceField
                        key={field.key}
                        id={`${prefix}-field-${field.key}`}
                        card={cardKey}
                        field={field}
                        value={
                            typeof values[field.key] === 'string'
                                ? (values[field.key] as string)
                                : ''
                        }
                        onChange={(value) => {
                            const next = { ...values };

                            if (value === '') {
                                delete next[field.key];
                            } else {
                                next[field.key] = value;
                            }

                            update({ values: next });
                        }}
                    />
                ) : (
                    <SettingsField
                        key={field.key}
                        id={`${prefix}-field-${field.key}`}
                        field={field as FieldDefinition}
                        value={
                            field.type === 'select'
                                ? selected(field)
                                : (values[field.key] ?? null)
                        }
                        name={`values[${field.key}]`}
                        onSelect={(value) => {
                            latest.current = {
                                ...latest.current,
                                [field.key]: value,
                            };
                            update({ values: latest.current });
                        }}
                    />
                ),
            )}
        </form>
    );
}

/** A choice field: the options the plugin gives, asked as the person types. */
function ChoiceField({
    id,
    card,
    field,
    value,
    onChange,
}: {
    id: string;
    card: string;
    field: CardField;
    value: string;
    onChange: (value: string) => void;
}) {
    const { uploadedFor } = useCardEnvironment();
    const { submit } = useHttp();
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(false);
    const [options, setOptions] = useState<ComboboxOption[]>([]);

    useEffect(() => {
        let current = true;
        setLoading(true);

        void (
            submit(
                PluginCardChoicesController(
                    { content: uploadedFor.id, card, field: field.key },
                    { query: { q: search } },
                ),
            ) as Promise<{
                choices: {
                    value: string;
                    label: string;
                    hint: string | null;
                    fits: boolean | null;
                }[];
            }>
        )
            .then((answer) => {
                if (current) {
                    setOptions(
                        answer.choices.map((choice) => ({
                            value: choice.value,
                            label: choice.label,
                            description:
                                choice.fits === false
                                    ? [
                                          choice.hint,
                                          __("Doesn't fit this region"),
                                      ]
                                          .filter(Boolean)
                                          .join(' · ')
                                    : (choice.hint ?? undefined),
                        })),
                    );
                }
            })
            .catch(() => current && setOptions([]))
            .finally(() => current && setLoading(false));

        return () => {
            current = false;
        };
    }, [submit, uploadedFor.id, card, field.key, search]);

    const chosen =
        options.find((option) => option.value === value) ??
        (value === '' ? null : { value, label: value });

    return (
        <div className="grid gap-1">
            <Label htmlFor={id}>{field.label}</Label>
            <Combobox
                id={id}
                options={options}
                value={chosen}
                onValueChange={(next) => onChange(next?.value ?? '')}
                placeholder={__('Choose…')}
                searchPlaceholder={__('Find')}
                emptyText={__('Nothing to choose from.')}
                search={{ value: search, onChange: setSearch, loading }}
                aria-describedby={`${id}-hint`}
            />
            {field.description !== '' && (
                <p
                    id={`${id}-hint`}
                    className="text-caption text-ink-3 text-pretty"
                >
                    {field.description}
                </p>
            )}
        </div>
    );
}

/** The theme's card this node holds, from the manifest; null once its theme isn't installed. */
function useThemeCard(key: string): ThemeCardEntry | null {
    return (
        useCardEnvironment().manifest.themeCards.find(
            (card) => card.key === key,
        ) ?? null
    );
}

/**
 * A theme's own card in one of its regions (docs/guides/developers/themes/regions.md):
 * its theme's name and its fields, drawn as plugin settings are. Once its
 * theme isn't installed, the card is kept, greyed, read-only, and can be
 * removed.
 */
export function ThemeCardView({
    node,
    selected,
    updateAttributes,
    deleteNode,
}: ReactNodeViewProps) {
    const key = (node.attrs.card as string | null) ?? '';
    const card = useThemeCard(key);
    const values = valuesOf(node.attrs);
    const first = card?.fields.find(
        (field) =>
            typeof values[field.key] === 'string' && values[field.key] !== '',
    );
    const settings = (
        <ThemeCardSettings attrs={node.attrs} update={updateAttributes} />
    );

    if (card === null) {
        return (
            <CardFrame
                label={__('Theme card')}
                selected={selected}
                onRemove={deleteNode}
                settings={settings}
            >
                <div
                    data-test="theme-card-off"
                    className="flex min-w-0 items-start gap-3 opacity-60"
                >
                    <IconTile icon={Palette} />
                    <p className="text-ink-2 text-small min-w-0">
                        {__(
                            'From the :theme theme, which isn’t installed. Kept here; it shows nothing on the site.',
                            { theme: codeOf(key) },
                        )}
                    </p>
                </div>
            </CardFrame>
        );
    }

    return (
        <CardFrame
            label={card.label}
            selected={selected}
            onRemove={deleteNode}
            defaultOpen={
                Object.keys(values).length === 0 && card.fields.length > 0
            }
            preview={
                first === undefined ? undefined : String(values[first.key])
            }
            settings={settings}
        >
            <div className="flex min-w-0 items-start gap-3">
                <IconTile icon={Palette} />
                <div className="grid min-w-0 gap-1">
                    <p className="text-ink truncate font-semibold">
                        {first === undefined
                            ? card.label
                            : String(values[first.key])}
                    </p>
                    <p className="text-ink-2 text-small">
                        {__('From the :theme theme', { theme: card.themeName })}
                    </p>
                </div>
            </div>
        </CardFrame>
    );
}

/** A theme card's fields, in the card's panel or the rail's inspector. */
export function ThemeCardSettings({ attrs, update }: CardSettingsProps) {
    const key = (attrs.card as string | null) ?? '';
    const card = useThemeCard(key);

    if (card === null) {
        return (
            <p className="text-ink-2 text-small">
                {__(
                    'Its theme isn’t installed, so its settings can’t be changed here. Remove the card, or install the theme again.',
                )}
            </p>
        );
    }

    return (
        <CardFields
            cardKey={key}
            fields={card.fields}
            values={valuesOf(attrs)}
            update={update}
        />
    );
}
