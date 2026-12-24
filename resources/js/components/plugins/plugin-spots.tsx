import { usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useId, useState } from 'react';
import { PluginSpot } from '@/components/plugins/plugin-spot';
import type { PluginSpotEntry } from '@/components/plugins/spot-props';
import { Button } from '@/components/ui/button';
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

/** One part in its frame: its name, its plugin, and a button that folds it. */
export function SpotPanel<Props extends object>({
    spot,
    given,
    mediaId,
}: {
    spot: PluginSpotEntry;
    given: Props;
    mediaId?: string;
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

    return spots
        .filter((spot) => spot.at === position)
        .map((spot) => (
            <SpotPanel
                key={`${spot.code}:${spot.id}`}
                spot={spot}
                given={given}
                mediaId={mediaId}
            />
        ));
}
