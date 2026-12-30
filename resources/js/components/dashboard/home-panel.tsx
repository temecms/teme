import { router, usePage } from '@inertiajs/react';
import type { Edge } from '@atlaskit/pragmatic-drag-and-drop-hitbox/types';
import { ChevronLeft, ChevronRight, EyeOff, GripVertical } from 'lucide-react';
import { useRef, useState } from 'react';
import type { Section } from '@/components/dashboard/home-layout';
import { NeedsYou, needsCount } from '@/components/dashboard/needs-you';
import { PanelAsidePlace } from '@/components/dashboard/panel-aside';
import {
    HomePanelBody,
    type HomeShared,
} from '@/components/dashboard/panel-body';
import {
    columnSpanClass,
    panelSpanClass,
} from '@/components/dashboard/panel-grid';
import { PluginPanelBlocks } from '@/components/dashboard/plugin-panel-blocks';
import { ReadersOff } from '@/components/dashboard/readers-panel';
import { usePanelDrag } from '@/components/dashboard/use-panel-drag';
import { Button } from '@/components/ui/button';
import { ErrorState } from '@/components/ui/error-state';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { PluginMark } from '@/components/ui/plugin-mark';
import { Segmented, SegmentedItem } from '@/components/ui/segmented';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { __ } from '@/lib/i18n';
import { sameName } from '@/lib/same-name';
import { cn } from '@/lib/utils';
import type {
    DashboardCatalogueEntry,
    DashboardPanelData,
    LatestData,
    NeedsData,
    PanelSize,
    WorkData,
} from '@/types';

type HomePanelProps = {
    entry: DashboardCatalogueEntry;
    panel: DashboardPanelData | null;
    size: PanelSize;
    customizing: boolean;
    section: Section;
    canMoveEarlier: boolean;
    canMoveLater: boolean;
    onMoveEarlier: () => void;
    onMoveLater: () => void;
    onResize: (size: PanelSize) => void;
    onHide: () => void;
    /** Whether Home stands in two columns, where a small panel is at the side and each is as tall as what it holds. */
    columns: boolean;
    shared: HomeShared;
};

const SIZE_LABELS: Record<PanelSize, string> = {
    small: 'Small',
    medium: 'Medium',
    large: 'Large',
    full: 'Full width',
};

/** The sizes Customise offers, each by its letter; two columns have no wider than large. */
const SIZES: [PanelSize, string][] = [
    ['small', 'S'],
    ['medium', 'M'],
    ['large', 'L'],
    ['full', 'Full'],
];

/** The panel's name: someone who sees only their own posts is told so. */
function panelName(
    entry: DashboardCatalogueEntry,
    panel: DashboardPanelData | null,
): string {
    if (
        entry.kind === 'latest' &&
        (panel?.data as LatestData | null | undefined)?.everyones === false
    ) {
        return __('Your latest posts');
    }

    if (
        entry.kind === 'work' &&
        (panel?.data as WorkData | null | undefined)?.everyones === null
    ) {
        return __('Your recent work');
    }

    return __(entry.label);
}

/**
 * One Home panel frame: its name, count, plugin mark, Customise controls, and
 * its body, or that it failed. Nothing waiting, or nothing counting readers,
 * is one line with no heading.
 */
export function HomePanel({
    entry,
    panel,
    size,
    customizing,
    section,
    canMoveEarlier,
    canMoveLater,
    onMoveEarlier,
    onMoveLater,
    onResize,
    onHide,
    columns,
    shared,
}: HomePanelProps) {
    const { siteStatus } = usePage().props;
    const labelId = `panel-${entry.key}`;
    const name = panelName(entry, panel);
    // Where a body puts what belongs at the end of its heading (PanelAside).
    const [aside, setAside] = useState<HTMLElement | null>(null);
    const sizes = columns ? SIZES.slice(0, 3) : SIZES;
    const [retrying, setRetrying] = useState(false);
    const [dropEdge, setDropEdge] = useState<Edge | null>(null);
    const [dragging, setDragging] = useState(false);
    const panelRef = useRef<HTMLDivElement | null>(null);
    const gripRef = useRef<HTMLSpanElement | null>(null);

    usePanelDrag(
        panelRef,
        gripRef,
        { key: entry.key, section, stacked: columns },
        customizing,
        setDropEdge,
        setDragging,
    );

    const failed = panel?.failed === true;
    const needs =
        entry.kind === 'needs' && panel?.data != null
            ? (panel.data as NeedsData)
            : null;
    const count =
        needs !== null
            ? needsCount(needs, siteStatus)
            : entry.kind === 'rows'
              ? (panel?.rows.length ?? 0)
              : 0;
    // Nothing waits, or nothing counts readers: one line in place of a heading and an empty box.
    const line = customizing ? null : needs !== null && count === 0 ? (
        <NeedsYou data={needs} labelId={labelId} />
    ) : panel?.figures?.state === 'off' ? (
        <ReadersOff figures={panel.figures} labelId={labelId} />
    ) : null;

    const retry = () => {
        setRetrying(true);
        router.reload({
            only: ['panels'],
            onFinish: () => setRetrying(false),
        });
    };

    if (line !== null) {
        return (
            <div
                data-panel={entry.key}
                className={
                    columns ? columnSpanClass(size) : panelSpanClass(size)
                }
            >
                <Panel aria-labelledby={labelId}>
                    <PanelBody className="pt-4 pb-4">{line}</PanelBody>
                </Panel>
            </div>
        );
    }

    return (
        <div
            ref={panelRef}
            data-panel={entry.key}
            data-section={section}
            data-drop-edge={dropEdge ?? undefined}
            data-dragging={dragging || undefined}
            className={cn(
                columns ? columnSpanClass(size) : panelSpanClass(size),
                'relative',
                dropEdge === 'left' &&
                    'before:bg-accent before:absolute before:inset-y-2 before:left-0 before:z-(--z-sticky) before:w-0.5 before:-translate-x-1/2',
                dropEdge === 'right' &&
                    'after:bg-accent after:absolute after:inset-y-2 after:right-0 after:z-(--z-sticky) after:w-0.5 after:translate-x-1/2',
                dropEdge === 'top' &&
                    'before:bg-accent before:absolute before:inset-x-2 before:top-0 before:z-(--z-sticky) before:h-0.5 before:-translate-y-1/2',
                dropEdge === 'bottom' &&
                    'after:bg-accent after:absolute after:inset-x-2 after:bottom-0 after:z-(--z-sticky) after:h-0.5 after:translate-y-1/2',
            )}
        >
            <Panel
                aria-labelledby={labelId}
                className={cn(
                    !columns && 'h-full',
                    customizing && 'ring-accent-soft-2 ring-2',
                    dragging && 'opacity-50',
                )}
            >
                <PanelHeader>
                    {customizing && (
                        <TooltipProvider delayDuration={800}>
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <span
                                        ref={gripRef}
                                        data-drag-handle
                                        className="text-ink-3 inline-flex h-11 w-11 cursor-grab items-center justify-center active:cursor-grabbing"
                                        aria-hidden="true"
                                    >
                                        <GripVertical className="size-4" />
                                    </span>
                                </TooltipTrigger>
                                <TooltipContent className="pointer-events-none">
                                    {__('Drag to move :name', { name })}
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    )}
                    <h3 id={labelId} className="text-body font-semibold">
                        {name}
                    </h3>
                    {count > 0 && !failed && (
                        <span className="text-small text-ink-3 font-normal tabular-nums">
                            {count}
                        </span>
                    )}
                    {/* A panel named after its plugin says it once (issue 1192). */}
                    {entry.ownerName !== null && !customizing && (
                        <PluginMark
                            name={entry.ownerName}
                            iconOnly={sameName(entry.ownerName, name)}
                        />
                    )}
                    <span className="flex-1" />
                    {!customizing && (
                        <span ref={setAside} className="flex items-center" />
                    )}
                    {customizing && (
                        <div
                            role="group"
                            aria-label={__('Arrange :name', { name })}
                            className="flex flex-wrap items-center gap-1"
                        >
                            <TooltipProvider>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            className="h-11 w-11"
                                            aria-label={__(
                                                'Move :name earlier',
                                                {
                                                    name,
                                                },
                                            )}
                                            aria-disabled={!canMoveEarlier}
                                            data-control="move-earlier"
                                            onClick={() => {
                                                if (canMoveEarlier) {
                                                    onMoveEarlier();
                                                }
                                            }}
                                        >
                                            <ChevronLeft aria-hidden="true" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        {__('Move :name earlier', { name })}
                                    </TooltipContent>
                                </Tooltip>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            className="h-11 w-11"
                                            aria-label={__('Move :name later', {
                                                name,
                                            })}
                                            aria-disabled={!canMoveLater}
                                            data-control="move-later"
                                            onClick={() => {
                                                if (canMoveLater) {
                                                    onMoveLater();
                                                }
                                            }}
                                        >
                                            <ChevronRight aria-hidden="true" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        {__('Move :name later', { name })}
                                    </TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                            <Segmented
                                aria-label={__('Size of :name', { name })}
                                value={
                                    columns && size === 'full' ? 'large' : size
                                }
                                onValueChange={(next) =>
                                    onResize(next as PanelSize)
                                }
                                className="max-md:hidden"
                                data-control="size"
                            >
                                {sizes.map(([value, short]) => (
                                    <SegmentedItem
                                        key={value}
                                        value={value}
                                        aria-label={__(SIZE_LABELS[value])}
                                    >
                                        {short}
                                    </SegmentedItem>
                                ))}
                            </Segmented>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                className="h-11 w-11"
                                aria-label={__('Hide :name', { name })}
                                data-control="hide"
                                onClick={onHide}
                            >
                                <EyeOff aria-hidden="true" />
                            </Button>
                        </div>
                    )}
                </PanelHeader>
                <PanelBody>
                    {retrying ? (
                        <div className="grid gap-2">
                            <Skeleton className="h-4 w-3/4" />
                            <Skeleton className="h-4 w-1/2" />
                            <Skeleton className="h-4 w-2/3" />
                        </div>
                    ) : failed ? (
                        <>
                            <ErrorState
                                message={__(
                                    "This panel couldn't load. The rest of Home is unaffected.",
                                )}
                                onRetry={retry}
                                retryLabel={__('Try again')}
                                className="px-0 pt-0 pb-0"
                            />
                            {entry.kind === 'plugin' && (
                                <PluginPanelBlocks
                                    blocks={panel?.blocks ?? []}
                                    label={name}
                                    noticesOnly
                                />
                            )}
                        </>
                    ) : (
                        <PanelAsidePlace value={customizing ? null : aside}>
                            <HomePanelBody
                                entry={entry}
                                panel={panel}
                                shared={shared}
                            />
                        </PanelAsidePlace>
                    )}
                </PanelBody>
            </Panel>
        </div>
    );
}
