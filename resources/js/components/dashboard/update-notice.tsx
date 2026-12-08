import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';
import { savePreferences } from '@/lib/preferences';
import type { DashboardPage } from '@/types';

/**
 * Home's slim notice that a release of Teme is waiting (issue 1002), for
 * someone who may update. The × hides it until the next release, as the
 * person's own preference. A security release shows in the warning tone, with
 * no ×, and says to update soon.
 */
export function UpdateNotice({
    notice,
}: {
    notice: NonNullable<DashboardPage['updateNotice']>;
}) {
    const [hidden, setHidden] = useState(false);

    if (hidden) {
        return null;
    }

    const links = (
        <span className="flex flex-wrap items-center gap-x-4 gap-y-1">
            {!notice.security && (
                <Link href={notice.url} className="underline">
                    {__('See what’s new')}
                </Link>
            )}
            <Button variant="outline" size="sm" asChild>
                <Link href={notice.url} data-test="home-update-open">
                    {__('Update')}
                </Link>
            </Button>
        </span>
    );

    return (
        <Notice
            tone={notice.security ? 'warn' : 'info'}
            data-test="home-update-notice"
            className="mb-6 py-3"
            action={links}
            onDismiss={
                notice.security
                    ? undefined
                    : () =>
                          void savePreferences({
                              'updates.hidden_version': notice.version,
                          }).then((saved) => setHidden(saved))
            }
        >
            {notice.security ? (
                <span className="font-medium">
                    {__(
                        'Teme :version is available. It fixes a security problem. Update soon.',
                        { version: notice.version },
                    )}
                </span>
            ) : (
                <>
                    <span className="font-medium">
                        {__('Teme :version is available.', {
                            version: notice.version,
                        })}
                    </span>{' '}
                    {notice.summary}
                </>
            )}
        </Notice>
    );
}
