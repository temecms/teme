import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Form } from '@/components/form';
import { ArrowLeft } from 'lucide-react';
import { lazy, Suspense, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import TaxonomiesController from '@/actions/App/Http/Admin/TaxonomiesController';
import { ConfirmAction } from '@/components/confirm-action';
import InputError from '@/components/input-error';
import { FormPage, FormPanel } from '@/components/patterns/form-page';
import { SaveBar } from '@/components/patterns/save-bar';
import {
    Fact,
    Facts,
    Field,
    Flag,
    Hint,
    toggle,
} from '@/components/types/builder-parts';
import { Button } from '@/components/ui/button';
import { IconTile } from '@/components/ui/icon-tile';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Notice } from '@/components/ui/notice';
import { PluginMark } from '@/components/ui/plugin-mark';
import { RadioGroup, RadioGroupChoice } from '@/components/ui/radio-group';
import { useSectionCrumb } from '@/lib/crumbs';
import { __, __n } from '@/lib/i18n';
import { navIcon } from '@/lib/nav-icons';
import { show as addresses } from '@/routes/settings/addresses';
import { index as taxonomiesIndex, show } from '@/routes/taxonomies';
import type { TaxonomyPage } from '@/types';

/** The icon, then the two names side by side from the small breakpoint. */
const NAMES_STYLE = {
    '--names-cols': 'auto minmax(0, 1fr) minmax(0, 1fr)',
} as CSSProperties;

const IconPicker = lazy(() => import('@/components/types/icon-picker'));

/** "Films", "Posts and Films", "Movies, TV Shows and Games". */
function andList(names: string[]): string {
    return names.length < 2
        ? (names[0] ?? '')
        : `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]}`;
}

/** A section's wrapper: a place an address can point to. */
function Section({ id, children }: { id: string; children: ReactNode }) {
    return (
        <div id={id} tabIndex={-1} className="scroll-mt-16">
            {children}
        </div>
    );
}

/**
 * One taxonomy: made here and edited, declared by code and only looked at,
 * or new. A locked site shows the same pages with nothing to change.
 */
export default function TaxonomiesShow(page: TaxonomyPage) {
    const title =
        page.mode === 'new' ? __('New taxonomy') : page.taxonomy.plural;
    const tabTitle =
        page.mode === 'new'
            ? __('New taxonomy')
            : __('Taxonomy: :name', { name: page.taxonomy.plural });
    // Discard starts the form again from the saved taxonomy, and so does a save: the server may keep a word its own way.
    const [starts, setStarts] = useState(0);
    const startAgain = () => setStarts((count) => count + 1);
    const structureCrumb = useSectionCrumb('structure');

    setLayoutProps({
        breadcrumbs: [
            structureCrumb,
            { title: __('Taxonomies'), href: taxonomiesIndex() },
            {
                title,
                href:
                    page.mode === 'new'
                        ? taxonomiesIndex()
                        : show(page.taxonomy.key),
            },
        ],
    });

    return (
        <FormPage
            title={title}
            description={headerLine(page)}
            actions={
                <Button variant="ghost" asChild>
                    <Link href={taxonomiesIndex().url}>
                        <ArrowLeft aria-hidden="true" />
                        {__('All taxonomies')}
                    </Link>
                </Button>
            }
        >
            <Head title={tabTitle} />

            <div className="grid gap-4">
                {page.mode === 'view' && page.source === 'code' && (
                    <CodeNote page={page} />
                )}
                {page.plugin !== null && (
                    <PluginNote
                        plugin={page.plugin}
                        plural={page.taxonomy.plural}
                        enabled={page.pluginEnabled}
                    />
                )}
                {page.mode === 'view' &&
                    page.source !== 'code' &&
                    page.plugin === null && <LockNote />}
                {page.source === 'refused' && page.reason !== null && (
                    <Notice tone="danger">
                        <p>Can’t be used: {page.reason}</p>
                    </Notice>
                )}

                {page.mode === 'new' || page.mode === 'edit' ? (
                    <TaxonomyForm
                        key={`${page.mode}:${page.taxonomy.key}:${starts}`}
                        page={page}
                        startAgain={startAgain}
                    />
                ) : (
                    <ViewPanels page={page} />
                )}
            </div>
        </FormPage>
    );
}

/** What the form holds, beyond what is typed into it. */
type TaxonomyFormState = {
    singular: string;
    plural: string;
    key: string;
    segment: string;
    icon: string;
    hierarchical: boolean;
    isPublic: boolean;
    types: string[];
};

/** The saved taxonomy as the form starts from it. */
function savedState(saved: TaxonomyPage['taxonomy']): TaxonomyFormState {
    return {
        singular: saved.singular,
        plural: saved.plural,
        key: saved.key,
        segment: saved.segment,
        icon: saved.icon,
        hierarchical: saved.hierarchical,
        isPublic: saved.public,
        types: saved.types,
    };
}

// What the form holds, in one shape for the saved taxonomy and for the state;
// the ticked types sorted, so unticking and ticking again leaves the form clean.
const snapshot = (value: TaxonomyFormState): string =>
    JSON.stringify({ ...value, types: [...value.types].sort() });

function TaxonomyForm({
    page,
    startAgain,
}: {
    page: TaxonomyPage;
    startAgain: () => void;
}) {
    const saved = page.taxonomy;
    const [singular, setSingular] = useState(saved.singular);
    const [plural, setPlural] = useState(saved.plural);
    const [key, setKey] = useState(saved.key);
    const [segment, setSegment] = useState(saved.segment);
    const [icon, setIcon] = useState(saved.icon);
    const [hierarchical, setHierarchical] = useState(saved.hierarchical);
    const [isPublic, setIsPublic] = useState(saved.public);
    const [base, setBase] = useState('');
    const [types, setTypes] = useState(saved.types);
    const [pickerMounted, setPickerMounted] = useState(false);
    const [pickerOpen, setPickerOpen] = useState(false);
    const creating = page.mode === 'new';
    const Icon = navIcon(icon);
    const lowered =
        singular.trim() === ''
            ? 'taxonomy'
            : singular.trim().toLocaleLowerCase();
    // Nested can't turn flat while any term sits under another.
    const arrangementLocked = !creating && saved.hierarchical && page.under > 0;
    // Whether terms have public pages can't change while there are terms.
    const publicLocked = !creating && page.terms > 0;
    const lockedTypes = page.options.types.filter(
        (type) => type.locked && !type.plugin,
    );
    // A taxonomy that isn't public and has no terms can be made public: it
    // takes the base typed here, as a new taxonomy does.
    const needsBase = isPublic && (creating || !saved.public);
    const typed = base.trim() === '' ? 'genre' : base.trim();
    const state: TaxonomyFormState = {
        singular,
        plural,
        key,
        segment,
        icon,
        hierarchical,
        isPublic,
        types,
    };

    return (
        <>
            <div className="grid gap-4">
                <Form
                    {...(creating
                        ? TaxonomiesController.store.form()
                        : TaxonomiesController.update.form(saved.key))}
                    onSuccess={startAgain}
                    className="grid gap-4"
                >
                    {({ processing, errors, isDirty }) => (
                        <>
                            <InputError message={errors.key} />
                            <InputError message={errors.taxonomy} />
                            <input type="hidden" name="icon" value={icon} />

                            <Section id="taxonomy-section-names">
                                <FormPanel
                                    title="Names"
                                    description="What the taxonomy is called across the admin."
                                >
                                    <div
                                        className="grid items-start gap-5 sm:grid-cols-(--names-cols)"
                                        style={NAMES_STYLE}
                                    >
                                        <div className="grid justify-items-start gap-2">
                                            <p className="text-small text-ink-2 font-medium">
                                                {__('Icon')}
                                            </p>
                                            <IconTile icon={Icon} size="lg" />
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                data-test="taxonomy-icon-change"
                                                onClick={() => {
                                                    setPickerMounted(true);
                                                    setPickerOpen(true);
                                                }}
                                            >
                                                {__('Change icon')}
                                            </Button>
                                        </div>
                                        <Field
                                            id="taxonomy-singular"
                                            name="singular"
                                            label="Singular name"
                                            value={singular}
                                            error={errors.singular}
                                            onChange={setSingular}
                                            hint={`As in “Add ${lowered}”.`}
                                        />
                                        <Field
                                            id="taxonomy-plural"
                                            name="plural"
                                            label="Plural name"
                                            value={plural}
                                            error={errors.plural}
                                            onChange={setPlural}
                                            hint="The menu’s entry and the term screen’s title."
                                        />
                                    </div>
                                    {creating ? (
                                        <Field
                                            id="taxonomy-key"
                                            name="key"
                                            label="Key"
                                            value={key}
                                            error={errors.key}
                                            onChange={setKey}
                                            hint="Stored on every term, so it can’t be changed once the taxonomy is made. Lower-case letters, digits and underscores, starting with a letter."
                                        />
                                    ) : (
                                        <div className="grid gap-1">
                                            <p className="text-small text-ink-2 font-medium">
                                                Key
                                            </p>
                                            <code id="taxonomy-key">
                                                {saved.key}
                                            </code>
                                            <Hint>
                                                Stored on every term, so it
                                                never changes.
                                            </Hint>
                                        </div>
                                    )}
                                </FormPanel>
                            </Section>

                            <Section id="taxonomy-section-terms">
                                <FormPanel
                                    title="Terms"
                                    description="Whether they sit under one another, and which types use them."
                                >
                                    <div className="grid gap-2">
                                        <p
                                            id="taxonomy-arrangement-label"
                                            className="text-small text-ink-2 font-medium"
                                        >
                                            How terms are arranged
                                        </p>
                                        <RadioGroup
                                            name="hierarchical"
                                            aria-labelledby="taxonomy-arrangement-label"
                                            value={hierarchical ? '1' : '0'}
                                            disabled={arrangementLocked}
                                            onValueChange={(next) =>
                                                setHierarchical(next === '1')
                                            }
                                        >
                                            {(
                                                [
                                                    [
                                                        false,
                                                        `Flat, as tags: each ${lowered} stands on its own`,
                                                        'taxonomy-flat',
                                                    ],
                                                    [
                                                        true,
                                                        `Nested, as categories: a ${lowered} can sit under another`,
                                                        'taxonomy-nested',
                                                    ],
                                                ] as const
                                            ).map(([nested, label, id]) => (
                                                <RadioGroupChoice
                                                    key={id}
                                                    id={id}
                                                    value={nested ? '1' : '0'}
                                                    label={label}
                                                />
                                            ))}
                                        </RadioGroup>
                                        {arrangementLocked && (
                                            // A disabled radio isn't sent: this carries the saved arrangement.
                                            <input
                                                type="hidden"
                                                name="hierarchical"
                                                value="1"
                                            />
                                        )}
                                        {arrangementLocked && (
                                            <p
                                                id="taxonomy-arrangement-reason"
                                                className="text-small"
                                            >
                                                {flattenReason(
                                                    saved.singular,
                                                    saved.plural,
                                                    page.under,
                                                )}
                                            </p>
                                        )}
                                        <Hint>
                                            In the editor, flat terms are typed,
                                            as tags are; nested ones are ticked
                                            in a list, as categories are.
                                        </Hint>
                                        <InputError
                                            message={errors.hierarchical}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <p className="text-small text-ink-2 font-medium">
                                            Used by
                                        </p>
                                        {page.options.types.map((type) => (
                                            <Flag
                                                key={type.key}
                                                id={`taxonomy-type-${type.key}`}
                                                name="types[]"
                                                value={type.key}
                                                label={type.plural}
                                                checked={types.includes(
                                                    type.key,
                                                )}
                                                disabled={
                                                    type.locked || type.plugin
                                                }
                                                hint={
                                                    type.plugin
                                                        ? __(
                                                              'Comes from a plugin, whose updates choose its taxonomies.',
                                                          )
                                                        : undefined
                                                }
                                                onCheckedChange={(checked) =>
                                                    setTypes((current) =>
                                                        toggle(
                                                            current,
                                                            type.key,
                                                            checked === true,
                                                        ),
                                                    )
                                                }
                                            />
                                        ))}
                                        {lockedTypes.length > 0 && (
                                            <p
                                                id="taxonomy-types-reason"
                                                className="text-small"
                                            >
                                                {takenOffReason(
                                                    lockedTypes.map(
                                                        (type) => type.plural,
                                                    ),
                                                    saved.plural,
                                                )}
                                            </p>
                                        )}
                                        <Hint>
                                            Their editors offer a {lowered}{' '}
                                            picker, and a {lowered}’s page lists
                                            their items. The same choice as each
                                            type’s Taxonomies, on Structure ›
                                            Types.
                                        </Hint>
                                        <InputError message={errors.types} />
                                    </div>
                                </FormPanel>
                            </Section>

                            <Section id="taxonomy-section-admin">
                                <FormPanel
                                    title="In the admin"
                                    description="Where its term screen is."
                                >
                                    <div className="grid gap-2">
                                        <Label htmlFor="taxonomy-segment">
                                            Admin address
                                        </Label>
                                        <div className="flex min-w-0 items-center gap-2">
                                            <code className="shrink-0">
                                                /admin/
                                            </code>
                                            <Input
                                                id="taxonomy-segment"
                                                name="segment"
                                                value={segment}
                                                onChange={(event) =>
                                                    setSegment(
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <Hint>
                                            Where the term screen is in the
                                            admin. Changing it moves no public
                                            page; only bookmarks to the old
                                            admin address stop working.
                                        </Hint>
                                        <InputError message={errors.segment} />
                                    </div>
                                </FormPanel>
                            </Section>

                            <Section id="taxonomy-section-site">
                                <FormPanel
                                    title="On the site"
                                    description="Whether each term has a page of its own."
                                >
                                    <Flag
                                        id="taxonomy-public"
                                        control="switch"
                                        name="public"
                                        label="Terms have public pages"
                                        checked={isPublic}
                                        disabled={publicLocked}
                                        error={errors.public}
                                        onCheckedChange={(checked) =>
                                            setIsPublic(checked === true)
                                        }
                                        hint={`Each ${lowered} gets a page listing the published items of every type that uses it, newest first, with its feed.`}
                                        reason={
                                            publicLocked
                                                ? `${saved.plural} have terms (${page.terms}), so whether they have public pages can’t change.`
                                                : undefined
                                        }
                                    />
                                    {needsBase && (
                                        <Field
                                            id="taxonomy-base"
                                            name="base"
                                            label="Address base"
                                            value={base}
                                            error={errors.base}
                                            onChange={setBase}
                                            placeholder="genre"
                                            hint={`The first part of each ${lowered}’s address, as in /${typed}/action/. Once the taxonomy is made, this changes in Settings › Addresses.`}
                                        />
                                    )}
                                    {!creating && saved.public && isPublic && (
                                        <AddressLine page={page} />
                                    )}
                                </FormPanel>
                            </Section>

                            <SaveBar
                                dirty={
                                    isDirty ||
                                    snapshot(state) !==
                                        snapshot(savedState(saved))
                                }
                                processing={processing}
                                onDiscard={startAgain}
                                saveLabel={
                                    creating ? 'Add taxonomy' : 'Save taxonomy'
                                }
                                what={
                                    saved.plural.trim() === ''
                                        ? __('this taxonomy')
                                        : saved.plural
                                }
                                testId="taxonomy-save"
                            />
                        </>
                    )}
                </Form>

                {page.mode === 'edit' && (
                    <Section id="taxonomy-section-delete">
                        <DeletePanel page={page} />
                    </Section>
                )}
            </div>

            {pickerMounted && (
                <Suspense fallback={null}>
                    <IconPicker
                        open={pickerOpen}
                        onOpenChange={setPickerOpen}
                        value={icon}
                        onChoose={setIcon}
                    />
                </Suspense>
            )}
        </>
    );
}

function ViewPanels({ page }: { page: TaxonomyPage }) {
    const taxonomy = page.taxonomy;
    const used = page.options.types
        .filter((type) => taxonomy.types.includes(type.key))
        .map((type) => type.plural);

    return (
        <>
            <div className="grid gap-4">
                <Section id="taxonomy-section-names">
                    <FormPanel
                        title="Names"
                        description="What the taxonomy is called across the admin."
                    >
                        <Facts>
                            <Fact label="Singular name">
                                {taxonomy.singular}
                            </Fact>
                            <Fact label="Plural name">{taxonomy.plural}</Fact>
                            <Fact label="Key">
                                <code>{taxonomy.key}</code>
                            </Fact>
                        </Facts>
                    </FormPanel>
                </Section>
                <Section id="taxonomy-section-terms">
                    <FormPanel
                        title="Terms"
                        description="Whether they sit under one another, and which types use them."
                    >
                        <Facts>
                            <Fact label="Arranged">
                                {taxonomy.hierarchical
                                    ? 'Nested, as categories'
                                    : 'Flat, as tags'}
                            </Fact>
                            <Fact label="Used by">
                                {used.length === 0 ? 'None' : andList(used)}
                            </Fact>
                            <Fact label="Terms">
                                {page.terms}
                                {page.termsUrl !== null && (
                                    <>
                                        {' '}
                                        <Link
                                            href={page.termsUrl}
                                            className="text-accent-ink underline underline-offset-3"
                                        >
                                            Open {taxonomy.plural}
                                        </Link>
                                    </>
                                )}
                            </Fact>
                        </Facts>
                    </FormPanel>
                </Section>
                <Section id="taxonomy-section-site">
                    <FormPanel
                        title="On the site"
                        description="Whether each term has a page of its own."
                    >
                        <Facts>
                            <Fact label="Public pages">
                                {taxonomy.public ? 'Yes' : 'No'}
                            </Fact>
                            {page.address !== null && (
                                <Fact label="Public address">
                                    <code>{page.address}</code>{' '}
                                    <Link
                                        href={addresses.url()}
                                        className="text-accent-ink underline underline-offset-3"
                                    >
                                        Change in Settings › Addresses
                                    </Link>
                                </Fact>
                            )}
                        </Facts>
                    </FormPanel>
                </Section>
            </div>
        </>
    );
}

function AddressLine({ page }: { page: TaxonomyPage }) {
    return (
        <div className="grid gap-2">
            <p className="text-small text-ink-2 font-medium">Public address</p>
            <p className="text-pretty">
                <code>{page.address}</code>
                {page.example !== null && page.address !== null ? (
                    <>
                        {' '}
                        For example{' '}
                        {page.address.replace('{slug}', page.example)}.{' '}
                    </>
                ) : (
                    ' '
                )}
                <Link
                    href={addresses.url()}
                    className="text-accent-ink underline underline-offset-3"
                >
                    Change in Settings › Addresses
                </Link>
                , which keeps every old address working as a redirect.
            </p>
        </div>
    );
}

function DeletePanel({ page }: { page: TaxonomyPage }) {
    const plural = page.taxonomy.plural;
    const reason = deleteReason(plural, page.terms);

    return (
        <FormPanel title="Delete this taxonomy">
            {reason !== null && <p id="taxonomy-delete-reason">{reason}</p>}
            {page.termsUrl !== null && page.terms > 0 && (
                <Button
                    variant="neutral"
                    asChild
                    className="justify-self-start"
                >
                    <Link href={page.termsUrl}>
                        {__('Open :plural', { plural })}
                    </Link>
                </Button>
            )}
            {reason === null ? (
                <Form {...TaxonomiesController.destroy.form(page.taxonomy.key)}>
                    {() => (
                        <ConfirmAction
                            title={`Delete ${plural}?`}
                            description="It has no terms, so only the taxonomy goes."
                            confirmLabel={`Delete ${plural}`}
                        >
                            <Button
                                type="submit"
                                variant="danger-quiet"
                                size="sm"
                                data-test="taxonomy-delete"
                            >
                                Delete {plural}
                            </Button>
                        </ConfirmAction>
                    )}
                </Form>
            ) : null}
        </FormPanel>
    );
}

function CodeNote({ page }: { page: TaxonomyPage }) {
    return (
        <Notice tone="info">
            {page.taxonomy.plural} are declared by code, so they can’t be
            changed or deleted here.
            {page.taxonomy.public && (
                <>
                    {' '}
                    Their address base can still change:{' '}
                    <Link
                        href={addresses.url()}
                        className="text-accent-ink underline underline-offset-3"
                    >
                        Settings › Addresses
                    </Link>
                    .
                </>
            )}
        </Notice>
    );
}

/** A plugin's taxonomy: only looked at here, as its types are. */
function PluginNote({
    plugin,
    plural,
    enabled,
}: {
    plugin: string;
    plural: string;
    enabled: boolean;
}) {
    return (
        <Notice tone="info">
            <p className="flex flex-wrap items-center gap-1">
                <PluginMark name={plugin} />
                <span>
                    {__(
                        'Comes from :plugin. Its key, names and address change with the plugin’s updates, not here.',
                        { plugin },
                    )}
                </span>
            </p>
            {!enabled && (
                <p>
                    {__(
                        ':plugin isn’t enabled, so :plural are hidden from the menu, the editor and the site. Their terms are kept, and come back when it’s enabled again.',
                        { plugin, plural },
                    )}
                </p>
            )}
        </Notice>
    );
}

function LockNote() {
    return (
        <Notice tone="info">
            <p>
                Taxonomies are locked on this site (TEME_TYPES_LOCKED): change
                them where they’re made, and bring them here with{' '}
                <code>php artisan teme:types:import</code>.
            </p>
            <p>
                You can still look at each taxonomy, and download
                teme-types.json.
            </p>
        </Notice>
    );
}

/** The line under the title, for the mode the page is in. */
function headerLine(page: TaxonomyPage): string {
    if (page.mode === 'new') {
        return 'A way of your own to group content, such as genres or studios. Its term screen appears in the menu as soon as it’s added.';
    }

    if (page.source === 'code') {
        return 'Declared by code, and shown here so you can see how it’s set up.';
    }

    const made =
        page.made === null
            ? __('Made here.')
            : __('Made here on :date.', { date: page.made });
    const count =
        page.terms === 0
            ? __('No terms yet.')
            : __n(':count term.|:count terms.', page.terms);

    return page.plugin === null ? `${made} ${count}` : count;
}

/** Why a nested taxonomy with terms under others can't become flat. */
function flattenReason(
    singular: string,
    plural: string,
    under: number,
): string {
    return under === 1
        ? `1 ${singular.toLocaleLowerCase()} sits under others, so ${plural} can’t become flat. Move it to the top first.`
        : `${under} ${plural.toLocaleLowerCase()} sit under others, so ${plural} can’t become flat. Move them to the top first.`;
}

/** Why types whose items carry the taxonomy's terms can't be taken off. */
function takenOffReason(types: string[], plural: string): string {
    const names = andList(types);
    const lowered = plural.toLocaleLowerCase();

    if (types.length === 1) {
        return `${names} has items with ${lowered} chosen, so it can’t be taken off. Remove the ${lowered} from its items first.`;
    }

    return types.length === 2
        ? `${names} have items with ${lowered} chosen, so neither can be taken off. Remove the ${lowered} from their items first.`
        : `${names} have items with ${lowered} chosen, so none of them can be taken off. Remove the ${lowered} from their items first.`;
}

/** Why a taxonomy with terms can't be deleted, or null when it can. */
function deleteReason(plural: string, terms: number): string | null {
    if (terms === 0) {
        return null;
    }

    return terms === 1
        ? `${plural} have 1 term, so the taxonomy can’t be deleted. Delete it first.`
        : `${plural} have ${terms} terms, so the taxonomy can’t be deleted. Delete them first.`;
}
