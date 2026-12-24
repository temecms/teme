import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SpotPanel } from '@/components/plugins/plugin-spots';
import type {
    PluginPartEntry,
    ScreenPartProps,
} from '@/components/plugins/spot-props';

/**
 * The parts plugins add to the screen that is open, whichever it is (issue
 * 1362): above it, under it, or beside it from 1280px, where there is room,
 * and under it on a narrower window. A screen with none is drawn as it is.
 */
export function ScreenParts({ children }: { children: ReactNode }) {
    const parts = usePage().props.pluginSpots?.['any-screen'] ?? [];
    const at = (position: PluginPartEntry['at']) =>
        parts
            .filter((part) => part.at === position)
            .map((part) => (
                <SpotPanel<ScreenPartProps>
                    key={`${part.code}:${part.id}`}
                    spot={part}
                    given={{ screen: part.screen }}
                />
            ));
    const [top, bottom, side] = [at('top'), at('bottom'), at('side')];
    const frame =
        'mx-auto grid w-full max-w-(--page-max) gap-4 px-8 max-md:px-4';

    return (
        <>
            {top.length > 0 && (
                <div className={`${frame} pt-2 pb-4`}>{top}</div>
            )}
            {side.length > 0 ? (
                <div className="xl:flex xl:items-start">
                    <div className="min-w-0 flex-1">{children}</div>
                    <aside className="grid gap-4 px-8 pt-2 pb-8 max-md:px-4 xl:w-80 xl:shrink-0 xl:ps-0">
                        {side}
                    </aside>
                </div>
            ) : (
                children
            )}
            {bottom.length > 0 && (
                <div className={`${frame} pb-16`}>{bottom}</div>
            )}
        </>
    );
}
