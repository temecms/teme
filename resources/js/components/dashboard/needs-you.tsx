import { Link, usePage } from '@inertiajs/react';
import {
    Check,
    ClipboardCheck,
    MessageSquare,
    OctagonAlert,
    Plug,
    TriangleAlert,
    Undo2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { IconTile } from '@/components/ui/icon-tile';
import { TextButton } from '@/components/ui/text-button';
import { formatAgo, formatDate } from '@/lib/dates';
import { __, __n } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import type { NeedsData } from '@/types';
import type { StatusBanner } from '@/types/status';

/** The most names of plugins and themes said one by one. */
const NAMED = 3;

/**
 * The site status's problems that wait for this person. A new version of
 * Teme has its own notice at the top of Home, and a line that only tells of
 * something in progress asks nothing.
 */
export function problemsOf(banners: StatusBanner[]): StatusBanner[] {
    return banners.filter(
        (banner) =>
            banner.level !== 'info' && banner.key !== 'update-available',
    );
}

/** How many lines Needs you has. */
export function needsCount(data: NeedsData, banners: StatusBanner[]): number {
    return (
        problemsOf(banners).length +
        data.returned.length +
        (data.reviews === null ? 0 : 1) +
        (data.comments === null ? 0 : 1) +
        (data.updates === null ? 0 : 1)
    );
}

const TONES = {
    danger: 'bg-danger-soft text-danger-ink',
    warn: 'bg-warn-soft text-warn-ink',
    plain: '',
};

/** One thing that waits: what it is, a line about it, and the one button that deals with it. */
function Need({
    name,
    icon,
    tone = 'plain',
    title,
    detail,
    action,
    children,
}: {
    name: string;
    icon: LucideIcon;
    tone?: keyof typeof TONES;
    title: string;
    detail: string;
    action: { label: string; url: string } | null;
    children?: ReactNode;
}) {
    return (
        <li
            data-need={name}
            className="border-line flex flex-wrap items-start gap-3 border-t py-3 first:border-t-0 first:pt-0 last:pb-0 md:flex-nowrap"
        >
            <IconTile icon={icon} className={TONES[tone]} />
            <div className="grid min-w-0 flex-1 justify-items-start gap-0.5">
                <p className="text-body text-ink font-medium break-words">
                    {title}
                </p>
                <p className="text-small text-ink-2 break-words">{detail}</p>
                {children}
            </div>
            {action !== null && (
                // Under the words on a phone, beside them elsewhere.
                <div className="shrink-0 max-md:w-full max-md:ps-12">
                    <Button
                        variant={tone === 'danger' ? 'default' : 'neutral'}
                        size="sm"
                        className="max-md:min-h-11"
                        asChild
                    >
                        <Link href={action.url}>{action.label}</Link>
                    </Button>
                </div>
            )}
        </li>
    );
}

/** The posts that have waited longest, opened one by one without leaving Home. */
function FirstReviews({
    first,
}: {
    first: NonNullable<NeedsData['reviews']>['first'];
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <TextButton
                className="text-small"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                {open
                    ? __('Hide them')
                    : __n('Show it|Show the first :count', first.length)}
            </TextButton>
            {open && (
                <ul className="mt-1 grid gap-2">
                    {first.map((post) => (
                        <li key={post.id} className="grid">
                            <Link
                                href={post.url}
                                className="text-body text-ink font-medium break-words hover:underline"
                            >
                                {shownTitle(post.title)}
                            </Link>
                            <span className="text-small text-ink-2">
                                {post.by === null
                                    ? formatAgo(post.at)
                                    : __(':name, :time', {
                                          name: post.by,
                                          time: formatAgo(post.at),
                                      })}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}

/** The plugins and themes with a new version, by name. */
function namesOf(names: string[]): string {
    const named = names.slice(0, NAMED).join(', ');
    const more = names.length - NAMED;

    return more > 0
        ? __n(':names and :count more|:names and :count more', more, {
              names: named,
          })
        : named;
}

/** What the updates line says, by what has a new version. */
function updatesTitle({
    plugins,
    themes,
}: NonNullable<NeedsData['updates']>): string {
    if (themes.length === 0) {
        return __n(
            ':count plugin has a new version|:count plugins have a new version',
            plugins.length,
        );
    }

    return plugins.length === 0
        ? __n(
              ':count theme has a new version|:count themes have a new version',
              themes.length,
          )
        : __(':count plugins and themes have a new version', {
              count: plugins.length + themes.length,
          });
}

/**
 * Home's first panel (issue 1900): everything that waits for this person in
 * one list, the most serious first, each with one button. Empty, it is one
 * line, which HomePanel draws without a heading.
 */
export function NeedsYou({
    data,
    labelId,
}: {
    data: NeedsData;
    /** The panel's name when it has no heading: its one line then names it. */
    labelId?: string;
}) {
    const { siteStatus, siteStatusCanAct } = usePage().props;
    const problems = problemsOf(siteStatus);

    if (needsCount(data, siteStatus) === 0) {
        return (
            <div className="flex items-center gap-3" data-test="needs-nothing">
                <IconTile icon={Check} className="bg-ok-soft text-ok-ink" />
                <p className="text-body text-ink-2 min-w-0">
                    <span id={labelId} className="text-ink font-semibold">
                        {__('Nothing needs you now.')}
                    </span>{' '}
                    {siteStatusCanAct &&
                        __('Reviews, comments and checks are all done.')}
                </p>
            </div>
        );
    }

    const problem = (banner: StatusBanner) => (
        <Need
            key={`${banner.key}-${banner.message}`}
            name={banner.key}
            icon={banner.level === 'error' ? OctagonAlert : TriangleAlert}
            tone={banner.level === 'error' ? 'danger' : 'warn'}
            title={banner.message}
            detail={banner.label}
            action={
                banner.actionUrl !== null && banner.actionLabel !== null
                    ? { label: banner.actionLabel, url: banner.actionUrl }
                    : null
            }
        />
    );

    return (
        <ul data-test="needs-list">
            {problems.filter((banner) => banner.level === 'error').map(problem)}
            {data.returned.map((post) => (
                <Need
                    key={post.id}
                    name="returned"
                    icon={Undo2}
                    tone="warn"
                    title={__('“:title” came back to you', {
                        title: shownTitle(post.title),
                    })}
                    detail={post.subtitle}
                    action={{ label: __('Open it'), url: post.url }}
                />
            ))}
            {problems.filter((banner) => banner.level !== 'error').map(problem)}
            {data.reviews !== null && (
                <Need
                    name="reviews"
                    icon={ClipboardCheck}
                    title={__n(
                        ':count post waits for your review|:count posts wait for your review',
                        data.reviews.count,
                    )}
                    detail={__n(
                        'It has waited since :date.|The oldest has waited since :date.',
                        data.reviews.count,
                        { date: formatDate(data.reviews.oldest) },
                    )}
                    action={{ label: __('Review'), url: data.reviews.url }}
                >
                    <FirstReviews first={data.reviews.first} />
                </Need>
            )}
            {data.comments !== null && (
                <Need
                    name="comments"
                    icon={MessageSquare}
                    title={
                        data.comments.everyones
                            ? __n(
                                  ':count comment waits|:count comments wait',
                                  data.comments.count,
                              )
                            : __n(
                                  ':count comment waits on your posts|:count comments wait on your posts',
                                  data.comments.count,
                              )
                    }
                    detail={
                        data.comments.newest === null
                            ? ''
                            : __('The newest came :ago.', {
                                  ago: formatAgo(data.comments.newest),
                              })
                    }
                    action={{ label: __('Moderate'), url: data.comments.url }}
                />
            )}
            {data.updates !== null && (
                <Need
                    name="updates"
                    icon={Plug}
                    title={updatesTitle(data.updates)}
                    detail={namesOf([
                        ...data.updates.plugins,
                        ...data.updates.themes,
                    ])}
                    action={{ label: __('See them'), url: data.updates.url }}
                />
            )}
        </ul>
    );
}
