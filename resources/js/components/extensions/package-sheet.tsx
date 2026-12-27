import { Check, Info } from 'lucide-react';
import type { RequestPayload } from '@inertiajs/core';
import { noteLines } from '@/components/extensions/words';
import { ResponsiveSheetContent } from '@/components/patterns/responsive-sheet';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { PluginIcon } from '@/components/ui/plugin-icon';
import { ScrollArea } from '@/components/ui/scroll-area';
import {
    Sheet,
    SheetBody,
    SheetClose,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { __ } from '@/lib/i18n';

/** A plugin that can be installed, wherever it was read from. */
export type Offer = {
    name: string;
    label: string;
    summary: string;
    author: string;
    version: string;
    icon: string | null;
    permissions: string[];
    screenshots: { url: string; caption: string }[];
    /** What changed in this version (Markdown), or null when nobody says. */
    changes: string | null;
    links: { words: string; href: string }[];
    /** Said above it when the directory hasn't checked it. */
    note: string | null;
    /** What asking for it sends, and where. */
    url: string;
    data: RequestPayload;
};

/**
 * One plugin before it is installed (issue 1374): what it does, its
 * pictures, what it may do and what is new, then one button.
 */
export function PackageSheet({
    offer,
    error,
    open,
    installed,
    busy,
    onClose,
    onInstall,
}: {
    /** Null while it is read. */
    offer: Offer | null;
    error: string | null;
    open: boolean;
    /** The version installed now, or null. */
    installed: string | null;
    busy: boolean;
    onClose: () => void;
    onInstall: (offer: Offer) => void;
}) {
    const news = offer?.changes ? noteLines(offer.changes) : [];

    return (
        <Sheet open={open} onOpenChange={(next) => !next && onClose()}>
            <ResponsiveSheetContent data-test="package-sheet">
                <SheetHeader>
                    <SheetTitle>{offer?.label ?? __('Reading it…')}</SheetTitle>
                    <SheetDescription className="sr-only">
                        {__('What it does, what it may do, and what is new.')}
                    </SheetDescription>
                </SheetHeader>
                <SheetBody className="gap-5" label={offer?.label ?? ''}>
                    {error !== null && <Notice tone="danger">{error}</Notice>}
                    {offer !== null && (
                        <>
                            <div className="flex items-center gap-3">
                                <PluginIcon
                                    name={offer.label}
                                    src={offer.icon}
                                    size={56}
                                />
                                <div className="grid min-w-0 gap-1">
                                    <p className="break-words">
                                        {offer.summary}
                                    </p>
                                    <p className="text-small text-ink-2">
                                        {offer.author === ''
                                            ? __('Version :version', {
                                                  version: offer.version,
                                              })
                                            : __(
                                                  'By :author · Version :version',
                                                  {
                                                      author: offer.author,
                                                      version: offer.version,
                                                  },
                                              )}
                                    </p>
                                </div>
                            </div>
                            {offer.note !== null && (
                                <p
                                    className="text-small text-ink-2 flex gap-2"
                                    data-test="package-note"
                                >
                                    <Info
                                        aria-hidden="true"
                                        className="mt-1 size-4 shrink-0"
                                    />
                                    {offer.note}
                                </p>
                            )}
                            {offer.screenshots.length > 0 && (
                                <ScrollArea
                                    axis="x"
                                    label={__('Screenshots')}
                                    // The panel's grid would shrink a scrolling row to a sliver (issue 1849).
                                    className="min-h-fit"
                                    data-test="package-screenshots"
                                >
                                    <ul className="flex min-w-0 gap-3 pb-1">
                                        {offer.screenshots.map((shot) => (
                                            <li
                                                key={shot.url}
                                                className="w-64 shrink-0"
                                            >
                                                <img
                                                    src={shot.url}
                                                    alt={
                                                        shot.caption ||
                                                        __(
                                                            'A screenshot of :name',
                                                            {
                                                                name: offer.label,
                                                            },
                                                        )
                                                    }
                                                    loading="lazy"
                                                    className="border-line aspect-video w-full rounded-md border object-cover"
                                                />
                                            </li>
                                        ))}
                                    </ul>
                                </ScrollArea>
                            )}
                            <section className="grid gap-2">
                                <h3 className="text-body font-semibold">
                                    {__('What it may do')}
                                </h3>
                                {offer.permissions.length === 0 ? (
                                    <p className="text-ink-2">
                                        {__('It asks for nothing special.')}
                                    </p>
                                ) : (
                                    <ul
                                        className="grid gap-2"
                                        data-test="package-permissions"
                                    >
                                        {offer.permissions.map((words) => (
                                            <li
                                                key={words}
                                                className="flex gap-2"
                                            >
                                                <Check
                                                    aria-hidden="true"
                                                    className="text-ok-ink mt-1 size-4 shrink-0"
                                                />
                                                <span className="min-w-0 break-words">
                                                    {words}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                            {news.length > 0 && (
                                <section className="grid gap-2">
                                    <h3 className="text-body font-semibold">
                                        {__('What’s new in :version', {
                                            version: offer.version,
                                        })}
                                    </h3>
                                    <ul className="list-disc ps-5">
                                        {news.map((line, index) => (
                                            <li key={index}>{line}</li>
                                        ))}
                                    </ul>
                                </section>
                            )}
                            {offer.links.length > 0 && (
                                <p className="flex flex-wrap gap-x-4 gap-y-1">
                                    {offer.links.map((link) => (
                                        <a
                                            key={link.href}
                                            href={link.href}
                                            target="_blank"
                                            rel="noreferrer noopener"
                                            className="text-accent-ink underline underline-offset-2"
                                        >
                                            {link.words}
                                        </a>
                                    ))}
                                </p>
                            )}
                        </>
                    )}
                </SheetBody>
                <SheetFooter>
                    <SheetClose asChild>
                        <Button type="button" variant="neutral">
                            {__('Close')}
                        </Button>
                    </SheetClose>
                    {offer !== null && (
                        <Button
                            type="button"
                            loading={busy}
                            disabled={installed === offer.version}
                            data-test="package-install"
                            onClick={() => onInstall(offer)}
                        >
                            {installed === null
                                ? __('Install :name', { name: offer.label })
                                : installed === offer.version
                                  ? __('Installed')
                                  : __('Replace :version', {
                                        version: installed,
                                    })}
                        </Button>
                    )}
                </SheetFooter>
            </ResponsiveSheetContent>
        </Sheet>
    );
}
