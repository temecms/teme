import { router } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { EmailDraft } from '@/components/email/email-fields';
import { refusalLine, send } from '@/components/editor/editor-http';
import { SettingsPanel } from '@/components/fields/settings-panel';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';
import { test as testEmail } from '@/routes/settings/email';
import type { EmailTestResult } from '@/types';

/** The first message for each field a refused test names. */
function firstOf(errors: unknown): Record<string, string> {
    return Object.fromEntries(
        Object.entries((errors ?? {}) as Record<string, string[]>).map(
            ([field, messages]) => [field, messages[0] ?? ''],
        ),
    );
}

/** Sends a test to the person's own address with what is on the page, and says how it went. */
export function EmailTest({
    me,
    draft,
    onMissing,
}: {
    me: string;
    /** What is on the page; null where the server says how email is sent. */
    draft: EmailDraft | null;
    /** Told what must be filled in first, by field. */
    onMissing?: (missing: Record<string, string>) => void;
}) {
    const [sending, setSending] = useState(false);
    const [result, setResult] = useState<EmailTestResult | null>(null);
    const said = useRef<HTMLDivElement>(null);

    // Clear of the save bar, which floats over the page's foot.
    useEffect(() => {
        if (result !== null) {
            said.current?.scrollIntoView({ block: 'center' });
        }
    }, [result]);

    const lost = (title: string): EmailTestResult => ({
        ok: false,
        title,
        words: __('Nothing was changed. Try again in a moment.'),
        answer: null,
    });

    const run = async () => {
        setSending(true);
        setResult(null);

        try {
            const { password = '', ...values } = draft ?? {};
            const answer = await send(testEmail(), {
                values,
                secrets: { password },
            });

            if (answer.status === 422) {
                const missing = firstOf(answer.body.errors);
                onMissing?.(missing);
                setResult({
                    ok: false,
                    title: __('Something is missing'),
                    words: __(
                        'Put right what is marked above, then try again.',
                    ),
                    answer: null,
                });
            } else if (answer.status === 200) {
                setResult(answer.body as unknown as EmailTestResult);
                router.reload({ only: ['lastTest'] });
            } else {
                setResult(
                    lost(
                        refusalLine(
                            answer,
                            __('The site couldn’t send a test'),
                        ),
                    ),
                );
            }
        } catch {
            setResult(lost(__('The site didn’t answer')));
        } finally {
            setSending(false);
        }
    };

    return (
        <SettingsPanel
            as="section"
            title={__('Send a test')}
            description={
                draft === null
                    ? __('To your own address, :address.', { address: me })
                    : __(
                          'To your own address, :address. It uses what is on this page now, saved or not.',
                          { address: me },
                      )
            }
        >
            <Button
                type="button"
                variant="secondary"
                className="justify-self-start"
                loading={sending}
                data-test="email-test"
                onClick={() => void run()}
            >
                {sending
                    ? __('Asking the mail server…')
                    : __('Send a test email')}
            </Button>
            <div role="status" ref={said} hidden={result === null}>
                {result !== null && (
                    <Notice
                        tone={result.ok ? 'ok' : 'danger'}
                        title={result.title}
                        data-test="email-result"
                    >
                        <p>{result.words}</p>
                        {result.answer !== null && (
                            <Collapsible className="mt-2">
                                <CollapsibleTrigger className="text-small group focus-visible:outline-ring flex cursor-pointer items-center gap-1 rounded-md font-medium underline outline-none focus-visible:outline-2 focus-visible:outline-offset-2">
                                    {__('What the mail server said')}
                                    <ChevronDown
                                        aria-hidden="true"
                                        className="size-4 transition-transform group-data-[state=open]:rotate-180"
                                    />
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <code className="text-small mt-1 block break-words">
                                        {result.answer}
                                    </code>
                                </CollapsibleContent>
                            </Collapsible>
                        )}
                    </Notice>
                )}
            </div>
        </SettingsPanel>
    );
}
