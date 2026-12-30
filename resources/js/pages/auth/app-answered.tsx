import { Link } from '@inertiajs/react';
import { useEffect } from 'react';
import ManagementApiController from '@/actions/App/Http/Admin/Settings/ManagementApiController';
import { AuthPage } from '@/components/patterns/auth-page';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';

/**
 * After an app was allowed or refused (issue 1880): the browser goes back to
 * the app by itself. The page stays for an app on this device, which opens
 * without leaving it, and for a browser that couldn't go.
 */
export default function AppAnswered({
    app,
    may,
    back,
    again,
    go,
}: {
    app: string;
    /** What it may do now, in a sentence; null when it was refused. */
    may: string | null;
    /** The app's own address, with the answer. */
    back: string;
    /** The address that asks once more. */
    again: string;
    /** Whether to go there at once: the first time only. */
    go: boolean;
}) {
    useEffect(() => {
        if (go) {
            // In this page's place, so Back doesn't send a spent answer again.
            window.location.replace(back);
        }
    }, [go, back]);

    return (
        <AuthPage
            title={
                may === null
                    ? __(':app isn’t connected', { app })
                    : __(':app is connected', { app })
            }
            lead={
                may === null
                    ? __('Nothing was shared with it, and nothing changed.')
                    : __(
                          ':may You can change this or stop it at any time under Settings, Apps and AI assistants.',
                          { may },
                      )
            }
        >
            <div className="grid gap-2">
                <Button asChild variant="primary" className="w-full">
                    <a href={back} data-test="app-back">
                        {__('Go back to :app', { app })}
                    </a>
                </Button>
                <Button asChild variant="neutral" className="w-full">
                    {may === null ? (
                        <a href={again} data-test="app-again">
                            {__('Try again')}
                        </a>
                    ) : (
                        <Link
                            href={ManagementApiController.show.url()}
                            data-test="app-manage"
                        >
                            {__('Change what it may do')}
                        </Link>
                    )}
                </Button>
            </div>
        </AuthPage>
    );
}
