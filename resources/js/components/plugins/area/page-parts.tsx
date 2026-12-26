import { Link, router } from '@inertiajs/react';
import { ChevronDown, Copy } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import { ConfirmAction } from '@/components/confirm-action';
import { EmptyState } from '@/components/list/empty-state';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Panel } from '@/components/ui/panel';
import { Progress } from '@/components/ui/progress';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { TextButton } from '@/components/ui/text-button';
import { copyText } from '@/lib/clipboard';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { AreaPart, AreaPartButton } from '@/types/plugin-area';

/** The page the parts stand on: whose buttons it presses, and how one of its blocks is drawn. */
type PartsPage = {
    code: string;
    page: string;
    block: (id: string) => ReactNode;
    /** Where no plugin stands behind the page, as where parts are tried: called in place of asking one. */
    onPress?: (button: AreaPartButton) => void;
};

/** A part's button: opens another page of the plugin, or asks the plugin, after a question where it has one. */
function PartButton({
    button,
    page,
    primary = false,
}: {
    button: AreaPartButton;
    page: PartsPage;
    primary?: boolean;
}) {
    const [pressing, setPressing] = useState(false);
    const [asking, setAsking] = useState(false);
    const variant = primary ? 'primary' : 'neutral';

    if (button.href !== null) {
        return (
            <Button asChild variant={variant}>
                <Link href={button.href}>{button.label}</Link>
            </Button>
        );
    }

    const press = () => {
        if (page.onPress !== undefined) {
            setAsking(false);
            page.onPress(button);

            return;
        }

        router.post(
            PluginAreaController.press.url({
                code: page.code,
                page: page.page,
            }),
            { action: button.action, value: button.value },
            {
                preserveScroll: true,
                onStart: () => setPressing(true),
                onFinish: () => setPressing(false),
            },
        );
    };

    return (
        <>
            <Button
                type="button"
                variant={variant}
                loading={pressing}
                data-test="part-button"
                onClick={() =>
                    button.question === '' ? press() : setAsking(true)
                }
            >
                {button.label}
            </Button>
            {button.question !== '' && (
                <ConfirmAction
                    open={asking}
                    onOpenChange={setAsking}
                    title={button.question}
                    description={button.explanation || null}
                    confirmLabel={button.label}
                    confirmVariant="default"
                    onConfirm={press}
                />
            )}
        </>
    );
}

/** A box's title, where it has one. */
function BoxTitle({ children }: { children: string }) {
    return children === '' ? null : (
        <h2 className="text-lead text-ink font-semibold text-balance">
            {children}
        </h2>
    );
}

/** Text to copy, and the button that does. */
function CopyBox({ title, text }: { title: string; text: string }) {
    return (
        <Panel className="grid gap-3 p-5">
            <BoxTitle>{title}</BoxTitle>
            <div className="bg-surface-2 flex flex-wrap items-center gap-3 rounded-md px-4 py-3">
                <code className="text-small text-ink min-w-0 flex-1 basis-40 font-mono wrap-anywhere">
                    {text}
                </code>
                <Button
                    type="button"
                    variant="neutral"
                    size="sm"
                    onClick={() =>
                        void copyText(text).then(
                            () => toast.success(__('Copied.')),
                            () =>
                                toast.error(
                                    __(
                                        'The browser didn’t copy it. Select it and copy it yourself.',
                                    ),
                                ),
                        )
                    }
                >
                    <Copy aria-hidden="true" />
                    {__('Copy')}
                </Button>
            </div>
        </Panel>
    );
}

/** One part as it is drawn; a part that holds others draws them by the same rule. */
function Drawn({ part, page }: { part: AreaPart; page: PartsPage }) {
    switch (part.kind) {
        case 'heading':
            return (
                <div className="grid gap-1">
                    <BoxTitle>{part.title}</BoxTitle>
                    {part.text !== '' && (
                        <p className="text-body text-ink-2 text-pretty">
                            {part.text}
                        </p>
                    )}
                </div>
            );
        case 'small':
            return <p className="text-small text-ink-3">{part.text}</p>;
        case 'text':
            return (
                <Panel className="flex flex-wrap items-center gap-x-6 gap-y-3 p-5">
                    <div className="grid min-w-0 flex-1 basis-64 gap-1">
                        <BoxTitle>{part.title}</BoxTitle>
                        <p className="text-body text-ink-2 text-pretty">
                            {part.text}
                        </p>
                    </div>
                    {part.button !== null && (
                        <PartButton button={part.button} page={page} />
                    )}
                </Panel>
            );
        case 'nothing-yet':
            return (
                <Panel>
                    <EmptyState
                        kind="nothing-yet"
                        title={part.title}
                        description={part.text}
                        action={
                            part.button === null ? undefined : (
                                <PartButton
                                    button={part.button}
                                    page={page}
                                    primary
                                />
                            )
                        }
                    />
                </Panel>
            );
        case 'bars':
            return (
                <Panel className="grid gap-4 p-5">
                    <BoxTitle>{part.title}</BoxTitle>
                    {part.bars.map((bar, index) => (
                        <div key={index} className="grid gap-1">
                            <div className="text-small text-ink-2 flex justify-between gap-3">
                                <span>{bar.label}</span>
                                <span className="text-ink font-semibold tabular-nums">
                                    {bar.shown}
                                </span>
                            </div>
                            <Progress
                                role="meter"
                                label={bar.label}
                                value={bar.value}
                                max={bar.outOf}
                                aria-valuetext={bar.shown}
                            />
                        </div>
                    ))}
                </Panel>
            );
        case 'values':
            return (
                <Panel className="grid gap-3 p-5">
                    <BoxTitle>{part.title}</BoxTitle>
                    <dl className="text-small grid gap-x-6 gap-y-3 sm:grid-cols-3">
                        {part.values.map((value, index) => (
                            <div
                                key={index}
                                className="grid gap-x-6 sm:col-span-3 sm:grid-cols-subgrid"
                            >
                                <dt className="text-ink-3">{value.name}</dt>
                                <dd className="text-ink wrap-anywhere sm:col-span-2">
                                    {value.href === null ? (
                                        value.value
                                    ) : (
                                        <TextButton asChild>
                                            <Link href={value.href}>
                                                {value.value}
                                            </Link>
                                        </TextButton>
                                    )}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </Panel>
            );
        case 'picture':
            return (
                <Panel className="p-5">
                    <img
                        src={part.src}
                        alt={part.alt}
                        className="mx-auto h-auto max-w-full rounded-md"
                    />
                </Panel>
            );
        case 'copy':
            return <CopyBox title={part.title} text={part.text} />;
        case 'block':
            return page.block(part.id);
        case 'side-by-side':
            return (
                <div
                    className={cn(
                        'grid items-start gap-6',
                        part.inside.length === 3
                            ? 'lg:grid-cols-3'
                            : 'lg:grid-cols-2',
                    )}
                >
                    {part.inside.map((column, index) => (
                        <Parts key={index} parts={column.parts} page={page} />
                    ))}
                </div>
            );
        case 'tabs':
            return <PartTabs part={part} page={page} />;
        case 'fold':
            return (
                <Panel>
                    <Collapsible>
                        <CollapsibleTrigger className="group text-body text-ink focus-visible:outline-ring flex w-full cursor-pointer items-center justify-between gap-3 rounded-lg px-5 py-4 text-start font-semibold outline-none focus-visible:outline-2">
                            {part.inside[0].title}
                            <ChevronDown
                                aria-hidden="true"
                                className="text-ink-3 size-4 shrink-0 transition-transform duration-(--dur-1) ease-(--ease) group-data-[state=open]:rotate-180"
                            />
                        </CollapsibleTrigger>
                        <CollapsibleContent className="px-5 pb-5">
                            <Parts parts={part.inside[0].parts} page={page} />
                        </CollapsibleContent>
                    </Collapsible>
                </Panel>
            );
    }
}

/** Tabs inside the page. The open one stays open while the page's parts are asked again. */
function PartTabs({
    part,
    page,
}: {
    part: Extract<AreaPart, { kind: 'tabs' }>;
    page: PartsPage;
}) {
    const [open, setOpen] = useState(0);
    const current = open < part.inside.length ? open : 0;

    return (
        <Tabs
            value={String(current)}
            onValueChange={(next) => setOpen(Number(next))}
            data-test="part-tabs"
        >
            <TabsList variant="underline" aria-label={part.label}>
                {part.inside.map((tab, index) => (
                    <TabsTrigger key={index} value={String(index)}>
                        {tab.title}
                    </TabsTrigger>
                ))}
            </TabsList>
            {part.inside.map((tab, index) => (
                <TabsContent key={index} value={String(index)} className="pt-4">
                    <Parts parts={tab.parts} page={page} />
                </TabsContent>
            ))}
        </Tabs>
    );
}

/** Parts one under another. */
function Parts({ parts, page }: { parts: AreaPart[]; page: PartsPage }) {
    return (
        <div className="grid min-w-0 gap-6">
            {parts.map((part, index) => (
                <div
                    key={`${index}-${part.kind}`}
                    className="min-w-0"
                    data-part={part.kind}
                >
                    <Drawn part={part} page={page} />
                </div>
            ))}
        </div>
    );
}

/**
 * A page the plugin draws from Teme's ready-made parts (issues 1785, 1786 and
 * 1787; docs/guides/developers/plugins/page-parts.md). The plugin says what the
 * page shows each time it opens and after a button is pressed; Teme draws it, so
 * every plugin's page looks like the rest of the admin.
 */
export function PageParts({
    parts,
    ...page
}: { parts: AreaPart[] } & PartsPage) {
    return <Parts parts={parts} page={page} />;
}
