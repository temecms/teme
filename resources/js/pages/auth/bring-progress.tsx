import { Link } from '@inertiajs/react';
import { Check, Circle, Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { AuthLink, AuthPage } from '@/components/patterns/auth-page';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { Progress } from '@/components/ui/progress';
import { StatusPill } from '@/components/ui/status-pill';
import { __, __n } from '@/lib/i18n';
import { login } from '@/routes';
import { progress as progressRoute, show } from '@/routes/first-run/bring';

type MoveProgress = {
    state: 'queued' | 'running' | 'installing' | 'failed' | 'done';
    step: number;
    message: string | null;
    copy: boolean;
    summary: {
        content?: number;
        files?: number;
        bytes?: number;
        people?: number;
        theme?: string | null;
        plugins?: string[];
    } | null;
};

/** What the move is bringing, as a tag on every screen of it (issue 1246). */
function RoleTag({ copy }: { copy: boolean }) {
    return (
        <StatusPill tone="neutral" data-test="move-role">
            {copy ? __('As a copy') : __('As the real site')}
        </StatusPill>
    );
}

/** Each step's line under its name, from what the chosen backup holds. */
function stepDetails(summary: MoveProgress['summary']): string[] {
    const count = new Intl.NumberFormat();
    const plugins = summary?.plugins ?? [];

    return [
        __('It can be read, and this server has room.'),
        summary?.content === undefined
            ? __('Posts, pages and people')
            : __(':content posts, pages and other items, :people people', {
                  content: count.format(summary.content),
                  people: count.format(summary.people ?? 0),
              }),
        summary?.files === undefined
            ? __('Pictures and files')
            : __n(
                  ':files file, :size MB|:files files, :size MB',
                  summary.files,
                  {
                      files: count.format(summary.files),
                      size: count.format(
                          Math.round((summary.bytes ?? 0) / 1024 / 1024),
                      ),
                  },
              ),
        plugins.length === 0
            ? summary?.theme
                ? __('The theme :theme', { theme: summary.theme })
                : __('The theme and plugins the backup lists')
            : __n(
                  'The theme and :count plugin|The theme and :count plugins',
                  plugins.length,
              ),
        __('Open the saved keys and passwords, and check the result.'),
    ];
}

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
                <div>
                    <RoleTag copy={move.copy} />
                </div>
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
                <div>
                    <RoleTag copy={move.copy} />
                </div>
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
                                      'When you’re happy, choose Use this copy as the real site on the dashboard, or Bring the newest backup to bring anything written since.',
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
    const details = stepDetails(move.summary);
    const current = Math.min(move.step, steps.length - 1);
    const percent = Math.round((current / steps.length) * 100);

    return (
        <AuthPage
            brand="teme"
            width="mid"
            title={__('Bringing your site here')}
            lead={__(
                'You can close this page; it carries on. Come back to this address to see how it’s going.',
            )}
        >
            <div>
                <RoleTag copy={move.copy} />
            </div>
            <div className="grid gap-2">
                <div className="text-small text-ink-2 flex justify-between">
                    <span>
                        {__('Step :step of :count', {
                            step: current + 1,
                            count: steps.length,
                        })}
                    </span>
                    <span>{percent}%</span>
                </div>
                <Progress
                    value={percent}
                    max={100}
                    label={__('Bringing your site here')}
                />
            </div>
            <ol
                className="grid gap-1"
                aria-label={__('Restore steps')}
                data-test="move-steps"
            >
                {steps.map((step, index) => {
                    const state =
                        index < current
                            ? 'done'
                            : index === current
                              ? 'run'
                              : 'wait';

                    return (
                        <li
                            key={step}
                            data-state={state}
                            aria-current={state === 'run' ? 'step' : undefined}
                            className="group data-[state=run]:bg-accent-soft flex items-center gap-3 rounded-md px-3 py-2"
                        >
                            <span className="flex size-6 shrink-0 items-center justify-center">
                                {state === 'done' ? (
                                    <Check
                                        aria-hidden
                                        className="text-ok-ink size-4"
                                    />
                                ) : state === 'run' ? (
                                    <Loader2
                                        aria-hidden
                                        className="text-accent size-4 motion-safe:animate-spin"
                                    />
                                ) : (
                                    <Circle
                                        aria-hidden
                                        className="text-ink-3 size-4"
                                    />
                                )}
                            </span>
                            <span className="grid min-w-0 flex-1">
                                <span className="text-body text-ink font-medium">
                                    {step}
                                </span>
                                <span className="text-small text-ink-3">
                                    {details[index]}
                                </span>
                            </span>
                            <span className="text-small text-ink-3 group-data-[state=run]:text-on-accent-soft shrink-0">
                                {state === 'done'
                                    ? __('Done')
                                    : state === 'run'
                                      ? __('Under way')
                                      : __('Waiting')}
                            </span>
                        </li>
                    );
                })}
            </ol>
        </AuthPage>
    );
}
