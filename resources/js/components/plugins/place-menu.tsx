import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import PluginsController from '@/actions/App/Http/Admin/PluginsController';
import { Button } from '@/components/ui/button';
import {
    DropdownMenuCheckboxItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { __ } from '@/lib/i18n';
import { navSectionLabel } from '@/lib/nav-sections';
import { usePluginPlaces, usePluginScreens } from '@/lib/plugin-places';
import type { PluginPlace } from '@/lib/plugin-places';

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
            <DropdownMenuRadioGroup
                value={placeOf(plugin.key)}
                onValueChange={(place) => put(plugin, place as PluginPlace)}
            >
                <DropdownMenuRadioItem value="top" data-test="place-top">
                    {__('At the top')}
                </DropdownMenuRadioItem>
                <DropdownMenuRadioItem value="fits" data-test="place-fits">
                    {__('In :part, where it fits', { part })}
                </DropdownMenuRadioItem>
                <DropdownMenuRadioItem value="under" data-test="place-under">
                    {__('Under Plugins')}
                </DropdownMenuRadioItem>
                <DropdownMenuRadioItem value="none" data-test="place-none">
                    {__('Nowhere')}
                </DropdownMenuRadioItem>
            </DropdownMenuRadioGroup>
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

/**
 * Add to menu, on the page of a plugin that isn't in this person's menu: one
 * press puts it in the part it fits. Once it is there the button is gone; its
 * place is changed on its row in Plugins.
 */
export function AddToMenu({ code }: { code: string }) {
    const { placeOf, put, saving } = usePluginPlaces();
    const plugin = usePluginScreens().find(
        (screen) => screen.key === `plugin.${code}`,
    );

    if (plugin === undefined || placeOf(plugin.key) !== 'none') {
        return null;
    }

    return (
        <Button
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
