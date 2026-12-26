import { useEffect, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { cn } from '@/lib/utils';

/** The list at the side, as wide as a Settings page's. */
const COLUMNS = {
    '--settings-cols': '200px minmax(0, 1fr)',
} as CSSProperties;

export type SettingsSection = {
    title: string;
    /** The settings it holds, to open the one a problem or a search lands in. */
    keys: string[];
    /** Whether any of it shows: a section whose conditions hide it all has no tab. */
    shown: boolean;
    body: ReactNode;
};

/** The setting an error's or an address's name points at. */
const keyOf = (name: string): string =>
    name.replace(/^(?:values|secrets)\./, '').split('.')[0];

/**
 * A plugin's settings one section at a time (issue 1758): the sections as a
 * list at the side from 1024px, or as a row above where the plugin's pages
 * already stand at the side. Every section stays in the form, so one save
 * keeps them all; a problem opens the section that holds it, and so does a
 * setting found by its name.
 */
export function SettingsSections({
    label,
    sections,
    errors,
    beside,
}: {
    label: string;
    sections: SettingsSection[];
    errors: Record<string, string>;
    /** Whether there is room for the list at the side. */
    beside: boolean;
}) {
    const holding = (names: string[]): number =>
        sections.findIndex((section) =>
            names.some((name) => section.keys.includes(keyOf(name))),
        );
    const [open, setOpen] = useState(() => {
        const found =
            typeof window === 'undefined'
                ? -1
                : holding([
                      decodeURIComponent(window.location.hash).replace(
                          /^#field-/,
                          '',
                      ),
                  ]);

        return found === -1 ? 0 : found;
    });
    const problems = Object.keys(errors).join(' ');

    useEffect(() => {
        const names = problems.split(' ').filter((name) => name !== '');

        if (
            names.length > 0 &&
            !names.some((name) => sections[open]?.keys.includes(keyOf(name)))
        ) {
            const found = holding(names);

            if (found !== -1) {
                setOpen(found);
            }
        }
        // Only a new answer from the server moves the person.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [problems]);

    const current = sections[open]?.shown
        ? open
        : Math.max(
              0,
              sections.findIndex((section) => section.shown),
          );

    return (
        <Tabs
            value={String(current)}
            onValueChange={(next) => setOpen(Number(next))}
            orientation={beside ? 'vertical' : 'horizontal'}
            className={cn(
                beside && 'lg:grid-cols-(--settings-cols) lg:gap-8',
                'items-start',
            )}
            style={COLUMNS}
            data-test="settings-parts"
        >
            <TabsList
                aria-label={label}
                className={cn(
                    'flex-wrap',
                    beside && 'lg:sticky lg:top-4 lg:grid lg:gap-0.5',
                )}
            >
                {sections.map((section, index) => (
                    <TabsTrigger
                        key={`${index}-${section.title}`}
                        value={String(index)}
                        hidden={!section.shown}
                        className={cn(
                            !section.shown && 'hidden',
                            beside &&
                                'lg:h-auto lg:min-h-(--ctl-h) lg:py-2 lg:text-start lg:whitespace-normal',
                        )}
                    >
                        {section.title}
                    </TabsTrigger>
                ))}
            </TabsList>
            <div className="min-w-0">
                {sections.map((section, index) => (
                    <TabsContent
                        key={`${index}-${section.title}`}
                        value={String(index)}
                        forceMount
                        className="data-[state=inactive]:hidden"
                        // The browser names a field it refuses only where it can be seen.
                        onInvalidCapture={(event) => {
                            const first = event.currentTarget
                                .closest('form')
                                ?.querySelector(
                                    'input:invalid, select:invalid, textarea:invalid',
                                );

                            if (
                                first != null &&
                                event.currentTarget.contains(first)
                            ) {
                                setOpen(index);
                            }
                        }}
                    >
                        {section.body}
                    </TabsContent>
                ))}
            </div>
        </Tabs>
    );
}
