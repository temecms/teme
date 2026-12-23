import { Circle, CircleCheck, CircleX, Loader2, Undo2 } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import RequestUpdateController from '@/actions/App/Http/Admin/Tools/Updates/RequestUpdateController';
import { useAsk } from '@/components/extensions/use-ask';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { __, __n } from '@/lib/i18n';
import { show as showSettings } from '@/routes/settings';
import type { TemeUpdate, TemeUpdateStep, UpdatesPage } from '@/types';

/** The seven steps of an update, in the order the updater takes them. */
const STEPS = [
    'deploy',
    'web',
    'worker',
    'worker-long',
    'scheduler',
    'check',
    'updater',
] as const;

/** The command that restores a backup, typed at the server as it is. */
const RESTORE_COMMAND = 'php artisan teme:backup:restore';

/** How each state of a step reads to a screen reader, looked up as it is drawn. */
function stateWords(state: string): string {
    const words: Record<string, string> = {
        done: __('Done'),
        started: __('Under way'),
        pending: __('Waiting'),
        failed: __('Failed'),
        'switched-back': __('Switched back'),
    };

    return words[state] ?? state;
}

/** A length of time as "42 s" or "3 min 40 s". */
export function duration(startedAt: string, finishedAt: string): string {
    const seconds = Math.max(
        0,
        Math.round(
            (new Date(finishedAt).getTime() - new Date(startedAt).getTime()) /
                1000,
        ),
    );
    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;

    if (minutes === 0) {
        return __(':seconds s', { seconds: rest });
    }

    return rest === 0
        ? __(':minutes min', { minutes })
        : __(':minutes min :seconds s', { minutes, seconds: rest });
}

/** A command or a setting's name, as it is typed. */
export function Code({ children }: { children: ReactNode }) {
    return <code className="bg-surface-2 rounded-sm px-1">{children}</code>;
}

/**
 * A translated sentence with commands or settings' names in it: each `:name`
 * the words hold is drawn as `Code`, so the whole sentence stays one line to
 * translate.
 */
export function WithCode({
    words,
    codes,
}: {
    words: string;
    codes: Record<string, string>;
}) {
    return (
        <>
            {words
                .split(/(:[A-Za-z]+)/)
                .map((part, at) =>
                    part.startsWith(':') && part.slice(1) in codes ? (
                        <Code key={at}>{codes[part.slice(1)]}</Code>
                    ) : (
                        <Fragment key={at}>{part}</Fragment>
                    ),
                )}
        </>
    );
}

/**
 * A sentence with "Settings › Updates" in it, as the updater's refusals name
 * the page, made a link to that page (issue 534).
 */
export function WithSettingsLink({ words }: { words: string }) {
    const page = __('Settings › Updates');

    return (
        <>
            {words.split(page).map((part, at) => (
                <Fragment key={at}>
                    {at > 0 && (
                        <TextLink href={showSettings({ group: 'updates' })}>
                            {page}
                        </TextLink>
                    )}
                    {part}
                </Fragment>
            ))}
        </>
    );
}

/** Every step, in order, those the updater hasn't recorded yet as waiting. */
function allSteps(update: TemeUpdate): TemeUpdateStep[] {
    return STEPS.map(
        (step) =>
            update.steps.find((entry) => entry.step === step) ?? {
                step,
                state: 'pending',
                startedAt: null,
                finishedAt: null,
                detail: null,
            },
    );
}

/** What a step says, in the demo's words. */
function stepWords(
    step: TemeUpdateStep,
    update: TemeUpdate,
    deploy: UpdatesPage['deploys'][number] | undefined,
): string {
    switch (step.step) {
        case 'deploy': {
            if (step.state !== 'done') {
                return __('deploy');
            }

            const backup = update.backupRun ?? deploy?.backupRun ?? null;

            return backup !== null
                ? __n(
                      'deploy: backup :backup taken, :count migration ran|deploy: backup :backup taken, :count migrations ran',
                      deploy?.migrations ?? 0,
                      { backup },
                  )
                : __('deploy: no migration was waiting');
        }
        case 'web':
            return __('web answers with :version', { version: update.to });
        case 'worker':
            return __('worker: healthy');
        case 'worker-long':
            return __('worker-long: healthy');
        case 'scheduler':
            return __('scheduler: healthy');
        case 'check':
            return __(
                'Last check: every part healthy, and the site answers with :version',
                { version: update.to },
            );
        default:
            return __('updater: asked to start on :version', {
                version: update.to,
            });
    }
}

function StateIcon({ state }: { state: string }) {
    const common = 'size-4 shrink-0';

    return (
        <>
            <span className="flex h-5 items-center">
                {state === 'done' ? (
                    <CircleCheck
                        aria-hidden="true"
                        className={`${common} text-ok-ink`}
                    />
                ) : state === 'started' ? (
                    <Loader2
                        aria-hidden="true"
                        className={`${common} motion-safe:animate-spin`}
                    />
                ) : state === 'failed' ? (
                    <CircleX
                        aria-hidden="true"
                        className={`${common} text-danger-ink`}
                    />
                ) : state === 'switched-back' ? (
                    <Undo2
                        aria-hidden="true"
                        className={`${common} text-warn-ink`}
                    />
                ) : (
                    <Circle
                        aria-hidden="true"
                        className={`${common} text-ink-2`}
                    />
                )}
            </span>
            <span className="sr-only">{`${stateWords(state)}. `}</span>
        </>
    );
}

/** The steps as an ordered list, each with its state and time. */
function Steps({
    update,
    deploy,
    when,
}: {
    update: TemeUpdate;
    deploy: UpdatesPage['deploys'][number] | undefined;
    when: (iso: string) => string;
}) {
    return (
        <ol className="grid gap-2" data-test="update-steps">
            {allSteps(update).map((step) => {
                const time = step.finishedAt ?? step.startedAt;

                return (
                    <li key={step.step} className="flex items-start gap-2">
                        <StateIcon state={step.state} />
                        <span>
                            <span data-test={`update-step-${step.step}`}>
                                {stepWords(step, update, deploy)}
                            </span>
                            {time !== null && (
                                <span className="text-ink-2">
                                    {' · '}
                                    {when(time)}
                                </span>
                            )}
                            {step.detail !== null && step.state !== 'done' && (
                                <span className="text-ink-2 block">
                                    {step.detail}
                                </span>
                            )}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

/** Asks for an update or a roll back: says what will happen first, then for the password in place when it isn't recent. */
export function AskForUpdate({
    version,
    kind,
    label,
    variant = 'default',
    disabled = false,
    describedBy,
    testId,
}: {
    version: string;
    kind: 'update' | 'rollback';
    label: string;
    variant?: 'default' | 'outline';
    disabled?: boolean;
    describedBy?: string;
    testId: string;
}) {
    const [open, setOpen] = useState(false);
    const { ask, busy, password } = useAsk(
        __('Updating Teme asks for your password.'),
    );
    const back = kind === 'rollback';

    return (
        <>
            <Button
                type="button"
                data-test={testId}
                variant={variant}
                disabled={disabled || busy}
                aria-describedby={describedBy}
                onClick={() => setOpen(true)}
            >
                {label}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {back
                                ? __('Go back to Teme :version?', { version })
                                : __('Update to Teme :version?', { version })}
                        </DialogTitle>
                        <DialogDescription>
                            {back
                                ? __(
                                      'Your content stays. The site restarts, so readers can’t open it for part of about three minutes.',
                                  )
                                : __(
                                      'The site restarts, so readers can’t open it for part of about three minutes.',
                                  )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setOpen(false)}
                        >
                            {__('Cancel')}
                        </Button>
                        <Button
                            type="button"
                            data-test="update-confirm"
                            onClick={() => {
                                setOpen(false);
                                ask({
                                    url: RequestUpdateController.url(),
                                    data: { version, kind },
                                });
                            }}
                        >
                            {back ? __('Go back') : __('Update now')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            {password}
        </>
    );
}

/** The steps of the last update, folded under Technical details. */
export function LastUpdate({
    update,
    deploys,
    when,
}: {
    update: TemeUpdate;
    deploys: UpdatesPage['deploys'];
    when: (iso: string) => string;
}) {
    const deploy = deploys.find(
        (run) =>
            run.outcome === 'deployed' &&
            run.version === update.to &&
            (update.startedAt === null || run.finishedAt >= update.startedAt),
    );
    const backup = update.backupRun ?? deploy?.backupRun ?? null;

    return (
        <div className="grid gap-3">
            <Steps update={update} deploy={deploy} when={when} />
            {update.status === 'failed' && backup !== null && (
                <p>
                    <WithCode
                        words={__(
                            'A backup was taken just before: :backup. If the database needs it, restore it at the server: :command, then choose that backup.',
                            { backup },
                        )}
                        codes={{ command: RESTORE_COMMAND }}
                    />
                </p>
            )}
        </div>
    );
}
