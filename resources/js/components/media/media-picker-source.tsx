import { useHttp } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { MediaGrid } from '@/components/media/media-grid';
import type { TileAction } from '@/components/media/media-grid';
import { SearchField } from '@/components/list/search-field';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Notice } from '@/components/ui/notice';
import { SelectField } from '@/components/ui/select-field';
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

type DetailsProps = {
    tab: MediaSourceTab;
    item: MediaSourceItem | null;
    /** Set while the file is being fetched; Use, Enter and a double-click all start it. */
    working: boolean;
    problem: string | null;
    onUse: (item: MediaSourceItem) => void;
};

/** The side of a plugin's tab: the chosen picture, who made it, its licence, and Use. */
export function MediaSourceDetails({
    item,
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
                    className="outline-img-outline w-full rounded-md outline-1 -outline-offset-1"
                />
            )}
            <div className="grid gap-1">
                <p className="text-body font-semibold wrap-anywhere">
                    {item.title}
                </p>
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
    );
}

/** Brings one item into the library: the file's details when it worked, or the sentence for why not. */
export function useBringIn(tab: MediaSourceTab | null) {
    const { submit, setData, errors, clearErrors } = useHttp<{
        id: string;
    }>();
    const [working, setWorking] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    const bringIn = useCallback(
        async (item: MediaSourceItem): Promise<MediaDetailsData | null> => {
            if (tab === null) {
                return null;
            }

            setWorking(true);
            setProblem(null);

            try {
                setData({ id: item.id });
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
        [tab, submit, setData],
    );

    return {
        bringIn,
        working,
        problem: problem ?? errors.id ?? null,
        clear: () => {
            setProblem(null);
            clearErrors();
        },
    };
}
