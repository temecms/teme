import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import RequestUpdateController from '@/actions/App/Http/Admin/Tools/Updates/RequestUpdateController';
import { useAsk } from '@/components/extensions/use-ask';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { __ } from '@/lib/i18n';
import { show as showSettings } from '@/routes/settings';

/** A command or a setting's name, as it is typed. */
export function Code({ children }: { children: ReactNode }) {
    return <code className="bg-surface-2 rounded-sm px-1">{children}</code>;
}

/**
 * A translated sentence with commands or settings' names in it: each `:name`
 * the words hold is drawn as `Code`, so the whole sentence stays one line to
 * translate.
 */
export function WithCode({
    words,
    codes,
}: {
    words: string;
    codes: Record<string, string>;
}) {
    return (
        <>
            {words
                .split(/(:[A-Za-z]+)/)
                .map((part, at) =>
                    part.startsWith(':') && part.slice(1) in codes ? (
                        <Code key={at}>{codes[part.slice(1)]}</Code>
                    ) : (
                        <Fragment key={at}>{part}</Fragment>
                    ),
                )}
        </>
    );
}

/**
 * A sentence with "Settings › Updates" in it, as the updater's refusals name
 * the page, made a link to that page (issue 534).
 */
export function WithSettingsLink({ words }: { words: string }) {
    const page = __('Settings › Updates');

    return (
        <>
            {words.split(page).map((part, at) => (
                <Fragment key={at}>
                    {at > 0 && (
                        <TextLink href={showSettings({ group: 'updates' })}>
                            {page}
                        </TextLink>
                    )}
                    {part}
                </Fragment>
            ))}
        </>
    );
}

/** Asks for an update or a roll back: says what will happen first, then for the password in place when it isn't recent. */
export function AskForUpdate({
    version,
    kind,
    label,
    variant = 'default',
    disabled = false,
    withoutBackup = false,
    describedBy,
    testId,
}: {
    version: string;
    kind: 'update' | 'rollback';
    label: string;
    variant?: 'default' | 'outline';
    disabled?: boolean;
    /** Whether no backup comes first, which the question then says. */
    withoutBackup?: boolean;
    describedBy?: string;
    testId: string;
}) {
    const [open, setOpen] = useState(false);
    const { ask, busy, password } = useAsk(
        __('Updating Teme asks for your password.'),
    );
    const back = kind === 'rollback';

    return (
        <>
            <Button
                type="button"
                data-test={testId}
                variant={variant}
                disabled={disabled || busy}
                aria-describedby={describedBy}
                onClick={() => setOpen(true)}
            >
                {label}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {back
                                ? __('Go back to Teme :version?', { version })
                                : __('Update to Teme :version?', { version })}
                        </DialogTitle>
                        <DialogDescription>
                            {back
                                ? __(
                                      'Your content stays. The site restarts, so readers can’t open it for part of about three minutes.',
                                  )
                                : withoutBackup
                                  ? __(
                                        'Your site won’t be backed up first. It restarts, so readers can’t open it for part of about three minutes.',
                                    )
                                  : __(
                                        'The site restarts, so readers can’t open it for part of about three minutes.',
                                    )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setOpen(false)}
                        >
                            {__('Cancel')}
                        </Button>
                        <Button
                            type="button"
                            data-test="update-confirm"
                            onClick={() => {
                                setOpen(false);
                                ask({
                                    url: RequestUpdateController.url(),
                                    data: { version, kind },
                                });
                            }}
                        >
                            {back
                                ? __('Go back')
                                : withoutBackup
                                  ? __('Update without a backup')
                                  : __('Update now')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            {password}
        </>
    );
}
