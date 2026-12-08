import { Form, Link } from '@inertiajs/react';
import ImportRunController from '@/actions/App/Http/Admin/Tools/Import/ImportRunController';
import { Button } from '@/components/ui/button';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { Progress } from '@/components/ui/progress';
import { StatusPill } from '@/components/ui/status-pill';
import { __, __n } from '@/lib/i18n';
import type { ImportRunView } from '@/types/import';

/** The active picture pass, at the top of the import page while it runs or waits to carry on. */
export function PictureProgress({
    pass,
}: {
    pass: NonNullable<ImportRunView['picturePass']>;
}) {
    if (
        pass.id === null ||
        (pass.state !== 'running' && pass.state !== 'stopped')
    ) {
        return null;
    }

    const running = pass.state === 'running';

    return (
        <Panel
            data-test="picture-progress"
            aria-labelledby="picture-progress-heading"
        >
            <PanelHeader className="flex items-center justify-between gap-3">
                <h2
                    id="picture-progress-heading"
                    className="text-body font-semibold"
                >
                    {__('Pictures')}
                </h2>
                <StatusPill tone={running ? 'info' : 'warn'}>
                    {running ? __('Running') : __('Stopped')}
                </StatusPill>
            </PanelHeader>
            <PanelBody className="text-body gap-5">
                <div className="grid gap-2" role="status">
                    <p className="tabular-nums">
                        {pass.total === null
                            ? __n(
                                  ':count file brought.|:count files brought.',
                                  pass.files,
                                  { count: pass.files.toLocaleString() },
                              )
                            : __(':count of :total files brought.', {
                                  count: pass.files.toLocaleString(),
                                  total: pass.total.toLocaleString(),
                              })}
                    </p>
                    {pass.total !== null && pass.total > 0 && (
                        <Progress
                            value={Math.min(
                                100,
                                Math.round((pass.files / pass.total) * 100),
                            )}
                            tone={running ? 'accent' : 'quiet'}
                            label={__('Progress of the pictures')}
                        />
                    )}
                    <p className="text-ink-2">
                        {__n(
                            ':count post still shows pictures from the old site.|:count posts still show pictures from the old site.',
                            pass.waiting,
                            { count: pass.waiting.toLocaleString() },
                        )}
                    </p>
                </div>
                <Form
                    {...(running
                        ? ImportRunController.stop.form({ run: pass.id })
                        : ImportRunController.carryOn.form({ run: pass.id }))}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant={running ? 'outline' : 'primary'}
                            data-test={
                                running ? 'picture-stop' : 'picture-carry-on'
                            }
                            disabled={processing}
                        >
                            {running ? __('Stop the pictures') : __('Carry on')}
                        </Button>
                    )}
                </Form>
            </PanelBody>
        </Panel>
    );
}

/**
 * The picture pass under an import that brought the articles first:
 * how it stands, the files it brought and the posts that still show
 * pictures from the old site, with Bring the pictures again while some do.
 */
export function PicturePass({
    run,
    pass,
    headingId = 'import-pictures-heading',
}: {
    run: ImportRunView;
    pass: NonNullable<ImportRunView['picturePass']>;
    headingId?: string;
}) {
    const tone =
        pass.state === 'running'
            ? 'info'
            : pass.state === 'finished' && pass.waiting === 0
              ? 'ok'
              : 'warn';

    return (
        <section
            aria-labelledby={headingId}
            data-test="import-picture-pass"
            className="bg-surface-2 grid gap-2 rounded-lg p-3"
        >
            <div className="flex flex-wrap items-center gap-3">
                <h3 id={headingId} className="text-body font-semibold">
                    {__('Pictures')}
                </h3>
                <StatusPill tone={tone}>
                    {pass.state === 'finished' && pass.waiting > 0
                        ? __('Pictures left')
                        : (pass.stateLabel ?? __('Not started'))}
                </StatusPill>
                {pass.href !== null && (
                    <Link href={pass.href} className="text-small underline">
                        {__('Show the picture pass')}
                    </Link>
                )}
            </div>
            <p className="text-small text-ink-2">
                {__n(':count file brought.|:count files brought.', pass.files, {
                    count: pass.files.toLocaleString(),
                })}{' '}
                {pass.waiting === 0
                    ? __('Every post shows its pictures from Teme.')
                    : __n(
                          ':count post still shows pictures from the old site.|:count posts still show pictures from the old site.',
                          pass.waiting,
                          { count: pass.waiting.toLocaleString() },
                      )}
            </p>
            {pass.again && (
                <Form
                    {...ImportRunController.pictures.form({ run: run.id })}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            disabled={processing}
                        >
                            {__('Bring the pictures again')}
                        </Button>
                    )}
                </Form>
            )}
        </section>
    );
}
