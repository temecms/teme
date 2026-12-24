import { Head, router, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import PluginSlotsController from '@/actions/App/Http/Admin/PluginSlotsController';
import { Page } from '@/components/patterns/page';
import { PluginSpot } from '@/components/plugins/plugin-spot';
import type {
    PluginScreenEntry,
    ScreenPartProps,
} from '@/components/plugins/spot-props';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Notice } from '@/components/ui/notice';
import { PluginMark } from '@/components/ui/plugin-mark';
import { TextButton } from '@/components/ui/text-button';
import { __ } from '@/lib/i18n';

/** Gives the screen back to Teme for everyone, and stays on it. */
function giveBack(entry: PluginScreenEntry): void {
    router.post(PluginSlotsController.choose.url({ slot: entry.slot }), {
        plugin: '',
        stay: true,
    });
}

/** The line at the top of the screen that says who draws it, or why Teme does. */
function Bar({ children }: { children: ReactNode }) {
    return (
        <div className="mx-auto w-full max-w-(--page-max) px-8 pt-2 pb-2 max-md:px-4">
            {children}
        </div>
    );
}

/** The document's and the breadcrumb's name, which Teme's own screen would give. */
function Named({ title }: { title: string }) {
    setLayoutProps({ breadcrumbs: [{ title, href: '#' }] });

    return <Head title={title} />;
}

/**
 * The screen that is open, drawn by a plugin where an administrator chose its
 * version (issue 1362). Teme's own was loaded with the page all the same, so
 * it is there at once when the plugin's breaks, and whenever a person asks
 * for it; what each person may do is checked where it always is.
 */
function Version({
    entry,
    children,
}: {
    entry: PluginScreenEntry;
    children: ReactNode;
}) {
    const [once, setOnce] = useState(false);

    if (once) {
        return (
            <>
                <Bar>
                    <p className="text-small text-ink-2 flex flex-wrap items-center gap-x-2">
                        {__(
                            'You’re looking at Teme’s own screen, just this once.',
                        )}
                        <TextButton
                            data-test="screen-back"
                            onClick={() => setOnce(false)}
                        >
                            {__('Back to :plugin', { plugin: entry.plugin })}
                        </TextButton>
                    </p>
                </Bar>
                {children}
            </>
        );
    }

    return (
        <PluginSpot<ScreenPartProps>
            spot={entry}
            given={{ screen: entry.screen }}
            failure=""
            frame={(drawn) => (
                <>
                    <Named title={entry.title} />
                    <Bar>
                        <p
                            data-test="screen-by"
                            className="text-small text-ink-2 flex flex-wrap items-center gap-x-2"
                        >
                            <PluginMark name={entry.plugin} />
                            {__('draws this screen.')}
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <TextButton data-test="screen-instead">
                                        {__('Use Teme’s instead')}
                                    </TextButton>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="start">
                                    <DropdownMenuItem
                                        onSelect={() => setOnce(true)}
                                    >
                                        {__('Just this once')}
                                    </DropdownMenuItem>
                                    {entry.canChoose && (
                                        <DropdownMenuItem
                                            onSelect={() => giveBack(entry)}
                                        >
                                            {__('For everyone, from now on')}
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </p>
                    </Bar>
                    <Page>{drawn}</Page>
                </>
            )}
            instead={(retry) => (
                <>
                    <Bar>
                        <Notice
                            tone="warn"
                            role="status"
                            data-test="screen-failed"
                            title={__(
                                ':plugin couldn’t show this screen, so this is Teme’s own.',
                                { plugin: entry.plugin },
                            )}
                            action={
                                <div className="flex flex-wrap gap-2">
                                    <Button size="sm" onClick={retry}>
                                        {__('Try again')}
                                    </Button>
                                    {entry.canChoose && (
                                        <Button
                                            size="sm"
                                            variant="neutral"
                                            data-test="screen-stop"
                                            onClick={() => giveBack(entry)}
                                        >
                                            {__('Stop using it')}
                                        </Button>
                                    )}
                                </div>
                            }
                        >
                            {__('Nothing was changed or lost.')}
                        </Notice>
                    </Bar>
                    {children}
                </>
            )}
        />
    );
}

/** The page as Teme draws it, unless a plugin's version of this screen was chosen. */
export function ScreenVersion({ children }: { children: ReactNode }) {
    const entry = usePage().props.pluginSpots?.screen?.[0];

    return entry === undefined ? (
        children
    ) : (
        <Version key={`${entry.slot}:${entry.code}`} entry={entry}>
            {children}
        </Version>
    );
}
