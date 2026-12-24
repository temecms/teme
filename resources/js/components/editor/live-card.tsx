import { Link } from '@inertiajs/react';
import { Copy, Eye, Image as ImageIcon } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Notice } from '@/components/ui/notice';
import { copyText } from '@/lib/clipboard';
import { __ } from '@/lib/i18n';

/** Why the card shows: it was just published, just scheduled, or asked for. */
export type LiveCardReason = 'published' | 'scheduled' | 'asked';

/** The places it can be shared to, each at its own sharing page. */
function sharingPlaces(
    title: string,
    address: string,
): { name: string; href: string }[] {
    const words = encodeURIComponent(title);
    const url = encodeURIComponent(address);

    return [
        { name: 'WhatsApp', href: `https://wa.me/?text=${words}%20${url}` },
        {
            name: 'Facebook',
            href: `https://www.facebook.com/sharer/sharer.php?u=${url}`,
        },
        {
            name: 'X',
            href: `https://x.com/intent/post?text=${words}&url=${url}`,
        },
        {
            name: 'LinkedIn',
            href: `https://www.linkedin.com/sharing/share-offsite/?url=${url}`,
        },
    ];
}

/**
 * What to do once an item is live (issue 1377): its picture, title and
 * address, View it, Copy link, and where to share it. A scheduled one says
 * when it goes live; one only the team may read offers no sharing.
 */
export function LiveCard({
    reason,
    onClose,
    title,
    noun,
    address,
    picture,
    goesLive,
    shareable,
    listHref,
    listLabel,
    warnings,
}: {
    /** Null while it is closed. */
    reason: LiveCardReason | null;
    onClose: () => void;
    title: string;
    /** The type's singular in lower case. */
    noun: string;
    address: string;
    /** The featured picture's address, or null. */
    picture: string | null;
    /** When a scheduled item goes live, in words. */
    goesLive: string | null;
    /** Whether anyone with the link can read it. */
    shareable: boolean;
    /** The type's list, or null for a type with none. */
    listHref: string | null;
    listLabel: string;
    /** What a plugin said as it was published; it went live all the same. */
    warnings: string[];
}) {
    const waiting = reason === 'scheduled';
    const copy = () =>
        void copyText(address).then(
            () => toast.success(__('Link copied.')),
            () =>
                toast.error(
                    __('Couldn’t copy. The address is :address', { address }),
                ),
        );

    return (
        <Dialog
            open={reason !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent data-test="live-card">
                <DialogHeader>
                    <DialogTitle>
                        {waiting
                            ? __('Your :noun is scheduled', { noun })
                            : __('Your :noun is live', { noun })}
                    </DialogTitle>
                    <DialogDescription>
                        {waiting
                            ? __('It goes live :when.', {
                                  when: goesLive ?? '',
                              })
                            : shareable
                              ? __('Readers can see it now.')
                              : __('Only the people you chose can read it.')}
                    </DialogDescription>
                </DialogHeader>
                <div className="flex items-center gap-3">
                    {picture !== null ? (
                        <img
                            src={picture}
                            alt=""
                            className="outline-img-outline h-16 w-24 shrink-0 rounded-md object-cover outline -outline-offset-1"
                        />
                    ) : (
                        <span className="bg-surface-3 text-ink-3 grid h-16 w-24 shrink-0 place-items-center rounded-md">
                            <ImageIcon aria-hidden="true" className="size-5" />
                        </span>
                    )}
                    <div className="grid min-w-0 gap-1">
                        <p className="font-semibold">{title}</p>
                        <p className="text-small text-ink-2 break-all">
                            {address.replace(/^https?:\/\//, '')}
                        </p>
                    </div>
                </div>
                {warnings.length > 0 && (
                    <Notice tone="warn" role="status">
                        {warnings.map((line) => (
                            <p key={line}>{line}</p>
                        ))}
                    </Notice>
                )}
                {!waiting && (
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="primary">
                            <a href={address} target="_blank" rel="noreferrer">
                                <Eye aria-hidden="true" />
                                {__('View it')}
                                <span className="sr-only">
                                    {__(', opens in a new tab')}
                                </span>
                            </a>
                        </Button>
                        <Button type="button" variant="neutral" onClick={copy}>
                            <Copy aria-hidden="true" />
                            {__('Copy link')}
                        </Button>
                    </div>
                )}
                {!waiting && shareable && (
                    <section
                        aria-labelledby="live-card-share"
                        className="grid gap-2"
                    >
                        <h3 id="live-card-share" className="font-semibold">
                            {__('Share it')}
                        </h3>
                        <div className="flex flex-wrap gap-2">
                            {sharingPlaces(title, address).map((place) => (
                                <Button
                                    key={place.name}
                                    asChild
                                    variant="neutral"
                                    size="sm"
                                >
                                    <a
                                        href={place.href}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        {place.name}
                                        <span className="sr-only">
                                            {__(', opens in a new tab')}
                                        </span>
                                    </a>
                                </Button>
                            ))}
                        </div>
                    </section>
                )}
                <DialogFooter>
                    {listHref !== null && (
                        <Button asChild variant="ghost">
                            <Link href={listHref}>
                                {__('Back to :list', { list: listLabel })}
                            </Link>
                        </Button>
                    )}
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            {__('Keep editing')}
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
