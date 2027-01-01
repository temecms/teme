import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { PanelAside } from '@/components/dashboard/panel-aside';
import { Button } from '@/components/ui/button';
import { TextButton } from '@/components/ui/text-button';
import { __ } from '@/lib/i18n';
import { index, moderate } from '@/routes/comments';
import type { NewCommentsData } from '@/types';

/**
 * The newest comments that wait, answered on the spot: Approve or Spam,
 * each with Undo in its message (issue 1900).
 */
export function NewComments({ data }: { data: NewCommentsData }) {
    const [busy, setBusy] = useState(false);
    const move = (id: string, to: 'approved' | 'spam') => {
        setBusy(true);
        router.post(
            moderate().url,
            { moves: [{ id, to }] },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    return (
        <>
            <PanelAside>
                <TextButton className="text-small" asChild>
                    <Link href={index().url}>{__('All comments')}</Link>
                </TextButton>
            </PanelAside>
            {data.comments.length === 0 ? (
                <p className="text-small text-ink-2">
                    {__('No comment waits.')}
                </p>
            ) : (
                <ul>
                    {data.comments.map((comment) => {
                        const by = comment.by ?? __('Someone');

                        return (
                            <li
                                key={comment.id}
                                className="border-line grid gap-0.5 border-t py-3 first:border-t-0 first:pt-0 last:pb-0"
                            >
                                <p className="text-small text-ink break-words">
                                    {comment.text}
                                </p>
                                <p className="text-small text-ink-2 break-words">
                                    {__(':name, on :title', {
                                        name: by,
                                        title: comment.on,
                                    })}
                                </p>
                                <div className="mt-1 flex gap-1">
                                    <Button
                                        variant="neutral"
                                        size="sm"
                                        className="max-md:min-h-11"
                                        disabled={busy}
                                        aria-label={__(
                                            'Approve the comment by :name',
                                            { name: by },
                                        )}
                                        onClick={() =>
                                            move(comment.id, 'approved')
                                        }
                                    >
                                        {__('Approve')}
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        className="max-md:min-h-11"
                                        disabled={busy}
                                        aria-label={__(
                                            'Mark the comment by :name as spam',
                                            { name: by },
                                        )}
                                        onClick={() => move(comment.id, 'spam')}
                                    >
                                        {__('Spam')}
                                    </Button>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </>
    );
}
