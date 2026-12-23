import { copyText } from '@/lib/clipboard';
import { toast } from 'sonner';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';

/** How long "Copied" stays on the button, in milliseconds. */
const COPIED_FOR = 2000;

/**
 * A file's public address in a read-only box, with a Copy button beside it.
 * The button reads "Copied" for two seconds once the address is on the clipboard.
 */
export function FileAddress({ address }: { address: string }) {
    const [copied, setCopied] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(
        () => () => {
            if (timer.current !== null) {
                clearTimeout(timer.current);
            }
        },
        [],
    );

    const copy = async () => {
        try {
            await copyText(address);
        } catch {
            toast.error(
                __('That could not be copied. Select it and copy it by hand.'),
            );

            return;
        }

        setCopied(true);

        if (timer.current !== null) {
            clearTimeout(timer.current);
        }

        timer.current = setTimeout(() => setCopied(false), COPIED_FOR);
    };

    return (
        <div className="flex gap-2" data-test="media-file-address">
            <Input
                readOnly
                value={address}
                aria-label={__('File address')}
                onFocus={(event) => event.target.select()}
                data-test="media-file-address-field"
            />
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => void copy()}
                data-test="media-file-address-copy"
            >
                {copied ? __('Copied') : __('Copy')}
            </Button>
        </div>
    );
}
