import { useState } from 'react';
import type { ReactNode } from 'react';
import ExtensionsController from '@/actions/App/Http/Admin/ExtensionsController';
import { ConfirmAction } from '@/components/confirm-action';
import { useAsk } from '@/components/extensions/use-ask';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { formatDateTime } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import type {
    ExtensionKind,
    ExtensionLastChange,
    ExtensionsData,
} from '@/types';

/** What the last change did, and what undoing it does. */
function describe(change: ExtensionLastChange): string {
    const { label: name, version, before } = change;
    const when = formatDateTime(change.at);

    if (version === null) {
        return __(':name was uninstalled, :when. Version :before comes back.', {
            name,
            when,
            before: before ?? '',
        });
    }

    if (before === null) {
        return __(':name :version was installed, :when. It is taken out.', {
            name,
            version,
            when,
        });
    }

    return __(
        ':name was changed from :before to :version, :when. Version :before comes back.',
        { name, version, before, when },
    );
}

/**
 * Undo the last change… (issue 1751), for the More menu of the page the
 * change belongs to, and its question, which names what it undoes. The item
 * is null when there is nothing of this kind to go back to.
 */
export function useUndo(
    data: ExtensionsData | null,
    kind: ExtensionKind,
): { item: ReactNode; dialog: ReactNode } {
    const [asking, setAsking] = useState(false);
    const { ask, password } = useAsk();
    const change = data?.lastChange?.kind === kind ? data.lastChange : null;

    return {
        item:
            change === null ? null : (
                <DropdownMenuItem
                    data-test="extension-undo"
                    disabled={data?.open !== null}
                    onSelect={() => setAsking(true)}
                >
                    {__('Undo the last change…')}
                </DropdownMenuItem>
            ),
        dialog: (
            <>
                <ConfirmAction
                    open={asking && change !== null}
                    onOpenChange={setAsking}
                    title={__('Undo the last change?')}
                    description={change === null ? null : describe(change)}
                    confirmLabel={__('Undo it')}
                    confirmVariant="default"
                    onConfirm={() =>
                        ask({
                            url: ExtensionsController.store.url(),
                            data: { action: 'rollback', kind },
                        })
                    }
                />
                {password}
            </>
        ),
    };
}
