import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    DesignFieldInput,
    text,
    visible,
} from '@/components/themes/design-field';
import { ThemeRegions } from '@/components/themes/theme-regions';
import {
    emptyBoxMeans,
    wordsKey,
    WordsLanguages,
} from '@/components/themes/theme-words';
import type { useDesignDraft } from '@/components/themes/use-design-draft';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Field } from '@/components/ui/field';
import { SelectField } from '@/components/ui/select-field';
import { __ } from '@/lib/i18n';
import { index as navigationIndex } from '@/routes/navigation';
import type {
    DesignField,
    DesignFieldset,
    DesignSettingsPage,
    WordsLanguage,
} from '@/types';

/** The settings sections, in the order Themes shows them. */
function sections(): { key: DesignFieldset; label: string }[] {
    return [
        { key: 'site', label: __('Site') },
        { key: 'latest', label: __('Latest posts') },
        { key: 'content', label: __('Content') },
        { key: 'archive', label: __('Archive') },
    ];
}

/**
 * Whether changing a setting covers the live preview while it reloads. The
 * preview reloads after every saved change; a plain value (a number, some
 * text, an address) changes one thing the page shows and reloads without a
 * cover, while a choice, a switch, a picture, a menu, a term or a repeated
 * group can change how the page is built.
 */
function reloadsPreview(field: DesignField): boolean {
    return !['number', 'text', 'textarea', 'url'].includes(field.type);
}

/** One section of the theme's settings: a titled form panel (design system 4.12). */
function Section({
    id,
    title,
    action,
    children,
    test,
}: {
    id: string;
    title: string;
    action?: ReactNode;
    children: ReactNode;
    test?: string;
}) {
    return (
        <section
            id={id}
            data-settings-section={title}
            aria-labelledby={`${id}-heading`}
            data-test={test}
            className="bg-surface shadow-raised grid gap-5 rounded-lg p-6 max-sm:p-4"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2
                    id={`${id}-heading`}
                    className="text-lead text-ink font-semibold"
                >
                    {title}
                </h2>
                {action}
            </div>
            {children}
        </section>
    );
}

/** One of the site's own pictures in the design group, drawn as a media field. */
function siteField(
    key: string,
    label: string,
    description: string,
): DesignField {
    return {
        key,
        type: 'media',
        label,
        description,
        options: {},
        visibleWhen: {},
        group: null,
        min: null,
        max: null,
        step: null,
        unit: null,
    };
}

/**
 * The visible fields of one fieldset, ungrouped first, then each group in
 * manifest order as a foldable section.
 */
function groupedFields(fields: DesignField[]): {
    top: DesignField[];
    groups: { label: string; fields: DesignField[] }[];
} {
    const top: DesignField[] = [];
    const groups: { label: string; fields: DesignField[] }[] = [];
    const seen = new Map<string, number>();

    for (const field of fields) {
        if (field.group === null || field.group === '') {
            top.push(field);

            continue;
        }

        const index = seen.get(field.group);

        if (index === undefined) {
            seen.set(field.group, groups.length);
            groups.push({ label: field.group, fields: [field] });
        } else {
            groups[index].fields.push(field);
        }
    }

    return { top, groups };
}

/**
 * The chosen theme's own settings and menu places beside the live site:
 * drafted as they change, one group at a time, or what a search finds.
 */
export function ThemeSettings({
    page,
    design,
    name,
    only,
    query: asked,
    language: chosen,
    onLanguage,
    onReloadingChange,
}: {
    page: DesignSettingsPage;
    design: ReturnType<typeof useDesignDraft>;
    name: string;
    /** The id of the one group to show; null for all of them. */
    only: string | null;
    /** What is searched for. */
    query: string;
    /** The tag of the language the theme's words are written in; null for the site's default. */
    language: string | null;
    onLanguage: (tag: string) => void;
    /** Called when a setting that needs the preview reloaded changes. */
    onReloadingChange: () => void;
}) {
    const themeGroup = page.themeGroup;
    const { regions, canEditRegions } = page;
    const shows = (id: string) => only === null || only === id;
    const media = page.media ?? {};
    const query = asked.trim().toLowerCase();
    const matches = (field: DesignField): boolean =>
        query === '' ||
        `${field.label} ${field.description} ${field.key}`
            .toLowerCase()
            .includes(query);

    const words = page.words;
    const language =
        words?.languages.find((each) => each.tag === chosen) ??
        words?.languages[0];
    const holdsWords = (field: DesignField) =>
        words?.keys.includes(field.key) === true;

    /** A setting's words in a language, as the boxes stand. */
    const wordsIn = (field: DesignField, each: WordsLanguage): unknown =>
        each.isDefault || themeGroup === null
            ? design.themeValues[field.key]
            : (design.edits[themeGroup]?.[wordsKey(field.key, each)] ??
              words?.values[each.tag]?.[field.key] ??
              '');

    /** One setting: its control, a dot once changed, and the reload note on the split view. */
    const renderField = (field: DesignField) => {
        if (themeGroup === null) {
            return null;
        }

        // A box of words is of the language chosen; every other setting is the same in all of them.
        const written = holdsWords(field) ? language : undefined;
        const key =
            written === undefined ? field.key : wordsKey(field.key, written);
        const changed = design.edits[themeGroup]?.[key] !== undefined;
        const reloads = reloadsPreview(field);

        return (
            <div
                key={field.key}
                className="relative grid gap-2"
                data-setting={field.key}
                data-changed={changed ? 'true' : undefined}
            >
                {changed && (
                    <span
                        role="img"
                        aria-label={__('Changed')}
                        className="bg-accent absolute top-1 -left-3 size-2 rounded-full"
                    />
                )}
                <DesignFieldInput
                    field={field}
                    value={
                        written === undefined
                            ? design.themeValues[field.key]
                            : wordsIn(field, written)
                    }
                    language={
                        words !== null && words.languages.length > 1
                            ? written
                            : undefined
                    }
                    hint={
                        words === null || written === undefined
                            ? undefined
                            : emptyBoxMeans(
                                  field,
                                  words,
                                  written,
                                  design.themeValues[field.key],
                              )
                    }
                    media={media[field.key]}
                    menus={page.menus}
                    error={design.errorOf(themeGroup, key)}
                    onChange={(value) => {
                        if (reloads) {
                            onReloadingChange();
                        }

                        design.change(themeGroup, key, value);
                    }}
                />
                {reloads && (
                    <p className="text-small text-ink-3">
                        {__('The preview reloads when this changes')}
                    </p>
                )}
            </div>
        );
    };

    return (
        <div
            id="theme-settings"
            data-test="theme-settings"
            className="grid max-w-(--form-max) scroll-mt-4 gap-4"
        >
            {shows('theme-settings-logo-and-icon') &&
                (query === '' || 'logo icon'.includes(query)) && (
                    <Section
                        id="theme-settings-logo-and-icon"
                        title={__('Logo and icon')}
                        test="logo-and-icon"
                    >
                        <p
                            className="text-small text-ink-2"
                            data-test="logo-hint"
                        >
                            {page.themeShowsLogo
                                ? __(
                                      'Your theme shows the logo in its header. With no logo, it shows the site title instead.',
                                  )
                                : __(
                                      'Your current theme shows the site title, not a logo. The logo is still used for search engines, and by any theme that shows one.',
                                  )}
                        </p>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <DesignFieldInput
                                field={siteField(
                                    'site_logo',
                                    __('Logo'),
                                    __('A PNG, JPEG, WebP or SVG picture.'),
                                )}
                                value={design.designValues.site_logo}
                                media={media.site_logo}
                                error={design.errorOf('design', 'site_logo')}
                                onChange={(value) =>
                                    design.change('design', 'site_logo', value)
                                }
                            />
                            <DesignFieldInput
                                field={siteField(
                                    'site_icon',
                                    __('Site icon'),
                                    __(
                                        'The favicon and home-screen icon. Empty uses the active theme’s default, when it has one.',
                                    ),
                                )}
                                value={design.designValues.site_icon}
                                media={media.site_icon}
                                error={design.errorOf('design', 'site_icon')}
                                onChange={(value) =>
                                    design.change('design', 'site_icon', value)
                                }
                            />
                        </div>
                    </Section>
                )}

            {themeGroup === null ? (
                only === null && (
                    <p className="text-small text-ink-2">
                        {__(
                            ':name has no settings or menu places of its own.',
                            {
                                name,
                            },
                        )}
                    </p>
                )
            ) : (
                <>
                    {sections()
                        .filter(
                            (section) =>
                                shows(`theme-settings-${section.key}`) &&
                                page.fieldsets[section.key].length > 0,
                        )
                        .map((section) => {
                            const visibleFields = page.fieldsets[
                                section.key
                            ].filter(
                                (field) =>
                                    visible(field, design.themeValues) &&
                                    matches(field),
                            );

                            if (visibleFields.length === 0) {
                                return null;
                            }
                            const { top, groups } =
                                groupedFields(visibleFields);
                            const boxes = visibleFields.filter(holdsWords);

                            return (
                                <Section
                                    key={section.key}
                                    id={`theme-settings-${section.key}`}
                                    title={section.label}
                                >
                                    {words !== null &&
                                        language !== undefined &&
                                        words.languages.length > 1 &&
                                        boxes.length > 0 && (
                                            <WordsLanguages
                                                languages={words.languages}
                                                chosen={language}
                                                count={boxes.length}
                                                filled={(each) =>
                                                    boxes.filter(
                                                        (field) =>
                                                            text(
                                                                wordsIn(
                                                                    field,
                                                                    each,
                                                                ),
                                                            ).trim() !== '',
                                                    ).length
                                                }
                                                onChoose={onLanguage}
                                            />
                                        )}
                                    {top.map(renderField)}
                                    {groups.map((group) => (
                                        <Collapsible
                                            key={group.label}
                                            defaultOpen
                                            className="grid gap-3"
                                            data-test="setting-group"
                                        >
                                            <CollapsibleTrigger className="text-body text-ink flex items-center justify-between gap-2 font-medium">
                                                {group.label}
                                            </CollapsibleTrigger>
                                            <CollapsibleContent className="grid gap-5">
                                                {group.fields.map(renderField)}
                                            </CollapsibleContent>
                                        </Collapsible>
                                    ))}
                                </Section>
                            );
                        })}

                    {shows('theme-settings-menus') &&
                        page.slots.length > 0 &&
                        query === '' && (
                            <Section
                                id="theme-settings-menus"
                                test="design-menus"
                                title={__('Menus')}
                                action={
                                    <Button size="sm" variant="neutral" asChild>
                                        <Link href={navigationIndex()}>
                                            {__('Edit menus')}
                                        </Link>
                                    </Button>
                                }
                            >
                                <p className="text-small text-ink-2">
                                    {__(
                                        'A menu you choose here shows once you save, and replaces whatever Structure › Navigation sets for that place. Places you don’t change here keep Navigation’s menu.',
                                    )}
                                </p>
                                {page.slots.map((slot) => (
                                    <Field
                                        key={slot.key}
                                        htmlFor={`design-${slot.key}`}
                                        label={slot.label}
                                        error={design.errorOf(
                                            themeGroup,
                                            slot.key,
                                        )}
                                    >
                                        <SelectField
                                            id={`design-${slot.key}`}
                                            className="w-full"
                                            value={text(
                                                design.themeValues[slot.key],
                                            )}
                                            emptyLabel={__('None')}
                                            options={page.menus.map((menu) => ({
                                                value: menu.id,
                                                label: menu.name,
                                            }))}
                                            onValueChange={(value) =>
                                                design.change(
                                                    themeGroup,
                                                    slot.key,
                                                    value,
                                                )
                                            }
                                        />
                                    </Field>
                                ))}
                            </Section>
                        )}
                </>
            )}

            {shows('theme-settings-regions') && query === '' && (
                <Section id="theme-settings-regions" title={__('Regions')}>
                    <ThemeRegions
                        regions={regions}
                        level={3}
                        intro={__('Regions are filled in Structure › Regions.')}
                        canEdit={canEditRegions}
                        idPrefix="theme-settings-regions-list"
                    />
                </Section>
            )}
        </div>
    );
}
