import { router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronDown, Ellipsis } from 'lucide-react';
import PluginSlotsController from '@/actions/App/Http/Admin/PluginSlotsController';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import { PluginSpot } from '@/components/plugins/plugin-spot';
import type { PluginSpotEntry } from '@/components/plugins/spot-props';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { PluginMark } from '@/components/ui/plugin-mark';
import { __ } from '@/lib/i18n';
import { sameName } from '@/lib/same-name';
import { cn } from '@/lib/utils';

/** Where a folded part is remembered, in this browser. */
const foldKey = (spot: PluginSpotEntry): string =>
    `teme.spot.folded.${spot.code}.${spot.id}`;

function wasFolded(spot: PluginSpotEntry): boolean {
    try {
        return window.localStorage.getItem(foldKey(spot)) === '1';
    } catch {
        return false;
    }
}

function rememberFolded(spot: PluginSpotEntry, folded: boolean): void {
    try {
        window.localStorage.setItem(foldKey(spot), folded ? '1' : '0');
    } catch {
        // Storage may be blocked; the part then opens as the plugin ships it.
    }
}

/** The line for a part that failed, naming its plugin. */
export const spotFailure = (spot: PluginSpotEntry): string =>
    __(':plugin couldn’t show this part. The rest of the page is unaffected.', {
        plugin: spot.plugin,
    });

/** What a part is called in the order of its place. */
const partKey = (spot: PluginSpotEntry): string => `${spot.code}:${spot.id}`;

/** Saves the parts of one place in a new order, for everyone; the toast can undo it. */
export function orderParts(
    place: string,
    before: string[],
    from: number,
    to: number,
): void {
    const parts = [...before];
    parts.splice(to, 0, ...parts.splice(from, 1));
    router.post(
        PluginSlotsController.order.url(),
        { place, parts, before },
        { preserveScroll: true, preserveState: true },
    );
}

/** Moves a part among the others on this screen; for whoever manages plugins. */
function MoveMenu({
    label,
    index,
    count,
    onMove,
}: {
    label: string;
    index: number;
    count: number;
    onMove: (to: number) => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-label={__('Move :label', { label })}
                >
                    <Ellipsis aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem
                    disabled={index === 0}
                    onSelect={() => onMove(index - 1)}
                >
                    <ArrowUp aria-hidden="true" />
                    {__('Move up')}
                </DropdownMenuItem>
                <DropdownMenuItem
                    disabled={index === count - 1}
                    onSelect={() => onMove(index + 1)}
                >
                    <ArrowDown aria-hidden="true" />
                    {__('Move down')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** One part in its frame: its name, its plugin, and a button that folds it. */
function SpotPanel<Props extends object>({
    spot,
    given,
    mediaId,
    menu,
}: {
    spot: PluginSpotEntry;
    given: Props;
    mediaId?: string;
    /** Moves it, where there are others to move among. */
    menu?: ReactNode;
}) {
    const id = useId();
    const [folded, setFolded] = useState(() => wasFolded(spot));

    return (
        <Panel aria-labelledby={id} data-test="plugin-part">
            <PanelHeader>
                <h2 id={id} className="text-body font-semibold">
                    {spot.label}
                </h2>
                <PluginMark
                    name={spot.plugin}
                    iconOnly={sameName(spot.plugin, spot.label)}
                />
                <span className="flex-1" />
                {menu}
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-expanded={!folded}
                    aria-label={
                        folded
                            ? __('Show :label', { label: spot.label })
                            : __('Fold :label', { label: spot.label })
                    }
                    onClick={() => {
                        rememberFolded(spot, !folded);
                        setFolded(!folded);
                    }}
                >
                    <ChevronDown
                        aria-hidden="true"
                        className={cn(
                            'transition-transform duration-(--dur-2) ease-(--ease)',
                            !folded && 'rotate-180',
                        )}
                    />
                </Button>
            </PanelHeader>
            {!folded && (
                <PanelBody>
                    <PluginSpot<Props>
                        spot={spot}
                        mediaId={mediaId}
                        given={given}
                        failure={spotFailure(spot)}
                    />
                </PanelBody>
            )}
        </Panel>
    );
}

/** The parts that stand together in one place of the screen, one above another, in their order. */
export function SpotPanels<Props extends object>({
    place,
    spots,
    given,
    mediaId,
}: {
    /** The place, as the order is kept: where the parts sit, with their position. */
    place: string;
    spots: PluginSpotEntry[];
    given: Props;
    mediaId?: string;
}) {
    const { canOrderParts } = usePage().props;
    const keys = spots.map(partKey);

    return spots.map((spot, index) => (
        <SpotPanel
            key={partKey(spot)}
            spot={spot}
            given={given}
            mediaId={mediaId}
            menu={
                canOrderParts &&
                spots.length > 1 && (
                    <MoveMenu
                        label={spot.label}
                        index={index}
                        count={spots.length}
                        onMove={(to) => orderParts(place, keys, index, to)}
                    />
                )
            }
        />
    ));
}

/**
 * The parts plugins draw in one spot of the screen that is open (issue 1362),
 * each in a frame of Teme's. The server sends the parts with the screen; a
 * spot no plugin fills draws nothing.
 */
export function PluginSpots<Props extends object>({
    at,
    position,
    given,
    mediaId,
}: {
    at: 'list' | 'media' | 'settings-page';
    /** Draws the parts that stand here on the screen. */
    position: 'top' | 'bottom';
    given: Props;
    /** The file whose details are open, which the plugin's data and actions are told. */
    mediaId?: string;
}) {
    const spots = usePage().props.pluginSpots?.[at] ?? [];

    return (
        <SpotPanels
            place={`${at}.${position}`}
            spots={spots.filter((spot) => spot.at === position)}
            given={given}
            mediaId={mediaId}
        />
    );
}
