import type { RequestPayload } from '@inertiajs/core';
import {
    Deferred,
    Head,
    Link,
    router,
    setLayoutProps,
    usePage,
} from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { CSSProperties, FormEvent } from 'react';
import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import {
    CodeApprovalsProvider,
    useCodeDecision,
    waitingIn,
} from '@/components/fields/code-approval';
import {
    FieldCell,
    FieldRows,
    PluginFormContext,
    WithPreview,
} from '@/components/fields/field-layout';
import { FreshPasswordDialog } from '@/components/patterns/fresh-password';
import { FormPanel } from '@/components/patterns/form-page';
import { PluginAreaPage } from '@/components/patterns/plugin-area-page';
import { SaveBar } from '@/components/patterns/save-bar';
import { SectionTabs } from '@/components/patterns/section-tabs';
import { AreaChart } from '@/components/plugins/area/area-chart';
import { AreaFigures } from '@/components/plugins/area/area-figures';
import { AreaFieldInput } from '@/components/plugins/area/area-form';
import {
    PeriodMenu,
    usePeriodChange,
} from '@/components/plugins/area/period-menu';
import { HostNotice } from '@/components/plugins/area/host-notice';
import { RecordActions } from '@/components/plugins/area/record-actions';
import { RecordView } from '@/components/plugins/area/record-view';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { ErrorState } from '@/components/ui/error-state';
import { Notice } from '@/components/ui/notice';
import { Panel } from '@/components/ui/panel';
import { Skeleton } from '@/components/ui/skeleton';
import { StatusPill } from '@/components/ui/status-pill';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { __ } from '@/lib/i18n';
import { areaPages, useAreaTrail } from '@/lib/plugin-area';
import { visibleKeys } from '@/lib/visible-when';
import type {
    AreaChartData,
    AreaFiguresData,
    PluginRecordPageProps,
} from '@/types/plugin-area';

/** The form, and the narrower sections beside it. */
const SIDE_COLUMNS = {
    '--side-cols': 'minmax(0, 1fr) 20rem',
} as CSSProperties;

/**
 * A record's Statistics tab (issue 892): the period menu and its status
 * line, then the record's own figures and chart, each loading on its own
 * and showing one line in place of a block that couldn't be read.
 */
function RecordStatistics(props: PluginRecordPageProps) {
    const { plugin, record, id, statistics, period } = props;
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const blocks = statistics ?? [];
    const only = blocks.map((block) => `block_${block.id}`);
    const change = usePeriodChange({
        url: PluginAreaController.edit.url({
            code: plugin.code,
            record: record.id,
            id: id ?? '',
        }),
        query: { tab: 'statistics' },
        only,
    });

    // The blocks are read only once this tab opens (issue 892): fetch them the first time it does.
    // A page opened on this tab has them deferred, and Inertia fetches those itself, so asking again would read them twice.
    const unread =
        props.tab !== 'statistics' &&
        only.length > 0 &&
        props[only[0] as `block_${string}`] === undefined;

    useEffect(() => {
        if (unread) {
            router.reload({ only });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [unread]);

    if (period === null || period === undefined) {
        return null;
    }

    return (
        <div className="grid gap-4" data-test="record-statistics">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <p
                    className="text-small text-ink-3"
                    role="status"
                    data-test="area-period-range"
                >
                    {change.loading
                        ? __('Loading the new period…')
                        : [period.range, period.compare]
                              .filter(Boolean)
                              .join(' ')}
                </p>
                <PeriodMenu
                    period={period}
                    refused={errors.period ?? null}
                    onChoose={change.choose}
                    onCompare={change.compare}
                />
            </div>
            {blocks.map((block) => {
                const key = `block_${block.id}` as const;
                const skeleton = (
                    <Skeleton
                        data-test="area-skeleton"
                        className={
                            block.type === 'chart'
                                ? 'h-80 rounded-lg'
                                : 'h-22 rounded-lg'
                        }
                    />
                );

                if (change.loading) {
                    return <div key={block.id}>{skeleton}</div>;
                }

                return (
                    <Deferred key={block.id} data={key} fallback={skeleton}>
                        {() => {
                            const data = props[key] as
                                | (AreaFiguresData & AreaChartData)
                                | null
                                | undefined;

                            if (data === null || data === undefined) {
                                return null;
                            }

                            if (data.failed !== null) {
                                return (
                                    <Panel data-test="area-block-failed">
                                        <ErrorState
                                            message={data.failed}
                                            onRetry={() =>
                                                router.reload({ only: [key] })
                                            }
                                            className="pt-5"
                                        />
                                    </Panel>
                                );
                            }

                            return block.type === 'figures' ? (
                                <AreaFigures
                                    data={data}
                                    label={record.label}
                                    empty={block.empty}
                                />
                            ) : (
                                <AreaChart
                                    block={block}
                                    data={data}
                                    period={period}
                                />
                            );
                        }}
                    </Deferred>
                );
            })}
        </div>
    );
}

/**
 * A record's form in a plugin's area (docs/plans/plugin-sockets-2.md, A9):
 * the area header with the plugin's icon and mark, status and meta when the
 * plugin supplies them, All … and Delete in the header, its sections as
 * panels, and the one save bar. The top bar names the area and the record
 * (design system 4.31).
 */
export default function PluginRecord(props: PluginRecordPageProps) {
    const {
        plugin,
        back,
        area,
        record,
        id,
        title,
        sections,
        failed,
        deletable,
        header,
    } = props;
    const page = usePage();
    const trail = useAreaTrail(props);
    const errors = (page.props.errors ?? {}) as Record<string, string>;
    const [values, setValues] = useState<Record<string, unknown>>(props.values);
    const [processing, setProcessing] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [asking, setAsking] = useState(false);
    // Details and Statistics (issue 892): only a saved record whose kind declares statistics has them.
    const hasStatistics =
        id !== null &&
        props.statistics !== null &&
        props.statistics !== undefined &&
        props.statistics.length > 0;
    const [tab, setTab] = useState<'details' | 'statistics'>(
        hasStatistics && props.tab === 'statistics' ? 'statistics' : 'details',
    );
    const onDetails = !hasStatistics || tab === 'details';
    const dirty = useMemo(
        () => JSON.stringify(values) !== JSON.stringify(props.values),
        [values, props.values],
    );
    const fields = sections.flatMap((section) => section.fields);
    const shown = visibleKeys(fields, values);
    const heading =
        id === null
            ? __('New :item', { item: record.label.toLowerCase() })
            : title !== ''
              ? title
              : record.label;
    // The tab names a saved record with its kind, as the editor's does.
    const tabHeading =
        id !== null && title !== '' && !props.readOnly
            ? __('Edit: :title', { title })
            : heading;
    const visibleSections = sections.filter((section) =>
        section.fields.some((field) => shown.has(field.key)),
    );

    const approval = useCodeDecision(plugin.code);
    const approvals = {
        waiting: props.scripts.waiting,
        decide: props.scripts.approver ? approval.decide : undefined,
        busy: approval.busy,
        websites: {
            plugin: plugin.code,
            approver: props.scripts.approver,
            ...props.scripts.websites,
        },
    };
    const waits = waitingIn(approvals);
    const me = page.props.auth.user?.name;
    const others = waits.people.filter((name) => name !== me);

    const dataLine =
        header !== null &&
        header !== undefined &&
        (header.status !== null || header.meta.length > 0) ? (
            <span
                className="text-small text-ink-3 inline-flex flex-wrap items-center gap-x-2 gap-y-1"
                data-test="record-header-meta"
            >
                {header.status !== null && (
                    <StatusPill tone={header.tone}>{header.status}</StatusPill>
                )}
                {header.meta.map((line, index) => (
                    <span key={`${index}-${line}`}>
                        {(header.status !== null || index > 0) && (
                            <span aria-hidden="true"> · </span>
                        )}
                        {line}
                    </span>
                ))}
            </span>
        ) : undefined;

    setLayoutProps({
        breadcrumbs: [...trail, { title: heading, href: page.url }],
    });

    const save = () => {
        // A hidden field's value is never sent (A2): it keeps what is stored.
        const sent = Object.fromEntries(
            Object.entries(values).filter(([key]) => shown.has(key)),
        );

        router.post(
            PluginAreaController.save.url({
                code: plugin.code,
                record: record.id,
                id: id ?? undefined,
            }),
            { values: sent } as RequestPayload,
            {
                preserveScroll: true,
                // Saving a new script asks for the password in place, and keeps what was typed (issue 1877).
                headers: { 'X-Teme-Ask-In-Place': '1' },
                onHttpException: (response) => {
                    if (response.status === 423) {
                        setAsking(true);

                        return false;
                    }
                },
                onStart: () => setProcessing(true),
                // The form is what was saved now: left as it was sent, a key just made would be made again (issue 1461).
                onSuccess: (saved) =>
                    setValues(
                        (saved.props as unknown as PluginRecordPageProps)
                            .values ?? {},
                    ),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        save();
    };

    // What a button beside a field, or a preview, is told: a secret only when a new one is typed.
    const told = (secrets: boolean): Record<string, unknown> =>
        Object.fromEntries(
            fields.flatMap((field): [string, unknown][] => {
                if (field.type !== 'secret') {
                    return [[field.key, values[field.key] ?? null]];
                }

                const typed = values[field.key] as {
                    action?: string;
                    value?: string;
                } | null;

                return secrets &&
                    typed?.action === 'set' &&
                    (typed.value ?? '') !== ''
                    ? [[field.key, typed.value]]
                    : [];
            }),
        );
    const form = {
        code: plugin.code,
        form: record.id,
        read: () => told(true),
    };
    const beside = visibleSections.filter((section) => section.side);

    const drawSection = (section: (typeof sections)[number]) => (
        <div
            key={section.id}
            id={`record-section-${section.id}`}
            tabIndex={-1}
            className="scroll-mt-16 [&+&]:mt-4"
        >
            <FormPanel
                title={
                    sections.length > 1 || section.label !== ''
                        ? section.label
                        : undefined
                }
                description={
                    section.description !== '' ? section.description : undefined
                }
            >
                <WithPreview
                    preview={section.preview}
                    values={section.preview === null ? {} : told(false)}
                >
                    <FieldRows fields={section.fields}>
                        {section.fields
                            .filter((field) => shown.has(field.key))
                            .map((field) => (
                                <FieldCell
                                    key={field.key}
                                    layout={field.layout}
                                >
                                    <AreaFieldInput
                                        field={field}
                                        value={values[field.key]}
                                        onChange={(next) =>
                                            setValues((now) => ({
                                                ...now,
                                                [field.key]: next,
                                            }))
                                        }
                                        errors={errors}
                                        path={`values.${field.key}`}
                                    />
                                    <HostNotice
                                        plugin={plugin}
                                        waiting={props.hosts.waiting[field.key]}
                                        manager={props.hosts.manager}
                                    />
                                </FieldCell>
                            ))}
                    </FieldRows>
                </WithPreview>
            </FormPanel>
        </div>
    );

    const remove = () =>
        router.post(
            PluginAreaController.act.url({
                code: plugin.code,
                record: record.id,
            }),
            { action: 'delete', ids: [id], confirmed: true, leave: true },
            { onFinish: () => setDeleting(false) },
        );

    return (
        <PluginAreaPage
            plugin={{ name: plugin.name, icon: plugin.icon }}
            title={heading}
            areaLabel={plugin.name}
            navigation={area.navigation}
            pages={
                area.navigation !== 'tabs'
                    ? areaPages(plugin, props.tabs, props.counts)
                    : undefined
            }
            description={dataLine}
            actions={
                <div className="flex flex-wrap gap-2 max-sm:w-full">
                    <Button asChild variant="ghost">
                        <Link href={back} data-test="record-all">
                            <ArrowLeft aria-hidden="true" />
                            {__('All :plural', {
                                plural: record.plural.toLowerCase(),
                            })}
                        </Link>
                    </Button>
                    {id !== null && props.adds && (
                        <Button asChild variant="neutral">
                            <Link
                                href={PluginAreaController.create.url({
                                    code: plugin.code,
                                    record: record.id,
                                })}
                                data-test="record-add"
                            >
                                <Plus aria-hidden="true" />
                                {__('Add :item', {
                                    item: record.label.toLowerCase(),
                                })}
                            </Link>
                        </Button>
                    )}
                    {id !== null && (
                        <RecordActions
                            code={plugin.code}
                            record={record.id}
                            id={id}
                            title={heading}
                            actions={props.actions}
                        />
                    )}
                    {props.editor !== null && (
                        <Button asChild variant="neutral">
                            <Link
                                href={props.editor}
                                data-test="record-open-editor"
                            >
                                {__('Open in the editor')}
                            </Link>
                        </Button>
                    )}
                    {id !== null && deletable && (
                        <Button
                            type="button"
                            variant="danger-quiet"
                            data-test="record-delete"
                            onClick={() => setDeleting(true)}
                        >
                            {__('Delete :item', {
                                item: record.label.toLowerCase(),
                            })}
                        </Button>
                    )}
                </div>
            }
        >
            <Head title={`${tabHeading} · ${plugin.name}`} />
            {hasStatistics && (
                <Tabs
                    value={tab}
                    onValueChange={(next) =>
                        setTab(next === 'statistics' ? 'statistics' : 'details')
                    }
                    className="mb-4"
                >
                    <TabsList
                        variant="underline"
                        aria-label={__(':item tabs', {
                            item: record.label,
                        })}
                        data-test="record-tabs"
                    >
                        <TabsTrigger
                            value="details"
                            data-test="record-tab-details"
                        >
                            {__('Details')}
                        </TabsTrigger>
                        <TabsTrigger
                            value="statistics"
                            data-test="record-tab-statistics"
                        >
                            {__('Statistics')}
                        </TabsTrigger>
                    </TabsList>
                </Tabs>
            )}
            {!onDetails && <RecordStatistics {...props} />}
            {onDetails && !props.readOnly && sections.length > 3 && (
                <SectionTabs
                    label={__('Sections of this form')}
                    sections={sections.map((section) => ({
                        id: `record-section-${section.id}`,
                        label: section.label,
                    }))}
                />
            )}
            {approval.password}
            <FreshPasswordDialog
                open={asking}
                onOpenChange={setAsking}
                title={__('Confirm your password')}
                text={__(
                    'Putting a script on the site’s pages asks for your password. What you typed stays here.',
                )}
                confirmLabel={__('Save')}
                onConfirmed={save}
            />
            {waits.scripts.length + waits.websites.length > 0 && (
                <Notice
                    tone="warn"
                    className="mb-4"
                    data-test="record-scripts-waiting"
                    title={
                        !props.scripts.approver
                            ? __('Saved, and waiting for approval')
                            : others.length === 1
                              ? __(':name’s code waits for you', {
                                    name: others[0],
                                })
                              : __('Code here waits for you')
                    }
                    action={
                        props.scripts.approver ? (
                            <Button
                                type="button"
                                size="sm"
                                disabled={approval.busy}
                                data-test="record-approve"
                                onClick={() =>
                                    approval.decide(
                                        true,
                                        waits.scripts,
                                        waits.websites,
                                    )
                                }
                            >
                                {__('Approve')}
                            </Button>
                        ) : undefined
                    }
                >
                    {props.scripts.approver
                        ? __(
                              'It’s blocked until you approve it. What it holds stands under its code.',
                          )
                        : __(
                              'It’s blocked until someone who can change the site’s code approves it. They have been told.',
                          )}
                </Notice>
            )}
            {props.readOnly && onDetails && (
                <RecordView
                    sections={visibleSections}
                    shown={shown}
                    values={values}
                    failed={failed}
                />
            )}
            {!props.readOnly && (
                <CodeApprovalsProvider value={approvals}>
                    {/* Kept while Statistics shows, so what was typed stays and the Save bar still knows it. */}
                    <form
                        onSubmit={submit}
                        noValidate
                        data-test="record-form"
                        hidden={!onDetails}
                    >
                        {(failed !== null || errors.record !== undefined) && (
                            <Notice
                                tone="danger"
                                className="mb-4"
                                data-test="record-refused"
                            >
                                {errors.record ?? failed}
                            </Notice>
                        )}
                        <PluginFormContext value={form}>
                            {beside.length === 0 ? (
                                visibleSections.map(drawSection)
                            ) : (
                                <div
                                    className="grid items-start gap-4 lg:grid-cols-(--side-cols)"
                                    style={SIDE_COLUMNS}
                                    data-test="record-columns"
                                >
                                    <div className="min-w-0">
                                        {visibleSections
                                            .filter((section) => !section.side)
                                            .map(drawSection)}
                                    </div>
                                    <div className="min-w-0">
                                        {beside.map(drawSection)}
                                    </div>
                                </div>
                            )}
                        </PluginFormContext>
                        <SaveBar
                            dirty={dirty}
                            processing={processing}
                            onDiscard={() => setValues(props.values)}
                            what={heading}
                        />
                    </form>
                </CodeApprovalsProvider>
            )}
            <Dialog open={deleting} onOpenChange={setDeleting}>
                <DialogContent size="sm" data-test="record-delete-confirm">
                    <DialogHeader>
                        <DialogTitle>
                            {__('Delete “:title”?', { title: heading })}
                        </DialogTitle>
                        <DialogDescription>
                            {__(
                                ':plugin deletes it, and this can’t be undone.',
                                {
                                    plugin: plugin.name,
                                },
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="neutral"
                            onClick={() => setDeleting(false)}
                        >
                            {__('Cancel')}
                        </Button>
                        <Button
                            type="button"
                            variant="danger"
                            data-test="record-delete-go"
                            onClick={remove}
                        >
                            {__('Delete')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </PluginAreaPage>
    );
}
