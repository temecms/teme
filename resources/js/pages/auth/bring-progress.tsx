import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { AuthLink, AuthPage } from '@/components/patterns/auth-page';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { Progress } from '@/components/ui/progress';
import { StepBar } from '@/components/ui/step-bar';
import { __ } from '@/lib/i18n';
import { login } from '@/routes';
import { progress as progressRoute, show } from '@/routes/first-run/bring';

type MoveProgress = {
    state: 'queued' | 'running' | 'installing' | 'failed' | 'done';
    step: number;
    message: string | null;
    copy: boolean;
};

export default function BringProgress({
    progress,
}: {
    progress: MoveProgress;
}) {
    const [move, setMove] = useState(progress);
    const active =
        move.state === 'queued' ||
        move.state === 'running' ||
        move.state === 'installing';

    useEffect(() => {
        if (!active) {
            return;
        }

        const controller = new AbortController();
        let timer: ReturnType<typeof setTimeout>;

        async function read() {
            try {
                const response = await fetch(progressRoute.url(), {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: controller.signal,
                });

                if (response.ok) {
                    setMove((await response.json()) as MoveProgress);
                } else if (response.status === 404) {
                    setMove((previous) => ({
                        ...previous,
                        state: 'failed',
                        message: __('Teme no longer has this move’s progress.'),
                    }));
                }
            } catch {
                // A brief connection loss during the restore can clear on the next poll.
            }

            if (!controller.signal.aborted) {
                timer = setTimeout(read, 2000);
            }
        }

        timer = setTimeout(read, 2000);

        return () => {
            controller.abort();
            clearTimeout(timer);
        };
    }, [active]);

    if (move.state === 'failed') {
        return (
            <AuthPage brand="teme" title={__('The move stopped')}>
                {move.message && (
                    <Notice tone="danger">{__(move.message)}</Notice>
                )}
                <p className="text-body text-ink-2">
                    {__('Your old site and its backups aren’t changed.')}
                </p>
                <div className="flex flex-wrap items-center gap-3">
                    <Button asChild variant="primary">
                        <Link href={show({ query: { retry: 1 } })}>
                            {__('Try again')}
                        </Link>
                    </Button>
                    <AuthLink asChild>
                        <Link href={show({ query: { change: 1 } })}>
                            {__('Change the storage details')}
                        </Link>
                    </AuthLink>
                </div>
            </AuthPage>
        );
    }

    if (move.state === 'done') {
        return (
            <AuthPage
                brand="teme"
                title={
                    move.copy
                        ? __('Your copy is ready')
                        : __('Your site is here')
                }
                lead={__(
                    'Sign in with the same email and password as on the old site.',
                )}
            >
                <div className="grid gap-2">
                    <h2 className="text-body text-ink font-medium">
                        {__('What’s next')}
                    </h2>
                    <ol className="text-body text-ink-2 grid list-decimal gap-1 ps-5">
                        {(move.copy
                            ? [
                                  __(
                                      'Look around: a few posts, the menus, the pictures.',
                                  ),
                                  __(
                                      'When you’re happy, choose Make this the real site on the dashboard. It brings anything written since, then takes over.',
                                  ),
                              ]
                            : [
                                  __('Point your domain at this server.'),
                                  __(
                                      'Keep the old site for a week, then switch it off.',
                                  ),
                              ]
                        ).map((line) => (
                            <li key={line}>{line}</li>
                        ))}
                    </ol>
                </div>
                <Button asChild variant="primary">
                    <Link href={login()}>{__('Sign in')}</Link>
                </Button>
            </AuthPage>
        );
    }

    const steps = [
        __('Check the backup'),
        __('Bring the content'),
        __('Bring the pictures and files'),
        __('Install the theme and plugins'),
        __('Finish'),
    ];

    return (
        <AuthPage
            brand="teme"
            title={__('Bringing your site here')}
            lead={__(
                'You can close this page; it carries on. Come back to this address to see how it’s going.',
            )}
        >
            <Progress
                value={move.step}
                max={steps.length}
                label={__('Bringing your site here')}
            />
            <StepBar
                steps={steps}
                current={move.step}
                aria-label={__('Restore steps')}
            />
        </AuthPage>
    );
}
