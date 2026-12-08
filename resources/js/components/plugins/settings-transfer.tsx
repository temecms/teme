import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { post } from '@/components/editor/editor-http';
import { FreshPasswordInline } from '@/components/patterns/fresh-password';
import { ResponsiveSheetContent } from '@/components/patterns/responsive-sheet';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import {
    Sheet,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { __ } from '@/lib/i18n';
import type { PluginTransfer } from '@/types';

/** What the server answers for a file: what applying it would change. */
type Preview = {
    version: number;
    new: { key: string; label: string; to: unknown }[];
    changed: { key: string; label: string; from: unknown; to: unknown }[];
    unchanged: { key: string; label: string }[];
    unmatched: { key: string; label: string; names: string[] }[];
    leftOut: string[];
};

/** A value as a person reads it in the preview. */
function shown(value: unknown): string {
    if (
        value === null ||
        value === '' ||
        (Array.isArray(value) && value.length === 0)
    ) {
        return __('empty');
    }

    if (typeof value === 'boolean') {
        return value ? __('on') : __('off');
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return `${value as string | number}`;
}

/**
 * A plugin's settings to and from a file: Export settings downloads it, and
 * Import settings opens a side sheet that checks the file, shows what would
 * be new, changed and unchanged, and applies it only on Apply. Secrets never
 * travel in a file.
 */
export function SettingsTransfer({ transfer }: { transfer: PluginTransfer }) {
    // A plugin's own link to Import settings leads here with ?import=1, and the sheet opens at once.
    const opened = usePage().url.includes('import=1');
    const [open, setOpen] = useState(opened);
    const [text, setText] = useState<string | null>(null);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const chooser = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (opened) {
            setOpen(true);
        }
    }, [opened]);

    const reset = () => {
        setText(null);
        setPreview(null);
        setProblem(null);
    };

    const choose = async (file: File | undefined) => {
        reset();

        if (file === undefined) {
            return;
        }

        const content = await file.text();
        setBusy(true);

        try {
            const answer = await post(transfer.preview, { json: content });

            if (answer.status === 200) {
                setText(content);
                setPreview(answer.body as unknown as Preview);
            } else {
                setProblem(
                    typeof answer.body.message === 'string'
                        ? answer.body.message
                        : __('That file couldn’t be read.'),
                );
            }
        } finally {
            setBusy(false);
        }
    };

    const apply = async () => {
        if (text === null || preview === null) {
            return;
        }

        setBusy(true);

        try {
            const answer = await post(transfer.apply, {
                json: text,
                expected_version: preview.version,
            });

            if (answer.status === 423) {
                setConfirming(true);

                return;
            }

            if (answer.status === 200) {
                toast.success(__('Settings imported.'));
                setOpen(false);
                reset();
                router.reload();

                return;
            }

            setProblem(
                typeof answer.body.message === 'string'
                    ? answer.body.message
                    : __(
                          'The settings couldn’t be imported. Nothing was changed.',
                      ),
            );
        } finally {
            setBusy(false);
        }
    };

    const nothing =
        preview !== null &&
        preview.new.length === 0 &&
        preview.changed.length === 0;

    return (
        <>
            {transfer.onPage && (
                <>
                    <Button asChild variant="secondary" size="sm">
                        <a href={transfer.export} data-test="settings-export">
                            {__('Export settings')}
                        </a>
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        data-test="settings-import"
                        onClick={() => setOpen(true)}
                    >
                        {__('Import settings')}
                    </Button>
                </>
            )}
            <Sheet
                open={open}
                onOpenChange={(next) => {
                    setOpen(next);

                    if (!next) {
                        reset();
                    }
                }}
            >
                <ResponsiveSheetContent data-test="settings-import-sheet">
                    <SheetHeader>
                        <SheetTitle>{__('Import settings')}</SheetTitle>
                        <SheetDescription>
                            {__(
                                'Choose a settings file exported from this plugin. You see what it would change before anything is saved.',
                            )}
                        </SheetDescription>
                    </SheetHeader>
                    <div className="grid flex-1 content-start gap-4 px-4">
                        <input
                            ref={chooser}
                            type="file"
                            accept="application/json,.json"
                            aria-label={__('Settings file')}
                            data-test="settings-import-file"
                            onChange={(event) =>
                                void choose(event.target.files?.[0])
                            }
                        />
                        {problem !== null && (
                            <Notice tone="danger" role="alert">
                                <p>{problem}</p>
                            </Notice>
                        )}
                        {preview !== null && (
                            <div
                                className="grid gap-4"
                                data-test="settings-import-preview"
                            >
                                <section aria-label={__('New')}>
                                    <h3 className="text-body font-medium">
                                        {__('New')} ({preview.new.length})
                                    </h3>
                                    <ul className="text-small grid gap-1">
                                        {preview.new.map((row) => (
                                            <li key={row.key}>
                                                <span className="text-ink-2">
                                                    {row.label}
                                                </span>{' '}
                                                {shown(row.to)}
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                                <section aria-label={__('Changed')}>
                                    <h3 className="text-body font-medium">
                                        {__('Changed')} (
                                        {preview.changed.length})
                                    </h3>
                                    <ul className="text-small grid gap-1">
                                        {preview.changed.map((row) => (
                                            <li key={row.key}>
                                                <span className="text-ink-2">
                                                    {row.label}
                                                </span>{' '}
                                                {shown(row.from)} →{' '}
                                                {shown(row.to)}
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                                <section aria-label={__('Unchanged')}>
                                    <h3 className="text-body font-medium">
                                        {__('Unchanged')} (
                                        {preview.unchanged.length})
                                    </h3>
                                    <p className="text-small text-ink-3">
                                        {preview.unchanged
                                            .map((row) => row.label)
                                            .join(', ')}
                                    </p>
                                </section>
                                {preview.unmatched.length > 0 && (
                                    <Notice
                                        tone="warn"
                                        data-test="settings-import-unmatched"
                                    >
                                        <p>
                                            {__(
                                                'Left as they were, because this site has no match:',
                                            )}{' '}
                                            {preview.unmatched
                                                .map(
                                                    (row) =>
                                                        `${row.label} (${row.names.join(', ')})`,
                                                )
                                                .join('; ')}
                                        </p>
                                    </Notice>
                                )}
                                {preview.leftOut.length > 0 && (
                                    <p className="text-caption text-ink-3">
                                        {__(
                                            'Left out: :keys. Secrets never travel in a file.',
                                            {
                                                keys: preview.leftOut.join(
                                                    ', ',
                                                ),
                                            },
                                        )}
                                    </p>
                                )}
                                {nothing && (
                                    <p className="text-small text-ink-2">
                                        {__('This file changes nothing here.')}
                                    </p>
                                )}
                            </div>
                        )}
                        {confirming && (
                            <FreshPasswordInline
                                open={confirming}
                                onOpenChange={setConfirming}
                                title={__('Confirm your password')}
                                text={__(
                                    'Type your password to carry on. What you chose stays here.',
                                )}
                                onConfirmed={() => void apply()}
                            />
                        )}
                    </div>
                    <SheetFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setOpen(false)}
                        >
                            {__('Cancel')}
                        </Button>
                        <Button
                            type="button"
                            loading={busy}
                            disabled={preview === null || nothing}
                            data-test="settings-import-apply"
                            onClick={() => void apply()}
                        >
                            {__('Apply')}
                        </Button>
                    </SheetFooter>
                </ResponsiveSheetContent>
            </Sheet>
        </>
    );
}
