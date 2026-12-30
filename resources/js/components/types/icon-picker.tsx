import { useMemo, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __ } from '@/lib/i18n';
import { lucideIcons, squashedName } from '@/lib/lucide-icons';

/** Half the window tall at most, as many 44-wide buttons across as fit. */
const ICON_GRID = {
    '--icons-h': '50vh',
    '--icons-cols': 'repeat(auto-fill, minmax(44px, 1fr))',
} as CSSProperties;

/**
 * Every Lucide icon, by name, for a type's menu icon or an item of the
 * site's own menus. Loaded the first time Change icon is pressed.
 */
export default function IconPicker({
    open,
    onOpenChange,
    value,
    onChoose,
    description,
    usual,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    value: string;
    onChoose: (name: string) => void;
    /** Where the icon will show; beside a type's name when not given. */
    description?: string;
    /** The icons to show before anything is typed; every icon, from A, when not given. */
    usual?: string[];
}) {
    const [search, setSearch] = useState('');
    // The button that opened it, which gets the focus back: the dialog has no trigger of its own to give it to.
    const opener = useRef<HTMLElement | null>(null);
    // Hyphens and spaces aside, so "arrow down" and "arrow-down-0-1" both find arrow-down01.
    const query = squashedName(search.replace(/\s+/g, ''));
    const chosen = squashedName(value);
    const matches = useMemo(() => {
        if (query !== '') {
            return lucideIcons.filter(({ name }) =>
                squashedName(name).includes(query),
            );
        }

        return usual === undefined
            ? lucideIcons
            : usual.flatMap((name) =>
                  lucideIcons.filter((icon) => icon.name === name),
              );
    }, [query, usual]);
    const shown = matches.slice(0, 120);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                className="sm:max-w-xl"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    opener.current?.focus();
                }}
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    opener.current =
                        document.activeElement instanceof HTMLElement
                            ? document.activeElement
                            : null;
                    document.getElementById('icon-search')?.focus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>{__('Choose an icon')}</DialogTitle>
                    <DialogDescription>
                        {description ??
                            __(
                                'Every Lucide icon, by name. It shows beside the type’s name in the menu.',
                            )}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-2">
                    <Label htmlFor="icon-search">{__('Search icons')}</Label>
                    <Input
                        id="icon-search"
                        value={search}
                        autoComplete="off"
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </div>

                <p aria-live="polite" className="text-small text-ink-2">
                    {usual !== undefined && query === ''
                        ? __(
                              'Often used in menus. Type a word to search every icon.',
                          )
                        : countLine(matches.length, search.trim())}
                </p>

                <ScrollArea className="max-h-(--icons-h)" style={ICON_GRID}>
                    <div className="grid grid-cols-(--icons-cols) gap-1">
                        {shown.map(({ name, Icon }) => (
                            <Button
                                key={name}
                                type="button"
                                variant="neutral"
                                aria-label={name}
                                aria-pressed={squashedName(name) === chosen}
                                className="size-11 p-0"
                                onClick={() => {
                                    onChoose(name);
                                    onOpenChange(false);
                                }}
                            >
                                <Icon className="size-6" />
                            </Button>
                        ))}
                    </div>
                </ScrollArea>
            </DialogContent>
        </Dialog>
    );
}

/** How many names the search found, with a thousands comma. */
function countLine(matches: number, search: string): string {
    if (matches === 0) {
        return `No icon’s name has “${search}” in it.`;
    }

    if (matches === 1) {
        return '1 icon matches.';
    }

    const count = matches.toLocaleString('en-GB');

    if (matches > 120) {
        return `${count} icons match. The first 120 are shown: type more of a name to narrow them.`;
    }

    return `${count} icons match.`;
}
