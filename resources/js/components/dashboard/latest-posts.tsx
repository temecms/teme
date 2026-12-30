import { Link } from '@inertiajs/react';
import { PanelAside } from '@/components/dashboard/panel-aside';
import { TextButton } from '@/components/ui/text-button';
import { formatRecent } from '@/lib/dates';
import { __, __n } from '@/lib/i18n';
import { shownTitle } from '@/lib/titles';
import type { LatestData } from '@/types';

/**
 * The posts published last, each with how it does: its views, while
 * something counts them, and its comments (issue 1900).
 */
export function LatestPosts({ data }: { data: LatestData }) {
    const when = (at: string) =>
        formatRecent(at, {
            today: (time) => __('Today, :time', { time }),
            yesterday: (time) => __('Yesterday, :time', { time }),
        });

    return (
        <>
            <PanelAside>
                <TextButton className="text-small" asChild>
                    <Link href={data.seeAll}>{__('All posts')}</Link>
                </TextButton>
            </PanelAside>
            {data.items.length === 0 ? (
                <p className="text-small text-ink-2">
                    {data.everyones
                        ? __('Nothing is published yet.')
                        : __('None of your posts is published yet.')}
                </p>
            ) : (
                <ul>
                    {data.items.map((post) => (
                        <li
                            key={post.id}
                            className="border-line flex flex-wrap items-center justify-between gap-x-4 gap-y-0.5 border-t py-2 first:border-t-0 first:pt-0 last:pb-0"
                        >
                            <div className="grid min-w-0 flex-1 basis-60 justify-items-start">
                                <Link
                                    href={post.url}
                                    className="text-body text-ink font-medium break-words hover:underline"
                                >
                                    {shownTitle(post.title)}
                                </Link>
                                <span className="text-small text-ink-2">
                                    {post.by === null
                                        ? when(post.at)
                                        : `${post.by} · ${when(post.at)}`}
                                </span>
                            </div>
                            <div className="text-small text-ink-2 flex shrink-0 gap-4 tabular-nums">
                                {post.views !== null && (
                                    <span className="md:min-w-20 md:text-end">
                                        {__n(
                                            ':count view|:count views',
                                            post.views,
                                            {
                                                count: post.views.toLocaleString(),
                                            },
                                        )}
                                    </span>
                                )}
                                {post.comments !== null && (
                                    <span className="md:min-w-24 md:text-end">
                                        {__n(
                                            ':count comment|:count comments',
                                            post.comments,
                                            {
                                                count: post.comments.toLocaleString(),
                                            },
                                        )}
                                    </span>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {data.counting && data.items.length > 0 && (
                <p className="text-small text-ink-3">
                    {__('Views are for the last 30 days.')}
                </p>
            )}
        </>
    );
}
