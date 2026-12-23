import { copyText } from '@/lib/clipboard';
import { toast } from 'sonner';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { post } from '@/components/editor/editor-http';
import { FreshPasswordInline } from '@/components/patterns/fresh-password';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';
import type { SecretStatus } from '@/types';

/**
 * A secret setting's control: its state as a pill (Saved, Not set, or Set by
 * the server) and a button that reveals the password field. The field is
 * only in the form once asked for, so a save without it keeps the secret.
 * A secret the server generates (issue 868) gets a button for a new key, which
 * is shown once, in this control, and never again.
 */
export function SecretControl({
    id,
    name,
    describedBy,
    secret,
    disabled,
    generate,
}: {
    id: string;
    name: string;
    describedBy?: string;
    secret?: SecretStatus;
    disabled?: boolean;
    /** The length of a key the server generates, and the address that makes it; null when typed in. */
    generate?: { length: number; url: string } | null;
}) {
    const [asking, setAsking] = useState(false);
    const [made, setMade] = useState<string | null>(null);
    const [generating, setGenerating] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [failed, setFailed] = useState<string | null>(null);
    const input = useRef<HTMLInputElement>(null);
    const fromServer = secret?.source === 'environment';

    useEffect(() => {
        if (asking) {
            input.current?.focus();
        }
    }, [asking]);

    const generateKey = async () => {
        if (!generate) {
            return;
        }

        setGenerating(true);
        setFailed(null);

        try {
            const reply = await post(generate.url);

            if (reply.status === 423) {
                setConfirming(true);

                return;
            }

            if (reply.status === 200 && typeof reply.body.secret === 'string') {
                setMade(reply.body.secret);
                setConfirming(false);
                router.reload({ only: ['secrets'] });

                return;
            }

            setFailed(__('The key couldn’t be generated. Try again.'));
        } finally {
            setGenerating(false);
        }
    };

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-center gap-2">
                {fromServer ? (
                    <StatusPill tone="info">
                        {__('Set by the server')}
                    </StatusPill>
                ) : secret?.isSet ? (
                    <StatusPill tone="ok">{__('Saved')}</StatusPill>
                ) : (
                    <StatusPill tone="warn">{__('Not set')}</StatusPill>
                )}
                {!asking && (
                    <Button
                        type="button"
                        id={id}
                        variant="secondary"
                        size="sm"
                        aria-describedby={describedBy}
                        disabled={disabled || fromServer}
                        onClick={() => setAsking(true)}
                    >
                        {secret?.isSet ? __('Replace key') : __('Set key')}
                    </Button>
                )}
                {generate && !fromServer && (
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        loading={generating}
                        disabled={disabled}
                        data-test="generate-secret"
                        onClick={() => void generateKey()}
                    >
                        {__('Generate a new key')}
                    </Button>
                )}
            </div>
            {generate && confirming && (
                <FreshPasswordInline
                    open={confirming}
                    onOpenChange={setConfirming}
                    title={__('Confirm your password')}
                    text={__(
                        'Type your password to carry on. What you typed stays here.',
                    )}
                    onConfirmed={() => void generateKey()}
                />
            )}
            {failed !== null && (
                <Notice tone="danger" role="alert">
                    <p>{failed}</p>
                </Notice>
            )}
            {made !== null && (
                <div className="grid gap-2">
                    <Notice tone="info">
                        <p>
                            {__(
                                'Copy this key now. It is not shown again, and reloading the page loses it.',
                            )}
                        </p>
                    </Notice>
                    <div className="flex flex-wrap items-center gap-2">
                        <Input
                            readOnly
                            value={made}
                            aria-label={__('The new key')}
                            data-test="generated-secret"
                            className="min-w-64 flex-1 font-mono"
                            onFocus={(event) => event.currentTarget.select()}
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                                void copyText(made).then(
                                    () => toast.success(__('Copied')),
                                    () =>
                                        toast.error(
                                            __(
                                                'That could not be copied. Select it and copy it by hand.',
                                            ),
                                        ),
                                );
                            }}
                        >
                            {__('Copy')}
                        </Button>
                    </div>
                </div>
            )}
            {asking && (
                <div className="flex flex-wrap items-center gap-2">
                    <Input
                        ref={input}
                        id={id}
                        aria-describedby={describedBy}
                        type="password"
                        name={name}
                        autoComplete="off"
                        spellCheck={false}
                        className="min-w-64 flex-1 font-mono"
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setAsking(false)}
                    >
                        {__('Cancel')}
                    </Button>
                </div>
            )}
            {fromServer && (
                <p className="text-caption text-ink-3">
                    {__('Provided by the server’s environment.')}
                </p>
            )}
        </div>
    );
}
