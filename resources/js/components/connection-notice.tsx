import { Notice } from '@/components/ui/notice';
import {
    dismissConnectionError,
    useConnectionState,
} from '@/lib/connection-recovery';
import { __ } from '@/lib/i18n';

/**
 * The calm notice for a visit Teme did not answer (lib/connection-recovery.ts):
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
            {state.kind === 'updating' ? (
                <Notice data-test="connection-notice" tone="info" role="status">
                    {__(
                        'TemeCMS is updating. This page carries on in a moment.',
                    )}
                </Notice>
            ) : (
                <Notice
                    data-test="connection-notice"
                    tone="warn"
                    role="alert"
                    onDismiss={dismissConnectionError}
                >
                    {__(
                        'Something went wrong, so nothing was saved. Try again.',
                    )}
                </Notice>
            )}
        </div>
    );
}
