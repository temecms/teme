import { Link } from '@inertiajs/react';
import { Check, ChevronDown } from 'lucide-react';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { Panel, PanelBody } from '@/components/ui/panel';
import { TextButton } from '@/components/ui/text-button';
import { __ } from '@/lib/i18n';
import type { ReleaseWithWords, ReleaseWords } from '@/types';

/** How many of the smaller changes show before the rest is asked for. */
const FEW = 3;

/** And how many of a changelog's changes. */
const FEW_CHANGES = 6;

/**
 * What's new (issue 1918): the releases to come, or the one that runs, in
 * their own words, so nobody is sent elsewhere to read them. Two versions
 * behind is a section for each, the newest open.
 */
export function WhatsNew({
    releases,
    running,
    when,
}: {
    releases: ReleaseWithWords[];
    /** Whether this is the release that runs, whose things can be shown now. */
    running: boolean;
    when: (iso: string) => string;
}) {
    const said = releases.filter(
        (release) => release.said !== null || hasChanges(release),
    );

    if (said.length === 0) {
        return null;
    }

    const many = releases.length > 1;

    return (
        <Panel aria-labelledby="updates-news" data-test="updates-news">
            <PanelBody className="text-body gap-0 px-6 py-5">
                <h2 id="updates-news" className="text-lead mb-3 font-semibold">
                    {running
                        ? __('What’s new in :version', {
                              version: releases[0].version,
                          })
                        : many
                          ? __('What’s new in :count versions', {
                                count: releases.length,
                            })
                          : __('What’s new')}
                </h2>
                {many
                    ? releases.map((release, at) => (
                          <Release
                              key={release.version}
                              release={release}
                              startsOpen={at === 0}
                              when={when}
                          />
                      ))
                    : releases.map((release) => (
                          <Words key={release.version} release={release} />
                      ))}
            </PanelBody>
        </Panel>
    );
}

const hasChanges = (release: ReleaseWithWords): boolean =>
    release.changes !== null &&
    (release.changes.intro !== null || release.changes.groups.length > 0);

/** One of several releases: its version and date, which open what it brings; only named when it says nothing here. */
function Release({
    release,
    startsOpen,
    when,
}: {
    release: ReleaseWithWords;
    startsOpen: boolean;
    when: (iso: string) => string;
}) {
    const [open, setOpen] = useState(startsOpen);
    const id = useId();
    const name = (
        <>
            <span className="font-semibold">
                {__('Teme :version', { version: release.version })}
            </span>
            <span className="text-small text-ink-3 font-normal">
                {when(release.publishedAt)}
            </span>
        </>
    );

    return (
        <section
            data-test={`updates-news-${release.version}`}
            className="border-line border-t py-1"
        >
            {release.said === null && !hasChanges(release) ? (
                <h3 className="flex min-h-11 flex-wrap items-center gap-x-3">
                    {name}
                </h3>
            ) : (
                <>
                    <h3>
                        <button
                            type="button"
                            aria-expanded={open}
                            aria-controls={id}
                            onClick={() => setOpen(!open)}
                            className="focus-visible:outline-ring flex min-h-11 w-full items-center gap-x-3 rounded-md text-start focus-visible:outline-2"
                        >
                            <span className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-3">
                                {name}
                            </span>
                            <ChevronDown
                                aria-hidden="true"
                                className={`text-ink-3 size-4 shrink-0 transition-transform duration-(--dur-1) ${open ? 'rotate-180' : ''}`}
                            />
                        </button>
                    </h3>
                    <div id={id} hidden={!open} className="pb-3">
                        <Words release={release} />
                    </div>
                </>
            )}
        </section>
    );
}

/** What one release brings: its own words, else the changelog's list. */
function Words({ release }: { release: ReleaseWithWords }) {
    if (release.said !== null) {
        return <Said words={release.said} />;
    }

    return release.changes === null ? null : (
        <Changes changes={release.changes} />
    );
}

function Said({ words }: { words: ReleaseWords }) {
    const [all, setAll] = useState(false);
    const small = all ? words.small : words.small.slice(0, FEW);

    return (
        <div className="grid grid-cols-1">
            {words.highlights.map((highlight) => (
                <article
                    key={highlight.title}
                    data-test="updates-highlight"
                    className={`border-line grid grid-cols-1 gap-4 py-4 not-first:border-t first:pt-1 ${highlight.picture !== null ? 'items-center sm:grid-cols-2 sm:gap-5' : ''}`}
                >
                    {highlight.picture !== null && (
                        <img
                            src={highlight.picture.src}
                            width={highlight.picture.width}
                            height={highlight.picture.height}
                            alt={highlight.picture.alt}
                            loading="lazy"
                            className="outline-line max-h-64 w-full rounded-md object-contain outline outline-1"
                        />
                    )}
                    <div className="grid content-start justify-items-start gap-1">
                        <h4 className="font-semibold">{highlight.title}</h4>
                        <p className="text-ink-2 text-pretty">
                            {highlight.words}
                        </p>
                        {highlight.show !== null ? (
                            <TextButton asChild>
                                <Link href={highlight.show}>
                                    {__('Show me')}
                                    <span className="sr-only">{`: ${highlight.title}`}</span>
                                </Link>
                            </TextButton>
                        ) : (
                            <p className="text-small text-ink-3">
                                {__('You’ll find it in :where.', {
                                    where: highlight.where,
                                })}
                            </p>
                        )}
                    </div>
                </article>
            ))}
            {words.small.length > 0 && (
                <div
                    data-test="updates-small"
                    className="border-line grid gap-2 pt-4 not-first:border-t"
                >
                    <h4 className="font-semibold">
                        {__('Smaller changes and fixes')}
                    </h4>
                    <ul className="text-ink-2 grid gap-2">
                        {small.map((line) => (
                            <li key={line} className="flex gap-3">
                                <span className="flex h-lh shrink-0 items-center">
                                    <Check
                                        aria-hidden="true"
                                        className="text-ok-ink size-4"
                                    />
                                </span>
                                {line}
                            </li>
                        ))}
                    </ul>
                    <More
                        left={words.small.length - small.length}
                        onMore={() => setAll(true)}
                    />
                </div>
            )}
        </div>
    );
}

/** The changelog's own list, for a release that says nothing of itself. */
function Changes({
    changes,
}: {
    changes: NonNullable<ReleaseWithWords['changes']>;
}) {
    const [all, setAll] = useState(false);
    const total = changes.groups.reduce(
        (count, group) => count + group.items.length,
        0,
    );
    let room = all ? total : FEW_CHANGES;
    const groups = changes.groups.flatMap((group) => {
        const items = group.items.slice(0, room);
        room -= items.length;

        return items.length === 0 ? [] : [{ ...group, items }];
    });

    return (
        <div className="grid gap-4" data-test="updates-changes">
            {changes.intro !== null && (
                <p className="text-ink-2 text-pretty">{changes.intro}</p>
            )}
            {groups.map((group) => (
                <div key={group.heading} className="grid gap-1">
                    <h4 className="text-small text-ink-2 font-semibold">
                        {group.heading}
                    </h4>
                    <ul className="divide-line divide-y">
                        {group.items.map((item) => (
                            <li key={item.title} className="py-2">
                                <span className="font-medium">
                                    {item.title}
                                </span>
                                {item.words !== '' && (
                                    <span className="text-small text-ink-2 block text-pretty">
                                        {item.words}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
            <More
                left={all ? 0 : total - Math.min(total, FEW_CHANGES)}
                onMore={() => setAll(true)}
            />
        </div>
    );
}

function More({
    left,
    onMore,
}: {
    left: number;
    onMore: () => void;
}): ReactNode {
    return (
        left > 0 && (
            <TextButton onClick={onMore} className="justify-self-start">
                {__('Show :count more', { count: left })}
            </TextButton>
        )
    );
}
