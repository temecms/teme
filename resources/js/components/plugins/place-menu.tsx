import { router } from '@inertiajs/react';
import { ChevronDown, Plus } from 'lucide-react';
import { useEffect, useRef } from 'react';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { __ } from '@/lib/i18n';
import { navSectionLabel } from '@/lib/nav-sections';
import { usePluginPlaces, usePluginScreens } from '@/lib/plugin-places';
import type { PluginPlace, PluginScreen } from '@/lib/plugin-places';

/**
 * Where a plugin stands in the menu (issue 1794), inside its row's ⋯: for this
 * person, and, for someone who manages plugins, for everyone who may use it.
 * Nothing for a plugin that opens nothing.
 */
export function PlaceItems({
    code,
    forEveryone = false,
    separated = false,
}: {
    code: string;
    /** Whether other items stand above it. */
    separated?: boolean;
    /** Whether this person may set it for everyone. */
    forEveryone?: boolean;
}) {
    const { placeOf, put } = usePluginPlaces();
    const plugin = usePluginScreens().find(
        (screen) => screen.key === `plugin.${code}`,
    );

    if (plugin === undefined) {
        return null;
    }

    const part = navSectionLabel(plugin.fits);

    return (
        <>
            {separated && <DropdownMenuSeparator />}
            <DropdownMenuLabel>{__('In your menu')}</DropdownMenuLabel>
            <Places
                plugin={plugin}
                place={placeOf(plugin.key)}
                put={(place) => put(plugin, place)}
            />
            {forEveryone && (
                <>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel>
                        {__('For everyone who may use it')}
                    </DropdownMenuLabel>
                    <DropdownMenuCheckboxItem
                        checked={plugin.everyone}
                        data-test="place-everyone"
                        onCheckedChange={(checked) =>
                            router.post(
                                PluginsController.place.url({ code }),
                                { everyone: checked === true },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {__('Show it in :part', { part })}
                    </DropdownMenuCheckboxItem>
                </>
            )}
        </>
    );
}

/** The places a plugin can have in this person's menu, then the way out of it, while it is there. */
function Places({
    plugin,
    place,
    put,
}: {
    plugin: PluginScreen;
    place: PluginPlace;
    put: (place: PluginPlace) => void;
}) {
    return (
        <>
            <DropdownMenuRadioGroup
                value={place}
                onValueChange={(chosen) => put(chosen as PluginPlace)}
            >
                <DropdownMenuRadioItem value="top" data-test="place-top">
                    {__('At the top')}
                </DropdownMenuRadioItem>
                <DropdownMenuRadioItem value="fits" data-test="place-fits">
                    {__('In :part, where it fits', {
                        part: navSectionLabel(plugin.fits),
                    })}
                </DropdownMenuRadioItem>
                <DropdownMenuRadioItem value="under" data-test="place-under">
                    {__('Under Plugins')}
                </DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
            {place !== 'none' && (
                <>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        data-test="place-none"
                        onSelect={() => put('none')}
                    >
                        {__('Take it out of the menu')}
                    </DropdownMenuItem>
                </>
            )}
        </>
    );
}

/**
 * A plugin's place in this person's menu, on the plugin's own page (issue
 * 1934): Add to menu puts it in the part it fits, with one press; once it is
 * there, In your menu moves it or takes it out, as its row in Plugins does.
 */
export function MenuPlaceButton({ code }: { code: string }) {
    const { placeOf, put, saving } = usePluginPlaces();
    const button = useRef<HTMLButtonElement>(null);
    const plugin = usePluginScreens().find(
        (screen) => screen.key === `plugin.${code}`,
    );
    const place = plugin === undefined ? null : placeOf(plugin.key);
    const isIn = place !== null && place !== 'none';
    const wasIn = useRef(isIn);

    // One button takes the other's place, so whoever pressed it stays there.
    useEffect(() => {
        if (
            wasIn.current !== isIn &&
            (document.activeElement === null ||
                document.activeElement === document.body)
        ) {
            button.current?.focus({ preventScroll: true });
        }

        wasIn.current = isIn;
    }, [isIn]);

    if (plugin === undefined || place === null) {
        return null;
    }

    if (!isIn) {
        return (
            <Button
                key="add"
                ref={button}
                type="button"
                variant="neutral"
                loading={saving}
                data-test="add-to-menu"
                onClick={() => put(plugin, 'fits')}
            >
                <Plus aria-hidden="true" />
                {__('Add to menu')}
            </Button>
        );
    }

    return (
        <DropdownMenu key="in">
            <DropdownMenuTrigger asChild>
                <Button
                    ref={button}
                    type="button"
                    variant="neutral"
                    loading={saving}
                    data-test="in-your-menu"
                >
                    {__('In your menu')}
                    <ChevronDown aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <Places
                    plugin={plugin}
                    place={place}
                    put={(chosen) => put(plugin, chosen)}
                />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
