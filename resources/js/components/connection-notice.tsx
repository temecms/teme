import { Notice } from '@/components/ui/notice';
import {
    type ConnectionState,
    dismissConnectionError,
    useConnectionState,
} from '@/lib/connection-recovery';
import { __ } from '@/lib/i18n';

/**
 * The calm notice for a visit Teme did not answer (lib/connection-recovery.ts),
 * drawn over the top of the admin's frame, where the raw reply used to fill
 * the screen. The form underneath keeps what was typed.
 */
export function ConnectionNotice() {
    const state = useConnectionState();

    if (state === null) {
        return null;
    }

    return (
        <div className="fixed inset-x-4 top-4 z-(--z-toast) mx-auto max-w-xl">
            {state === 'updating' ? (
                <Notice
                    data-test="connection-notice"
                    data-tone="info"
                    tone="info"
                    role="status"
                >
                    {__(
                        'TemeCMS is updating. This page carries on in a moment.',
                    )}
                </Notice>
            ) : (
                <Notice
                    data-test="connection-notice"
                    data-tone="warn"
                    tone="warn"
                    role="alert"
                    onDismiss={dismissConnectionError}
                >
                    {wordsFor(state)}
                </Notice>
            )}
        </div>
    );
}

/** What a stopped request says, by what is known about the save. */
function wordsFor(state: Exclude<ConnectionState, 'updating' | null>): string {
    switch (state) {
        case 'resave':
            return __('Check your changes and save again.');
        case 'unknown':
            return __(
                'The site didn’t answer, so this may not have saved. Check it, then try again.',
            );
        case 'session':
            return __(
                'Your session has expired, so nothing was saved. Sign in again.',
            );
        case 'wait':
            return __('Too many tries. Wait a minute, then try again.');
        case 'nothing':
            return __('Something went wrong, so nothing was saved. Try again.');
    }
}
