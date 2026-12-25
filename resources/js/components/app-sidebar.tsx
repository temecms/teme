import { usePage } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Globe,
    PanelLeftOpen,
    Search,
    SlidersHorizontal,
} from 'lucide-react';
import { useState } from 'react';
import { SidebarBrand } from '@/components/brand';
import { NavMain } from '@/components/nav-main';
import { PersonaliseMenuDialog } from '@/components/personalise-menu-dialog';
import { Kbd } from '@/components/ui/kbd';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { __ } from '@/lib/i18n';
import { toUrl } from '@/lib/utils';
import { home } from '@/routes';

/** The foot's rows: quiet until hovered. */
const footRow = 'text-ink-2 hover:text-ink';

/** A foot row drawn as its icon alone beside View site; its words stay for screen readers. */
const footIcon = `${footRow} w-10 justify-center px-0 [&>span]:sr-only`;

/** Whether the keyboard's command key is ⌘, for the shortcut's hint. */
function isMac(): boolean {
    return (
        typeof navigator !== 'undefined' &&
        /Mac|iPhone|iPad/.test(navigator.userAgent)
    );
}

/** Folds the full menu to the rail and back on wide screens. */
function FoldMenu({ className }: { className: string }) {
    const { state, toggleSidebar } = useSidebar();
    const folded = state === 'collapsed';

    return (
        <SidebarMenuButton
            type="button"
            className={className}
            title={folded ? __('Unfold the menu') : __('Fold the menu')}
            data-test="collapse-menu"
            aria-pressed={folded}
            onClick={toggleSidebar}
        >
            {folded ? (
                <ChevronRight className="text-ink-2" />
            ) : (
                <ChevronLeft className="text-ink-2" />
            )}
            <span>{__('Fold the menu')}</span>
        </SidebarMenuButton>
    );
}

/** Slides the full menu over the page from the rail, between 768 and 1023 pixels. */
function OpenMenu({ className }: { className: string }) {
    const { overlayOpen, setOverlayOpen } = useSidebar();

    return (
        <SidebarMenuButton
            type="button"
            className={className}
            title={__('Open the menu')}
            data-test="open-menu"
            aria-expanded={overlayOpen}
            onClick={() => setOverlayOpen(!overlayOpen)}
        >
            <PanelLeftOpen className="text-ink-2" />
            <span>{__('Open the menu')}</span>
        </SidebarMenuButton>
    );
}

/** Search or jump to: opens the command palette, not a second search. */
function SearchButton() {
    return (
        <SidebarMenu className="px-3 pb-2 group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:px-0">
            <SidebarMenuItem>
                <SidebarMenuButton
                    type="button"
                    data-test="palette-button"
                    aria-keyshortcuts="Control+K Meta+K"
                    tooltip={{ children: __('Search or jump to') }}
                    onClick={() =>
                        window.dispatchEvent(new Event('teme:palette'))
                    }
                    className="bg-surface-3 text-ink-3 hover:bg-surface-4 font-normal"
                >
                    <Search />
                    <span className="flex-1">{__('Search or jump to')}</span>
                    <Kbd className="group-data-[collapsible=icon]:hidden">
                        {isMac() ? __('⌘K') : __('Ctrl K')}
                    </Kbd>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}

export function AppSidebar() {
    // The menu comes from the server's registry, already filtered to what
    // this person may open and sorted (NavigationServiceProvider).
    const { nav } = usePage().props;
    const { width } = useSidebar();
    const [personalising, setPersonalising] = useState(false);

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader className="gap-0 p-0">
                <SidebarBrand />
                <SearchButton />
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={nav} />
            </SidebarContent>

            <SidebarFooter className="px-3 py-2">
                <SidebarMenu className="flex-row items-center group-data-[collapsible=icon]:flex-col">
                    <SidebarMenuItem className="min-w-0 flex-1">
                        <SidebarMenuButton
                            asChild
                            className={footRow}
                            tooltip={{ children: 'View site' }}
                        >
                            <a
                                href={toUrl(home())}
                                target="_blank"
                                rel="noopener noreferrer"
                                data-test="view-site"
                            >
                                <Globe className="text-ink-2" />
                                <span>
                                    View site
                                    <span className="sr-only">
                                        , opens in a new tab
                                    </span>
                                </span>
                            </a>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <PersonaliseMenuDialog
                            nav={nav}
                            open={personalising}
                            onOpenChange={setPersonalising}
                            trigger={
                                <SidebarMenuButton
                                    type="button"
                                    className={footIcon}
                                    title={__('Customise menu')}
                                    data-test="personalise-menu"
                                >
                                    <SlidersHorizontal />
                                    <span>{__('Customise menu')}</span>
                                </SidebarMenuButton>
                            }
                        />
                    </SidebarMenuItem>
                    {width === 'wide' && (
                        <SidebarMenuItem>
                            <FoldMenu className={footIcon} />
                        </SidebarMenuItem>
                    )}
                    {width === 'compact' && (
                        <SidebarMenuItem>
                            <OpenMenu className={footIcon} />
                        </SidebarMenuItem>
                    )}
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}
