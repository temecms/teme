import { router } from '@inertiajs/react';
import type { RequestPayload } from '@inertiajs/core';
import { useId, useRef, useState } from 'react';
import MeaningController from '@/actions/App/Http/Admin/Settings/MeaningController';
import { SettingsPanel } from '@/components/fields/settings-panel';
import { FreshPasswordDialog } from '@/components/patterns/fresh-password';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Notice } from '@/components/ui/notice';
import { Progress } from '@/components/ui/progress';
import { RadioGroup, RadioGroupChoice } from '@/components/ui/radio-group';
import { SelectField } from '@/components/ui/select-field';
import { Switch } from '@/components/ui/switch';
import { formatCost } from '@/lib/ai-cost';
import { __, __n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { AiMeaningSection } from '@/types/ai-settings';

/** "About 12 minutes left", "About 2 hours left", "Less than a minute left". */
function timeLeft(seconds: number): string {
    if (seconds < 60) {
        return __('Less than a minute left');
    }

    if (seconds < 5_400) {
        const minutes = Math.round(seconds / 60);

        return __n(
            'About :count minute left|About :count minutes left',
            minutes,
            {
                count: minutes.toLocaleString(),
            },
        );
    }

    const hours = Math.round(seconds / 3_600);

    return __n('About :count hour left|About :count hours left', hours, {
        count: hours.toLocaleString(),
    });
}

/**
 * Sends one of the section's buttons, asking for the password in place
 * when the confirmation window has lapsed (bootstrap/app.php answers 423),
 * then sending it again.
 */
function useSend() {
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const waiting = useRef<{ url: string; data: RequestPayload } | null>(null);

    const send = (url: string, data: RequestPayload = {}) => {
        setBusy(true);
        router.post(url, data, {
            preserveScroll: true,
            headers: { 'X-Teme-Ask-In-Place': '1' },
            onHttpException: (response) => {
                if (response.status === 423) {
                    waiting.current = { url, data };
                    setAsking(true);

                    return false;
                }
            },
            onFinish: () => setBusy(false),
        });
    };

    const password = (
        <FreshPasswordDialog
            open={asking}
            onOpenChange={setAsking}
            title={__('Confirm your password')}
            text={__(
                'Changes like this ask for your password. Teme asks again after 15 minutes.',
            )}
            confirmLabel={__('Confirm')}
            onConfirmed={() => {
                const again = waiting.current;
                waiting.current = null;

                if (again !== null) {
                    send(again.url, again.data);
                }
            }}
        />
    );

    return { send, busy, password };
}

/**
 * Settings › AI's Meaning section (issue 948), after Limits, with its state
 * beside the heading: off and ready to start, with the cost first; running,
 * with its progress and Pause; on, with what is ready. While it is on, its
 * switch offers keep or remove on the page. Where it can't be switched on,
 * every control is disabled and says why.
 */
export function MeaningPanel({ meaning }: { meaning: AiMeaningSection }) {
    const id = useId();
    const [model, setModel] = useState(meaning.model ?? '');
    const [leaving, setLeaving] = useState(false);
    const [keep, setKeep] = useState('keep');
    const { send, busy, password } = useSend();
    const blocked =
        meaning.state === 'no-extension' || meaning.state === 'no-provider';
    const chosen = meaning.models.find((option) => option.value === model);
    const progress = meaning.progress;
    // On, running or paused: there is something to switch off.
    const switchedOn =
        meaning.state === 'on' || meaning.state === 'running' || meaning.paused;

    const status =
        meaning.state === 'running'
            ? { label: __('Running'), variant: 'default' as const }
            : meaning.state === 'on'
              ? { label: __('On'), variant: 'success' as const }
              : { label: __('Off'), variant: 'secondary' as const };

    const select = (
        <Field
            htmlFor={`${id}-model`}
            label={__('Model to use')}
            help={
                meaning.state === 'running'
                    ? __(
                          'The model cannot be changed while articles are being learned.',
                      )
                    : __(
                          'The models your AI provider offers for this. Changing the model later means learning every article again.',
                      )
            }
        >
            <SelectField
                id={`${id}-model`}
                options={meaning.models.map((option) => ({
                    value: option.value,
                    label: option.label,
                }))}
                value={model}
                onValueChange={setModel}
                disabled={blocked || meaning.state === 'running'}
            />
        </Field>
    );

    const estimate = (
        <div
            className={cn('grid gap-1', blocked && 'opacity-55')}
            aria-disabled={blocked || undefined}
            data-test="meaning-estimate"
        >
            <p className="text-small text-ink-2 flex flex-wrap items-center gap-2">
                <Badge variant="outline">{__('Estimate')}</Badge>
                <span>
                    {chosen === undefined || chosen.costMicrounits === null
                        ? __(
                              'About :items articles · around :tokens tokens once with this model',
                              {
                                  items: meaning.items.toLocaleString(),
                                  tokens: (
                                      chosen?.tokens ?? meaning.tokens
                                  ).toLocaleString(),
                              },
                          )
                        : __(
                              'About :items articles · around :cost once with this model, then a few cents a month',
                              {
                                  items: meaning.items.toLocaleString(),
                                  cost: formatCost(chosen.costMicrounits),
                              },
                          )}
                </span>
            </p>
            {meaning.budgetMicrounits !== null && (
                <p className="text-small text-ink-3">
                    {__(
                        'Counted against your monthly budget of :budget, shown under Limits. The estimate comes from the number of articles to learn and the model’s price.',
                        { budget: formatCost(meaning.budgetMicrounits) },
                    )}
                </p>
            )}
        </div>
    );

    const start = (
        <div className="flex flex-wrap items-center gap-3">
            <Button
                type="button"
                data-test="meaning-start"
                disabled={blocked || model === '' || busy}
                aria-busy={busy || undefined}
                onClick={() => send(MeaningController.start.url(), { model })}
            >
                {meaning.stopped === null ? __('Start') : __('Try again')}
            </Button>
            <span className="text-small text-ink-3">
                {__('You can leave this page once it has started.')}
            </span>
        </div>
    );

    const counted = progress !== null && (
        <p className="text-small text-ink-2" data-test="meaning-done">
            {__(':done of :wanted articles', {
                done: progress.done.toLocaleString(),
                wanted: progress.wanted.toLocaleString(),
            })}
        </p>
    );

    const offSwitch = switchedOn && (
        <div className="grid gap-3" data-test="meaning-off-choice">
            <div className="flex items-center gap-2">
                <Switch
                    id={`${id}-on`}
                    checked={!leaving}
                    data-test="meaning-switch"
                    disabled={busy}
                    onCheckedChange={(checked) => setLeaving(!checked)}
                />
                <label htmlFor={`${id}-on`} className="text-body text-ink">
                    {__('On')}
                </label>
            </div>
            {leaving && (
                <div className="grid gap-3">
                    <RadioGroup
                        value={keep}
                        onValueChange={setKeep}
                        aria-label={__('When it is switched off')}
                    >
                        <RadioGroupChoice
                            id={`${id}-keep`}
                            value="keep"
                            data-test="meaning-keep"
                            label={__('Keep what Teme has learned')}
                            description={__(
                                'Switching back on is instant and free.',
                            )}
                        />
                        <RadioGroupChoice
                            id={`${id}-remove`}
                            value="remove"
                            data-test="meaning-remove"
                            label={__('Remove it')}
                            description={__n(
                                'Frees the space; starting again costs the first run again. :count article is affected.|Frees the space; starting again costs the first run again. :count articles are affected.',
                                meaning.kept,
                                { count: meaning.kept.toLocaleString() },
                            )}
                        />
                    </RadioGroup>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            type="button"
                            data-test="meaning-off-confirm"
                            variant={
                                keep === 'remove' ? 'destructive' : 'default'
                            }
                            disabled={busy}
                            aria-busy={busy || undefined}
                            onClick={() =>
                                send(MeaningController.off.url(), {
                                    keep: keep === 'keep',
                                })
                            }
                        >
                            {__('Switch off')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setLeaving(false)}
                        >
                            {__('Cancel')}
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );

    return (
        <SettingsPanel
            as="section"
            title={__('Meaning')}
            description={__(
                'Find articles that are close in meaning, for plugins that suggest links or related reading.',
            )}
            aside={
                <Badge variant={status.variant} data-test="meaning-status">
                    {status.label}
                </Badge>
            }
        >
            <div className="grid gap-4" data-test={`meaning-${meaning.state}`}>
                {meaning.state === 'no-extension' && (
                    <Notice tone="warn">
                        <p>
                            <strong className="font-medium">
                                {__(
                                    'Your database doesn’t have the pgvector extension, so this can’t be switched on yet.',
                                )}
                            </strong>{' '}
                            {__(
                                'Whoever runs your server adds it with one command, once.',
                            )}{' '}
                            <a
                                href={meaning.guideUrl}
                                target="_blank"
                                rel="noreferrer noopener"
                                className="text-ink decoration-ink-3 underline underline-offset-4 hover:decoration-current"
                            >
                                {__('Read the operators’ guide')}
                            </a>
                        </p>
                    </Notice>
                )}

                {meaning.state === 'no-provider' && (
                    <Notice tone="warn">
                        <p>
                            {__(
                                'Your AI provider doesn’t make embeddings. Add a key for OpenAI, OpenRouter, Voyage AI or Cohere to use this.',
                            )}
                        </p>
                    </Notice>
                )}

                {meaning.stopped !== null && (
                    <Notice tone="warn" data-test="meaning-stopped">
                        <p>
                            {meaning.stopped === 'unavailable'
                                ? __(
                                      'It stopped because your AI provider can’t be reached with this model. Check its key under AI services, then try again. What is done is kept.',
                                  )
                                : __(
                                      'It stopped because your AI provider answered with an error. What is done is kept. Try again when it is working.',
                                  )}
                        </p>
                    </Notice>
                )}

                <p className="text-body text-ink-2">
                    {__(
                        'Teme can learn what each published article is about, so plugins can find articles that are close in meaning. It does this by asking your AI provider for a list of numbers that stands for what an article says (these are called embeddings). The numbers are kept in your own database.',
                    )}
                </p>

                <Notice tone="info">
                    <p>
                        <strong className="font-medium">
                            {__(
                                'Only published articles that anyone can read are sent to your AI provider.',
                            )}
                        </strong>{' '}
                        {__(
                            'Drafts, private and password-protected articles are never sent in the background.',
                        )}
                    </p>
                </Notice>

                {meaning.state !== 'on' && meaning.state !== 'running' && (
                    <>
                        {select}
                        {estimate}
                        {meaning.paused && counted}
                        {start}
                    </>
                )}

                {meaning.state === 'running' && progress !== null && (
                    <div className="grid gap-3" data-test="meaning-progress">
                        <Progress
                            value={progress.done}
                            max={Math.max(progress.wanted, 1)}
                            label={__('Articles learned')}
                        />
                        {counted}
                        <p className="text-small text-ink-2 flex flex-wrap items-center gap-2">
                            {progress.secondsLeft !== null && (
                                <span>{timeLeft(progress.secondsLeft)}</span>
                            )}
                            <Badge variant="outline">{__('Estimate')}</Badge>
                            <span data-test="meaning-spent">
                                {__('So far about :cost', {
                                    cost: formatCost(progress.spendMicrounits),
                                })}
                            </span>
                        </p>
                        {progress.waiting === 'budget' && (
                            <Notice tone="warn">
                                <p>
                                    {__(
                                        'The monthly budget is reached, so it waits and carries on when it can.',
                                    )}
                                </p>
                            </Notice>
                        )}
                        {progress.waiting === 'rate-limited' && (
                            <Notice tone="info">
                                <p>
                                    {__(
                                        'Your AI provider asked for fewer requests, so it waits a little and carries on.',
                                    )}
                                </p>
                            </Notice>
                        )}
                        <p className="text-small text-ink-3">
                            {__(
                                'It carries on in the background if you leave this page.',
                            )}
                        </p>
                        {select}
                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                data-test="meaning-pause"
                                disabled={busy}
                                aria-busy={busy || undefined}
                                onClick={() =>
                                    send(MeaningController.pause.url())
                                }
                            >
                                {__('Pause')}
                            </Button>
                            <span className="text-small text-ink-3">
                                {__(
                                    'Pausing keeps what is done. Press Start again and it carries on.',
                                )}
                            </span>
                        </div>
                    </div>
                )}

                {meaning.state === 'on' && meaning.ready !== null && (
                    <div className="grid gap-2" data-test="meaning-ready">
                        <p className="text-body text-ink">
                            {__n(
                                ':count article is ready. New and changed articles are added as they are published.|:count articles are ready. New and changed articles are added as they are published.',
                                meaning.ready.items,
                                {
                                    count: meaning.ready.items.toLocaleString(),
                                },
                            )}
                        </p>
                        <dl className="text-small text-ink-2 flex flex-wrap gap-x-6 gap-y-1">
                            <div>
                                <dt className="sr-only">{__('This month')}</dt>
                                <dd>
                                    {__(':cost this month', {
                                        cost: formatCost(
                                            meaning.ready.monthSpendMicrounits,
                                        ),
                                    })}
                                </dd>
                            </div>
                            <div>
                                <dt className="sr-only">{__('Model')}</dt>
                                <dd>
                                    {__('Model: :model', {
                                        model: meaning.ready.model,
                                    })}
                                </dd>
                            </div>
                        </dl>
                    </div>
                )}

                {offSwitch}
            </div>
            {password}
        </SettingsPanel>
    );
}
