import type { FormComponentRef } from '@inertiajs/core';
import { Deferred, Head, setLayoutProps, usePoll } from '@inertiajs/react';
import { Form } from '@/components/form';
import { useEffect, useRef, useState } from 'react';
import ImportRunController from '@/actions/App/Http/Admin/Tools/Import/ImportRunController';
import { ChoicesForm } from '@/components/import/choices-form';
import { ConnectForm } from '@/components/import/connect-form';
import { FilePlan } from '@/components/import/file-plan';
import { ImportSteps } from '@/components/import/import-steps';
import { stillThere } from '@/components/import/category-choice';
import { KindList } from '@/components/import/kind-list';
import { OtherHostsForm } from '@/components/import/other-hosts-form';
import {
    TimelineBlocks,
    TimelineFigures,
    WholeImport,
} from '@/components/import/import-timeline';
import { PicturePass } from '@/components/import/picture-pass';
import { RunReport } from '@/components/import/run-report';
import { ImportedBlockConversions } from '@/components/plugins/imported-block-conversions';
import {
    AnalysisSkeleton,
    SiteAnalysis,
} from '@/components/import/site-analysis';
import { UploadForm } from '@/components/import/upload-form';
import { UploadsCopyPanel } from '@/components/import/uploads-copy-panel';
import { ListPage } from '@/components/patterns/list-page';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';
import { dayInZone, formatInZone } from '@/lib/zoned-time';
import { index } from '@/routes/tools';
import {
    index as importerIndex,
    show as importerShow,
} from '@/routes/tools/importer';
import type {
    ImportPlan,
    ImportResume,
    ImportShowPage,
    ImportSite,
} from '@/types/import';

/**
 * POSTs carry-on or catch-up once after the password confirmation,
 * as Start does with resumeStart — GET never starts them.
 */
function ResumeAction({
    siteId,
    resume,
}: {
    siteId: string;
    resume: ImportResume | null;
}) {
    const formRef = useRef<FormComponentRef>(null);

    useEffect(() => {
        if (resume !== null) {
            formRef.current?.submit();
        }
    }, [resume]);

    if (resume === null) {
        return null;
    }

    const form =
        resume.action === 'carry-on' && resume.run !== null
            ? ImportRunController.carryOn.form({ run: resume.run })
            : resume.action === 'catch-up'
              ? ImportRunController.catchUp.form({ source: siteId })
              : null;

    if (form === null) {
        return null;
    }

    return (
        <Form ref={formRef} {...form} className="hidden">
            {null}
        </Form>
    );
}

/** The plan step, once its deferred data has arrived: the analysis, then the choices. */
function Plan({
    siteId,
    plan,
    siteTimezone,
    listedHosts,
}: {
    siteId: string;
    plan: ImportPlan | null | undefined;
    siteTimezone: string;
    listedHosts: string[];
}) {
    if (plan == null) {
        return <AnalysisSkeleton />;
    }

    return (
        <ReadyPlan
            siteId={siteId}
            plan={plan}
            siteTimezone={siteTimezone}
            listedHosts={listedHosts}
        />
    );
}

/** The plan with its analysis: What comes across holds the ticks Your choices sends (issue 656). */
function ReadyPlan({
    siteId,
    plan,
    siteTimezone,
    listedHosts,
}: {
    siteId: string;
    plan: ImportPlan;
    siteTimezone: string;
    listedHosts: string[];
}) {
    const [left, setLeft] = useState<string[]>(
        plan.remembered?.left ?? plan.form?.left ?? [],
    );
    const [ticked, setTicked] = useState<string[] | null>(
        stillThere(
            plan.categoryList,
            plan.remembered === null
                ? plan.chosenCategories
                : (plan.remembered.categories ?? null),
        ),
    );
    const [draftsLeft, setDraftsLeft] = useState(false);

    return (
        <>
            <OtherHostsForm
                siteId={siteId}
                listed={listedHosts}
                suggested={plan.suggestedHosts}
                remembered={plan.rememberedHosts}
            />

            <SiteAnalysis
                siteId={siteId}
                plan={plan}
                siteTimezone={siteTimezone}
                draftsLeft={draftsLeft}
                kinds={
                    plan.form === null ? undefined : (
                        <KindList
                            kinds={plan.form.kinds}
                            left={left}
                            selectable
                            inputs={false}
                            categories={plan.categoryList}
                            chosen={ticked}
                            onChosenChange={setTicked}
                            onLeftChange={setLeft}
                        />
                    )
                }
            />

            {plan.form !== null && (
                <Panel aria-labelledby="import-choices">
                    <PanelHeader>
                        <h2
                            id="import-choices"
                            className="text-lead font-semibold"
                        >
                            {__('Your choices')}
                        </h2>
                    </PanelHeader>
                    <PanelBody>
                        <div className="grid max-w-(--form-max) gap-6">
                            <p className="text-body text-ink-2">
                                {__(
                                    'Teme uses these for this import and for each catch-up after it.',
                                )}
                            </p>
                            <ChoicesForm
                                onDraftsLeft={setDraftsLeft}
                                siteId={siteId}
                                form={plan.form}
                                remembered={plan.remembered}
                                left={left}
                                chosen={left.includes('posts') ? null : ticked}
                                resume={plan.resumeStart}
                            />
                        </div>
                    </PanelBody>
                </Panel>
            )}
        </>
    );
}

/** A size in megabytes, to one place. */
function megabytes(bytes: number): string {
    return (bytes / (1024 * 1024)).toLocaleString(undefined, {
        maximumFractionDigits: 1,
    });
}

/** The plan of a site read from its export file, with another file's upload when asked for. */
function FileSitePlan({
    site,
    plan,
    maxFileMb,
}: {
    site: ImportSite;
    plan: ImportPlan | null | undefined;
    maxFileMb: number;
}) {
    const [another, setAnother] = useState(false);

    if (plan == null) {
        return <AnalysisSkeleton />;
    }

    return (
        <>
            <FilePlan
                site={site}
                plan={plan}
                onAnotherFile={() => setAnother((open) => !open)}
            />
            {another && <UploadForm maxFileMb={maxFileMb} />}
        </>
    );
}

/** The line under a site's name: its export file, or its live connection. */
function describe(
    site: ImportSite,
    step: ImportShowPage['step'],
    run: ImportShowPage['run'],
    siteTimezone: string,
): string {
    if (step === 'plan' && site.file !== null) {
        const file = site.file;

        return file.madeAt === null
            ? __('Export file :name, :size MB, uploaded :date.', {
                  name: file.name,
                  size: megabytes(file.sizeBytes),
                  date: dayInZone(file.uploadedAt, siteTimezone),
              })
            : __(
                  'Export file :name, :size MB, made in WordPress on :made and uploaded :uploaded.',
                  {
                      name: file.name,
                      size: megabytes(file.sizeBytes),
                      made: dayInZone(file.madeAt, siteTimezone),
                      uploaded: dayInZone(file.uploadedAt, siteTimezone),
                  },
              );
    }

    if (run?.file != null) {
        return __('Export file :name, :size MB, uploaded :date.', {
            name: run.file.name,
            size: megabytes(run.file.sizeBytes),
            date: dayInZone(run.file.uploadedAt, siteTimezone),
        });
    }

    if (site.forgotten) {
        return __('Teme has forgotten this site’s application password.');
    }

    return site.connectedAt === null
        ? ''
        : __('Connected as :name on :date. Teme Companion :version.', {
              name: site.userName ?? '',
              date: formatInZone(site.connectedAt, siteTimezone),
              version: site.pluginVersion ?? '',
          });
}

/** The run’s state as a pill beside the Connected as… line (issue 699). */
function runPill(
    run: NonNullable<ImportShowPage['run']>,
    job: ImportShowPage['job'],
) {
    const pictures = run.picturePass;

    if (pictures?.state === 'running') {
        return <StatusPill tone="info">{__('Running')}</StatusPill>;
    }

    if (pictures?.state === 'stopped') {
        return <StatusPill tone="warn">{__('Stopped')}</StatusPill>;
    }

    if (pictures?.state === null) {
        return <StatusPill tone="neutral">{__('Pictures pending')}</StatusPill>;
    }

    if (pictures !== null && pictures.waiting > 0 && run.state === 'finished') {
        return <StatusPill tone="warn">{__('Pictures left')}</StatusPill>;
    }

    const waiting =
        run.state === 'running' && job !== null && job.state === 'waiting';

    if (run.state === 'finished') {
        return <StatusPill tone="ok">{__('Finished')}</StatusPill>;
    }

    if (waiting) {
        return <StatusPill tone="neutral">{__('Waiting')}</StatusPill>;
    }

    if (run.state === 'running') {
        return <StatusPill tone="info">{__('Running')}</StatusPill>;
    }

    return <StatusPill tone="warn">{__('Stopped')}</StatusPill>;
}

/** A site's page (I-227): its five steps, and the section for the one it stands at. */
export default function ImportShow({
    site,
    step,
    run,
    job,
    plan,
    latest,
    report,
    timeline,
    downloads,
    resume,
    rememberedHosts,
    siteTimezone,
    maxFileMb,
    uploadsCopy,
    maxUploadsMb,
    importedBlocks = [],
}: ImportShowPage) {
    const { start, stop } = usePoll(
        3000,
        {
            only: [
                'step',
                'run',
                'job',
                'latest',
                'runs',
                'report',
                'timeline',
                'downloads',
            ],
        },
        { autoStart: false },
    );
    const pictures = run?.picturePass ?? null;
    const activePictures =
        pictures?.state === 'running' || pictures?.state === 'stopped';
    const running = run?.state === 'running' || pictures?.state === 'running';
    const finished =
        (run?.state === 'finished' &&
            (pictures === null ||
                (pictures.state === 'finished' && pictures.waiting === 0))) ||
        (run === null && step === 'report');
    useEffect(() => {
        if (running) {
            start();
        } else {
            stop();
        }
    }, [running, start, stop]);

    setLayoutProps({
        breadcrumbs: [
            { title: __('Tools'), href: index() },
            { title: __('Import'), href: importerIndex() },
            { title: site.host, href: importerShow(site.id) },
        ],
    });

    const descriptionText = describe(site, step, run, siteTimezone);
    const description =
        run !== null && descriptionText !== '' ? (
            <span className="flex flex-wrap items-center gap-2">
                <span>{descriptionText}</span>
                {runPill(run, job)}
            </span>
        ) : (
            descriptionText
        );
    // A site read from its export file, or an import of one: Upload comes first.
    const fromFile =
        step === 'plan'
            ? site.file !== null
            : run?.file != null || !site.connected;
    return (
        <>
            <Head title={__('Import :host', { host: site.host })} />

            <ListPage title={site.host} description={description}>
                <ResumeAction siteId={site.id} resume={resume} />
                <ImportSteps
                    step={activePictures ? 'import' : step}
                    choosing={
                        plan != null &&
                        (plan.form !== null || plan.fileForm !== null)
                    }
                    file={fromFile}
                />

                {step === 'connect' && (
                    <ConnectForm
                        address={site.address}
                        userName={site.userName}
                    />
                )}

                {!site.forgotten && step === 'report' && (
                    // Afresh from what is saved, after each save (issue 1684).
                    <OtherHostsForm
                        key={site.otherHosts.join(' ')}
                        siteId={site.id}
                        listed={site.otherHosts}
                        suggested={site.suggestedHosts}
                        remembered={rememberedHosts}
                    />
                )}

                {step === 'plan' && site.file !== null && (
                    <Deferred data="plan" fallback={<AnalysisSkeleton />}>
                        <FileSitePlan
                            site={site}
                            plan={plan}
                            maxFileMb={maxFileMb}
                        />
                    </Deferred>
                )}

                {step === 'plan' && site.file === null && (
                    <Deferred data="plan" fallback={<AnalysisSkeleton />}>
                        <Plan
                            siteId={site.id}
                            plan={plan}
                            siteTimezone={siteTimezone}
                            listedHosts={site.otherHosts}
                        />
                    </Deferred>
                )}

                {!site.forgotten && (step === 'plan' || step === 'report') && (
                    <UploadsCopyPanel
                        siteId={site.id}
                        copy={uploadsCopy}
                        maxUploadsMb={maxUploadsMb}
                        planning={step === 'plan'}
                    />
                )}

                {step !== 'plan' && run !== null && (
                    <>
                        {timeline !== null && (
                            <TimelineFigures
                                timeline={timeline}
                                finished={finished}
                            />
                        )}
                        {timeline !== null && (
                            <TimelineBlocks
                                timeline={timeline}
                                latest={latest}
                            />
                        )}
                        {latest &&
                            run.state === 'finished' &&
                            !finished &&
                            !activePictures &&
                            pictures !== null && (
                                <PicturePass
                                    run={run}
                                    pass={pictures}
                                    headingId="import-picture-summary-heading"
                                />
                            )}
                        {timeline !== null && (
                            <WholeImport timeline={timeline} />
                        )}
                        {importedBlocks.length > 0 && (
                            <Panel>
                                <PanelBody>
                                    <ImportedBlockConversions
                                        rows={importedBlocks}
                                    />
                                </PanelBody>
                            </Panel>
                        )}
                        {report !== null && (
                            <RunReport
                                site={site}
                                run={run}
                                report={report}
                                downloads={downloads}
                                latest={latest}
                                siteTimezone={siteTimezone}
                                maxFileMb={maxFileMb}
                            />
                        )}
                    </>
                )}
            </ListPage>
        </>
    );
}
