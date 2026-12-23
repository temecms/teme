import { Link } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    Check,
    Clock,
    ExternalLink,
    Eye,
    Globe,
    Heart,
    Image,
    Link as LinkIcon,
    MessageSquare,
    Star,
    TriangleAlert,
} from 'lucide-react';
import type { LucideProps } from 'lucide-react';
import type { ComponentType } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { PluginCellPart } from '@/types/plugin-columns';

/** The icons a part may show: CellPart::ICONS, by the same names. */
const ICONS: Record<string, ComponentType<LucideProps>> = {
    link: LinkIcon,
    'external-link': ExternalLink,
    'arrow-down-left': ArrowDownLeft,
    'arrow-up-right': ArrowUpRight,
    globe: Globe,
    'triangle-alert': TriangleAlert,
    check: Check,
    clock: Clock,
    eye: Eye,
    heart: Heart,
    image: Image,
    'message-square': MessageSquare,
    star: Star,
};

const TONES: Record<PluginCellPart['tone'], string> = {
    neutral: 'bg-surface-3 text-ink-2',
    ok: 'bg-ok-soft text-ok-ink',
    info: 'bg-info-soft text-info-ink',
    warn: 'bg-warn-soft text-warn-ink',
    danger: 'bg-danger-soft text-danger-ink',
};

const PART =
    'text-small focus-visible:outline-ring inline-flex h-6 items-center gap-1 rounded-full px-1.5 font-medium tabular-nums focus-visible:outline-2 focus-visible:outline-offset-1';

/** One part: its icon and count, named in full by its tooltip and to a screen reader. */
function Part({ part }: { part: PluginCellPart }) {
    const Icon = ICONS[part.icon];
    // Nothing to see: a count of zero stays quiet, whatever its tone.
    const look =
        part.count === 0 ? 'text-ink-3' : (TONES[part.tone] ?? TONES.neutral);
    const inside = (
        <>
            {Icon !== undefined && (
                <Icon aria-hidden="true" className="size-3.5" />
            )}
            {part.count !== null && (
                <span aria-hidden="true">
                    {new Intl.NumberFormat().format(part.count)}
                </span>
            )}
            <span className="sr-only">{part.label}</span>
        </>
    );

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                {part.href !== null ? (
                    <Link
                        href={part.href}
                        className={cn(
                            PART,
                            look,
                            'hover:text-ink hover:underline',
                        )}
                    >
                        {inside}
                    </Link>
                ) : (
                    <span className={cn(PART, look)}>{inside}</span>
                )}
            </TooltipTrigger>
            <TooltipContent>{part.label}</TooltipContent>
        </Tooltip>
    );
}

/**
 * A plugin's grouped cell (Cell::group(), issue 1185): up to five small
 * counts and icons in a row, each opening its own record when the plugin
 * says which.
 */
export function PluginCellGroup({ parts }: { parts: PluginCellPart[] }) {
    return (
        <span
            className="flex flex-wrap items-center gap-1"
            data-test="plugin-cell-group"
        >
            {parts.map((part, index) => (
                <Part key={index} part={part} />
            ))}
        </span>
    );
}
