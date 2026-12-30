import { useHttp } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { MediaGrid } from '@/components/media/media-grid';
import type { TileAction } from '@/components/media/media-grid';
import { tidySlug } from '@/components/editor/tidy-slug';
import { SearchField } from '@/components/list/search-field';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Notice } from '@/components/ui/notice';
import { SelectField } from '@/components/ui/select-field';
import { Textarea } from '@/components/ui/textarea';
import { __ } from '@/lib/i18n';
import {
    pick as pickFromSource,
    search as searchSource,
} from '@/routes/media/sources';
import type {
    MediaDetailsData,
    MediaRow,
    MediaSourceItem,
    MediaSourceTab,
} from '@/types';

/** The tile width the picker's library grid uses. */
const SOURCE_TILE = { wide: 160, phone: 148 };

type SearchAnswer = {
    items: MediaSourceItem[];
    more: boolean;
    message: string | null;
    /** The plugin's settings, when they put the message right and the viewer may change them. */
    settingsHref: string | null;
};

/** A tab's value in the picker's tabs: the plugin's code and the source's ID. */
export function sourceTabValue(tab: MediaSourceTab): string {
    return `source:${tab.plugin}/${tab.id}`;
}

/** A source's item as a tile of the same grid the library draws: a picture, a name and who made it. */
function asRow(item: MediaSourceItem): MediaRow {
    return {
        id: item.id,
        kind: 'image',
        title: item.title,
        filename: item.title,
        extension: '',
        width: item.width,
        height: item.height,
        sizeBytes: 0,
        thumbUrl: item.thumbUrl,
        processing: 'ready',
        uses: 0,
        hasAlt: true,
        alt: null,
        credit: item.credit === '' ? null : item.credit,
        licence: item.licence === '' ? null : item.licence,
        trashed: false,
        here: item.mediaId !== null,
        createdAt: '',
        uploaderName: null,
        fact:
            item.credit === ''
                ? item.licence === ''
                    ? '—'
                    : item.licence
                : item.credit,
    };
}

type TabProps = {
    tab: MediaSourceTab;
    /** The tab is the one showing; its first search runs the first time it is. */
    active: boolean;
    chosen: MediaSourceItem | null;
    onChoose: (item: MediaSourceItem | null) => void;
    /** Enter or a double-click: chosen and brought in at once. */
    onUse: (item: MediaSourceItem) => void;
};

/**
 * A plugin's tab in the media picker: the same search box and grid the
 * library has, drawn by Teme for a source the plugin answers. Its pictures
 * come through Teme, never from the outside host. Choosing one shows its
 * details at the side, where Use brings it into the library.
 */
export function MediaSourceSearch({
    tab,
    active,
    chosen,
    onChoose,
    onUse,
}: TabProps) {
    const { submit } = useHttp();
    const [items, setItems] = useState<MediaSourceItem[]>([]);
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);
    const [more, setMore] = useState(false);
    const [message, setMessage] = useState<string | null>(null);
    const [settingsHref, setSettingsHref] = useState<string | null>(null);
    const [filters, setFilters] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [asked, setAsked] = useState(false);
    const latest = useRef(0);

    const load = useCallback(
        async (
            words: string,
            next: number,
            narrowed: Record<string, string>,
        ): Promise<void> => {
            const ticket = ++latest.current;
            setBusy(true);

            try {
                const answer = (await submit(
                    searchSource(
                        { plugin: tab.plugin, source: tab.id },
                        {
                            query: {
                                q: words || undefined,
                                page: next,
                                filters: narrowed,
                            },
                        },
                    ),
                )) as SearchAnswer;

                if (ticket !== latest.current) {
                    return;
                }

                setItems((current) =>
                    next === 1 ? answer.items : [...current, ...answer.items],
                );
                setMore(answer.more);
                setPage(next);
                setMessage(answer.message);
                setSettingsHref(answer.settingsHref);
            } catch {
                if (ticket === latest.current) {
                    setSettingsHref(null);
                    setMessage(
                        __(':source didn’t answer. Try again in a moment.', {
                            source: tab.label,
                        }),
                    );
                }
            } finally {
                if (ticket === latest.current) {
                    setBusy(false);
                }
            }
        },
        [submit, tab.plugin, tab.id, tab.label],
    );

    useEffect(() => {
        if (active && !asked) {
            setAsked(true);
            void load('', 1, {});
        }
    }, [active, asked, load]);

    const narrowed = Object.values(filters).some((value) => value !== '');

    // A filter works at once, on the words last searched for.
    const narrow = (next: Record<string, string>) => {
        setFilters(next);
        onChoose(null);
        void load(query, 1, next);
    };

    const rows = items.map(asRow);

    const onTile = (id: string, how: TileAction) => {
        const item = items.find((each) => each.id === id) ?? null;

        if (item === null) {
            return;
        }

        if (how === 'click' || how === 'space') {
            onChoose(chosen?.id === id ? null : item);

            return;
        }

        onChoose(item);
        onUse(item);
    };

    return (
        <div className="grid gap-4">
            <div role="search" className="flex flex-wrap items-end gap-2">
                <SearchField
                    id={`media-source-${tab.plugin}-${tab.id}-search`}
                    className="w-full sm:w-70"
                    defaultValue={query}
                    placeholder={__('Search :source', { source: tab.label })}
                    aria-label={__('Search :source', { source: tab.label })}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            const words = event.currentTarget.value.trim();
                            setQuery(words);
                            onChoose(null);
                            void load(words, 1, filters);
                        }
                    }}
                />
                {tab.filters.map((filter) => (
                    <div key={filter.id} className="grid gap-1">
                        <Label
                            htmlFor={`media-source-${tab.plugin}-${tab.id}-${filter.id}`}
                        >
                            {filter.label}
                        </Label>
                        <SelectField
                            id={`media-source-${tab.plugin}-${tab.id}-${filter.id}`}
                            emptyLabel={filter.any}
                            value={filters[filter.id] ?? ''}
                            onValueChange={(value) =>
                                narrow({ ...filters, [filter.id]: value })
                            }
                            options={filter.options}
                        />
                    </div>
                ))}
                {narrowed && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        data-test="media-source-clear"
                        onClick={() => narrow({})}
                    >
                        {__('Clear filters')}
                    </Button>
                )}
            </div>
            <p className="text-small text-ink-3">
                {__(
                    'The picture is copied into your library when you use it, with its credit and licence.',
                )}
            </p>
            {message !== null && (
                <Notice
                    tone="warn"
                    role="alert"
                    data-test="media-source-message"
                    action={
                        settingsHref === null ? undefined : (
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={settingsHref}
                                    target="_blank"
                                    rel="noopener"
                                >
                                    {__('Open its settings')}
                                </a>
                            </Button>
                        )
                    }
                >
                    {message}
                </Notice>
            )}
            {message === null && !busy && asked && rows.length === 0 && (
                <p className="text-small text-ink-2">
                    {query !== '' && narrowed
                        ? __('Nothing matches “:words” with these filters.', {
                              words: query,
                          })
                        : query === ''
                          ? __('Search to see pictures from :source.', {
                                source: tab.label,
                            })
                          : __('Nothing in :source matches that search.', {
                                source: tab.label,
                            })}
                </p>
            )}
            {busy && rows.length === 0 && (
                <p className="text-small text-ink-3" aria-busy="true">
                    {__('Searching…')}
                </p>
            )}
            <MediaGrid
                rows={rows}
                size={SOURCE_TILE}
                selectedIds={chosen === null ? [] : [chosen.id]}
                picker
                onAction={onTile}
            />
            {more && (
                <Button
                    type="button"
                    variant="neutral"
                    size="sm"
                    className="justify-self-center"
                    disabled={busy}
                    onClick={() => void load(query, page + 1, filters)}
                >
                    {__('Load more')}
                </Button>
            )}
        </div>
    );
}

/** What a person calls a source's picture before using it (issue 1938). */
export type SourceWords = {
    title: string;
    fileName: string;
    /** The file name was typed; until then it follows the title. */
    named: boolean;
    /** Null while the source has said nothing of it and nothing was typed. */
    alt: string | null;
    caption: string | null;
};

type WordErrors = Partial<
    Record<'title' | 'fileName' | 'alt' | 'caption', string>
>;

/** Words as a file name, as the server keeps it: at most 80 letters, digits and hyphens. */
function asFileName(words: string): string {
    return tidySlug(words.normalize('NFD').replace(/[̀-ͯ]/g, ''))
        .slice(0, 80)
        .replace(/-+$/, '');
}

function wordsFrom(item: MediaSourceItem): SourceWords {
    return {
        title: item.title,
        fileName: item.fileName,
        named: false,
        alt: item.alt,
        caption: item.caption,
    };
}

/** The file name's box, with the extension after it when the source says which it is. */
function FileNameInput({
    extension,
    ...props
}: React.ComponentProps<typeof Input> & { extension: string }) {
    return (
        <div className="flex items-center gap-2">
            <Input {...props} className="min-w-0 flex-1" />
            {extension !== '' && (
                <span className="text-small text-ink-3">.{extension}</span>
            )}
        </div>
    );
}

/** Title, file name, alt text and caption, filled from the source; its credit and licence aren't the person's to change. */
function SourceFields({
    item,
    words,
    errors,
    disabled,
    source,
    onChange,
}: {
    item: MediaSourceItem;
    words: SourceWords;
    errors: WordErrors;
    disabled: boolean;
    source: string;
    onChange: (words: SourceWords) => void;
}) {
    // Shown where the source gives its own words only once the picture is used.
    const later = __('As :source gives it', { source });

    return (
        <>
            <Field
                htmlFor="media-source-title"
                label={__('Title')}
                error={errors.title}
            >
                <Input
                    id="media-source-title"
                    value={words.title}
                    maxLength={255}
                    disabled={disabled}
                    onChange={(event) => {
                        const title = event.currentTarget.value;
                        onChange({
                            ...words,
                            title,
                            fileName: words.named
                                ? words.fileName
                                : asFileName(title),
                        });
                    }}
                />
            </Field>
            <Field
                htmlFor="media-source-file-name"
                label={__('File name')}
                help={__(
                    'Part of the picture’s address. It can’t change later.',
                )}
                error={errors.fileName}
            >
                <FileNameInput
                    id="media-source-file-name"
                    extension={item.extension}
                    value={words.fileName}
                    maxLength={200}
                    disabled={disabled}
                    autoComplete="off"
                    spellCheck={false}
                    onChange={(event) =>
                        onChange({
                            ...words,
                            fileName: event.currentTarget.value,
                            named: true,
                        })
                    }
                    onBlur={() => {
                        const tidied = asFileName(words.fileName);
                        // Emptied, it follows the title again.
                        onChange({
                            ...words,
                            fileName:
                                tidied === ''
                                    ? asFileName(words.title)
                                    : tidied,
                            named: words.named && tidied !== '',
                        });
                    }}
                />
            </Field>
            <Field
                htmlFor="media-source-alt"
                label={__('Alt text')}
                help={__(
                    'What the picture shows, for someone who can’t see it.',
                )}
                error={errors.alt}
            >
                <Textarea
                    id="media-source-alt"
                    rows={2}
                    value={words.alt ?? ''}
                    maxLength={1000}
                    placeholder={words.alt === null ? later : undefined}
                    disabled={disabled}
                    onChange={(event) =>
                        onChange({ ...words, alt: event.currentTarget.value })
                    }
                />
            </Field>
            <Field
                htmlFor="media-source-caption"
                label={__('Caption')}
                error={errors.caption}
            >
                <Textarea
                    id="media-source-caption"
                    rows={2}
                    value={words.caption ?? ''}
                    maxLength={2000}
                    placeholder={words.caption === null ? later : undefined}
                    disabled={disabled}
                    onChange={(event) =>
                        onChange({
                            ...words,
                            caption: event.currentTarget.value,
                        })
                    }
                />
            </Field>
        </>
    );
}

type DetailsProps = {
    tab: MediaSourceTab;
    item: MediaSourceItem | null;
    /** What the person calls it, kept while the picker is open. */
    words: (item: MediaSourceItem) => SourceWords;
    onWords: (item: MediaSourceItem, words: SourceWords) => void;
    errors: WordErrors;
    /** Set while the file is being fetched; Use, Enter and a double-click all start it. */
    working: boolean;
    problem: string | null;
    onUse: (item: MediaSourceItem) => void;
};

/** The side of a plugin's tab: the chosen picture, what to call it, who made it, its licence, and Use. */
export function MediaSourceDetails({
    item,
    words,
    onWords,
    errors,
    working,
    problem,
    onUse,
    tab,
}: DetailsProps) {
    if (item === null) {
        return (
            <p className="text-small text-ink-3">
                {__('Select a picture to see its details.')}
            </p>
        );
    }

    return (
        <div className="grid gap-4" data-test="media-source-details">
            {item.thumbUrl !== null && (
                <img
                    src={item.thumbUrl}
                    alt=""
                    className="outline-img-outline w-full rounded-md outline-1 -outline-offset-1 max-md:w-24"
                />
            )}
            {/* One already here keeps the words it has there. */}
            {item.mediaId === null && (
                <SourceFields
                    item={item}
                    words={words(item)}
                    errors={errors}
                    disabled={working}
                    source={tab.label}
                    onChange={(next) => onWords(item, next)}
                />
            )}
            <div className="grid gap-1">
                {item.mediaId !== null && (
                    <p className="text-body font-semibold wrap-anywhere">
                        {item.title}
                    </p>
                )}
                <p className="text-small text-ink-3">
                    {__(':width × :height', {
                        width: item.width,
                        height: item.height,
                    })}
                </p>
                {item.credit !== '' && (
                    <p className="text-small text-ink-2 wrap-anywhere">
                        {__('Credit: :credit', { credit: item.credit })}
                    </p>
                )}
                {item.licence !== '' && (
                    <p className="text-small text-ink-2 wrap-anywhere">
                        {__('Licence: :licence', { licence: item.licence })}
                    </p>
                )}
                <p className="text-small text-ink-3">
                    {__('From :source', { source: tab.label })}
                </p>
            </div>
            {item.mediaId !== null && (
                <p className="text-small text-ink-2">
                    {__(
                        'You already have this picture, so Teme won’t copy it again.',
                    )}
                </p>
            )}
            {/* Always in sight, however long the fields are. */}
            <div className="bg-surface-2 border-line sticky -bottom-5 z-(--z-sticky) -mx-5 -mb-5 grid gap-2 border-t px-5 pt-3 pb-4">
                {problem !== null && (
                    <p className="text-small text-danger-ink" role="alert">
                        {problem}
                    </p>
                )}
                <Button
                    type="button"
                    disabled={working}
                    data-test="media-source-use"
                    onClick={() => onUse(item)}
                >
                    {working
                        ? item.mediaId !== null
                            ? __('Opening it…')
                            : __('Adding to the library…')
                        : item.mediaId !== null
                          ? __('Use the one you have')
                          : __('Use this picture')}
                </Button>
            </div>
        </div>
    );
}

/** Brings one item into the library: the file's details when it worked, or the sentence for why not. */
export function useBringIn(tab: MediaSourceTab | null) {
    const { submit, setData, errors, clearErrors } = useHttp<{
        id: string;
        title?: string;
        fileName?: string;
        alt?: string;
        caption?: string;
    }>();
    const [working, setWorking] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    // By source and item, so words typed for one are there when the person comes back to it.
    const [typed, setTyped] = useState<Record<string, SourceWords>>({});
    const keyOf = useCallback(
        (item: MediaSourceItem): string =>
            `${tab === null ? '' : sourceTabValue(tab)}#${item.id}`,
        [tab],
    );
    const words = useCallback(
        (item: MediaSourceItem): SourceWords =>
            typed[keyOf(item)] ?? wordsFrom(item),
        [typed, keyOf],
    );

    const bringIn = useCallback(
        async (item: MediaSourceItem): Promise<MediaDetailsData | null> => {
            if (tab === null) {
                return null;
            }

            setWorking(true);
            setProblem(null);

            try {
                const { title, fileName, alt, caption } = words(item);
                setData(
                    item.mediaId === null
                        ? {
                              id: item.id,
                              title,
                              fileName,
                              ...(alt === null ? {} : { alt }),
                              ...(caption === null ? {} : { caption }),
                          }
                        : { id: item.id },
                );
                const details = (await submit(
                    pickFromSource({ plugin: tab.plugin, source: tab.id }),
                )) as MediaDetailsData | undefined;

                // A refusal comes back as undefined, its sentence in the form's errors.
                if (details === undefined) {
                    return null;
                }

                return details;
            } catch {
                setProblem(
                    __(
                        'Teme couldn’t add that picture. Try another, or try again in a moment.',
                    ),
                );

                return null;
            } finally {
                setWorking(false);
            }
        },
        [tab, submit, setData, words],
    );

    return {
        bringIn,
        words,
        setWords: (item: MediaSourceItem, next: SourceWords) =>
            setTyped((current) => ({ ...current, [keyOf(item)]: next })),
        errors: errors as WordErrors,
        working,
        problem: problem ?? errors.id ?? null,
        clear: () => {
            setProblem(null);
            clearErrors();
        },
    };
}
