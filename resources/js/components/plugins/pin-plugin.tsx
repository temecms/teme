import { ChevronDown, Pin } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { __ } from '@/lib/i18n';
import { usePluginPins } from '@/lib/pins';

/**
 * Pin to menu, on a plugin's own page (issue 1758): puts the plugin in this
 * person's menu, at the top or under Plugins, moves it, or takes it out.
 */
export function PinPlugin({ code, name }: { code: string; name: string }) {
    const { placeOf, pin, saving } = usePluginPins();
    const plugin = { key: `plugin.${code}`, label: name };
    const place = placeOf(plugin.key);

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="neutral"
                    loading={saving}
                    data-test="pin-plugin"
                >
                    <Pin aria-hidden="true" />
                    {place === null ? __('Pin to menu') : __('Pinned')}
                    <ChevronDown aria-hidden="true" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuRadioGroup
                    value={place ?? ''}
                    onValueChange={(chosen) =>
                        pin(plugin, chosen === 'top' ? 'top' : 'under')
                    }
                >
                    <DropdownMenuRadioItem value="top" data-test="pin-top">
                        {__('At the top of the menu')}
                    </DropdownMenuRadioItem>
                    <DropdownMenuRadioItem value="under" data-test="pin-under">
                        {__('Under Plugins')}
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
                {place !== null && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            data-test="pin-out"
                            onSelect={() => pin(plugin, null)}
                        >
                            {__('Take out of the menu')}
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
