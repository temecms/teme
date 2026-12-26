import { router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import MediaCopiesController from '@/actions/App/Http/Admin/Media/MediaCopiesController';
import {
    SettingsPanel,
    SettingsPanelBody,
} from '@/components/fields/settings-panel';
import { FreshPasswordDialog } from '@/components/patterns/fresh-password';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { __ } from '@/lib/i18n';
import type { SettingsGroupPage } from '@/types';

/**
 * Settings › Uploads and images's Regenerate copies: clear every image's copies and have them made again as
 * they are asked for. While a run goes it shows how far it is, with Stop; a stopped one has
 * Carry on. Starting asks for the password, since it throws away every copy.
 */
export function RegenerateCopies({
    copies,
}: {
    copies: NonNullable<SettingsGroupPage['mediaCopies']>;
}) {
    const [asking, setAsking] = useState(false);
    const run = copies.run;
    const running = run?.state === 'running';

    const { start, stop } = usePoll(
        3000,
        { only: ['mediaCopies'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (running) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [running, start, stop]);

    const post = (action: { url: string }) =>
        router.post(action.url, {}, { preserveScroll: true });

    return (
        <SettingsPanel
            as="section"
            title={__('Regenerate copies')}
            description={__(
                'Clears the smaller copies of every image and makes them again, in the format chosen above, as they are asked for. The originals are never changed.',
            )}
        >
            <SettingsPanelBody>
                <div className="grid gap-3" data-test="regenerate-copies">
                    {run !== null && run.state !== 'finished' && (
                        <div className="grid gap-2">
                            <p
                                className="text-small text-ink-2"
                                data-test="regenerate-copies-line"
                            >
                                {run.state === 'running'
                                    ? __(
                                          'Regenerating copies · :done of :total',
                                          {
                                              done: run.done.toLocaleString(),
                                              total: run.total.toLocaleString(),
                                          },
                                      )
                                    : __('Stopped · :done of :total', {
                                          done: run.done.toLocaleString(),
                                          total: run.total.toLocaleString(),
                                      })}
                            </p>
                            <Progress
                                value={run.done}
                                max={run.total}
                                label={__('Regenerating copies')}
                            />
                        </div>
                    )}

                    {run !== null && run.state === 'finished' && (
                        <p
                            className="text-small text-ink-2"
                            data-test="regenerate-copies-line"
                        >
                            {__('Regenerated copies of :total images.', {
                                total: run.total.toLocaleString(),
                            })}
                        </p>
                    )}

                    {copies.canChange && (
                        <div className="flex flex-wrap gap-2">
                            {running && (
                                <Button
                                    type="button"
                                    variant="neutral"
                                    onClick={() =>
                                        post(MediaCopiesController.stop())
                                    }
                                    data-test="regenerate-copies-stop"
                                >
                                    {__('Stop')}
                                </Button>
                            )}
                            {run?.state === 'stopped' && (
                                <Button
                                    type="button"
                                    onClick={() =>
                                        post(MediaCopiesController.resume())
                                    }
                                    data-test="regenerate-copies-resume"
                                >
                                    {__('Carry on')}
                                </Button>
                            )}
                            {!running && (
                                <Button
                                    type="button"
                                    variant="neutral"
                                    onClick={() => setAsking(true)}
                                    data-test="regenerate-copies-start"
                                >
                                    {run?.state === 'stopped'
                                        ? __('Start again')
                                        : __('Regenerate copies')}
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                <FreshPasswordDialog
                    open={asking}
                    onOpenChange={setAsking}
                    title={__('Regenerate copies')}
                    text={__(
                        'This clears every image’s copies and makes them again. Confirm your password to start.',
                    )}
                    onConfirmed={() => post(MediaCopiesController.regenerate())}
                />
            </SettingsPanelBody>
        </SettingsPanel>
    );
}
