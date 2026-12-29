import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { post } from '@/components/editor/editor-http';
import { FreshPasswordInline } from '@/components/patterns/fresh-password';
import { ResponsiveSheetContent } from '@/components/patterns/responsive-sheet';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { SelectField } from '@/components/ui/select-field';
import {
    Sheet,
    SheetDescription,
    SheetBody,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { __ } from '@/lib/i18n';
import type { PluginTransfer } from '@/types';

/** One record kind's rows in the preview: what applying it would change. */
type RecordRows = {
    label: string;
    new: { key: string; to: Record<string, unknown> }[];
    changed: {
        key: string;
        changes: { field: string; label: string; from: unknown; to: unknown }[];
    }[];
    unchanged: string[];
    refused: { key: string; why: string }[];
    /** Content items this site doesn't have, by the row they sit in; the row still saves. */
    notFound: { key: string; paths: string[] }[];
};

/** What the server answers for a file: what applying it would change. */
type Preview = {
    version: number;
    hasSettings: boolean;
    new: { key: string; label: string; to: unknown }[];
    changed: { key: string; label: string; from: unknown; to: unknown }[];
    unchanged: { key: string; label: string }[];
    unmatched: { key: string; label: string; names: string[] }[];
    leftOut: string[];
    records: {
        rows: Record<string, RecordRows>;
        unmatched: { record: string; names: string[] }[];
        leftOut: Record<string, string[]>;
        stamp: string;
    } | null;
};

/** The three things a file can hold: the export's choice, named as the page draws it. */
function scopes() {
    return [
        { value: 'settings', label: __('Settings') },
        { value: 'both', label: __('Settings and records') },
        { value: 'records', label: __('Records only') },
    ];
}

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

    if (
        Array.isArray(value) &&
        value.every(
            (one) => typeof one === 'object' && one !== null && 'id' in one,
        )
    ) {
        // Content items travel as {id, path}; a person reads the address.
        return (value as { id: string; path?: string | null }[])
            .map((one) => one.path ?? one.id)
            .join(', ');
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
    const [scope, setScope] = useState('settings');
    const offersRecords = transfer.records.length > 0;
    const [text, setText] = useState<string | null>(null);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const chooser = useRef<HTMLInputElement>(null);
    const choice = useRef(0);

    useEffect(() => {
        if (opened) {
            setOpen(true);
        }
    }, [opened]);

    const reset = () => {
        setText(null);
        setPreview(null);
        setProblem(null);
        setConfirming(false);
        // An answer still on its way for an earlier file is no longer wanted.
        choice.current++;
    };

    /** However the sheet is closed, the file goes with it (issue 1700). */
    const close = () => {
        setOpen(false);
        reset();
    };

    const choose = async (file: File | undefined) => {
        reset();

        if (file === undefined) {
            return;
        }

        const mine = choice.current;
        const content = await file.text();
        setBusy(true);

        try {
            const answer = await post(transfer.preview, { json: content });

            if (mine !== choice.current) {
                return;
            }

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
                records_stamp: preview.records?.stamp ?? '',
            });

            if (answer.status === 423) {
                setConfirming(true);

                return;
            }

            if (answer.status === 200) {
                const refused =
                    (answer.body.records as { refused?: string[] } | undefined)
                        ?.refused ?? [];

                if (refused.length > 0) {
                    toast.error(refused.join(' '));
                } else {
                    toast.success(__('Settings imported.'));
                }

                close();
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

    const recordsChange = Object.values(preview?.records?.rows ?? {}).some(
        (rows) => rows.new.length > 0 || rows.changed.length > 0,
    );
    const leftOut = [
        ...(preview?.leftOut ?? []),
        ...Object.values(preview?.records?.leftOut ?? {}).flat(),
    ];
    const nothing =
        preview !== null &&
        preview.new.length === 0 &&
        preview.changed.length === 0 &&
        !recordsChange;

    return (
        <>
            {transfer.onPage && (
                <>
                    {offersRecords && (
                        <SelectField
                            aria-label={__('What the file holds')}
                            options={scopes()}
                            value={scope}
                            onValueChange={setScope}
                        />
                    )}
                    <Button asChild variant="secondary">
                        <a
                            href={`${transfer.export}${offersRecords ? `?include=${scope}` : ''}`}
                            data-test="settings-export"
                        >
                            {scope === 'records' && offersRecords
                                ? __('Export records')
                                : __('Export settings')}
                        </a>
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        data-test="settings-import"
                        onClick={() => setOpen(true)}
                    >
                        {__('Import settings')}
                    </Button>
                </>
            )}
            <Sheet
                open={open}
                onOpenChange={(next) => (next ? setOpen(true) : close())}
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
                    <SheetBody data-test="settings-import-fields">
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
                                {Object.entries(
                                    preview.records?.rows ?? {},
                                ).map(([recordId, rows]) => (
                                    <section
                                        key={recordId}
                                        aria-label={rows.label}
                                        data-test="records-import-preview"
                                        className="grid gap-2 border-t pt-4"
                                    >
                                        <h3 className="text-body font-medium">
                                            {rows.label}
                                        </h3>
                                        <p className="text-small text-ink-2">
                                            {__('New')} ({rows.new.length})
                                            {' · '}
                                            {__('Changed')} (
                                            {rows.changed.length}){' · '}
                                            {__('Unchanged')} (
                                            {rows.unchanged.length}){' · '}
                                            {__('Refused')} (
                                            {rows.refused.length})
                                        </p>
                                        {rows.notFound.map((row) => (
                                            <p
                                                key={`notfound-${row.key}`}
                                                className="text-small text-ink-2"
                                                data-test="records-import-not-found"
                                            >
                                                {row.key}:{' '}
                                                {__(
                                                    'Not found on this site: :paths',
                                                    {
                                                        paths: row.paths.join(
                                                            ', ',
                                                        ),
                                                    },
                                                )}
                                            </p>
                                        ))}
                                        <ul className="text-small grid gap-1">
                                            {rows.new.map((row) => (
                                                <li key={`new-${row.key}`}>
                                                    <span className="text-ink-2">
                                                        {__('New')}:
                                                    </span>{' '}
                                                    {row.key}
                                                </li>
                                            ))}
                                            {rows.changed.map((row) => (
                                                <li key={`changed-${row.key}`}>
                                                    <span className="text-ink-2">
                                                        {row.key}:
                                                    </span>{' '}
                                                    {row.changes
                                                        .map(
                                                            (change) =>
                                                                `${change.label} ${shown(change.from)} → ${shown(change.to)}`,
                                                        )
                                                        .join('; ')}
                                                </li>
                                            ))}
                                            {rows.refused.map((row) => (
                                                <li
                                                    key={`refused-${row.key}`}
                                                    className="text-danger"
                                                >
                                                    {row.key}: {row.why}
                                                </li>
                                            ))}
                                        </ul>
                                    </section>
                                ))}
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
                                {(preview.records?.unmatched ?? []).length >
                                    0 && (
                                    <Notice tone="warn">
                                        <p>
                                            {__(
                                                'Left out, because this plugin has no such records:',
                                            )}{' '}
                                            {(preview.records?.unmatched ?? [])
                                                .map((row) => row.record)
                                                .join(', ')}
                                        </p>
                                    </Notice>
                                )}
                                {leftOut.length > 0 && (
                                    <p className="text-caption text-ink-3">
                                        {__(
                                            'Left out: :keys. Secrets never travel in a file.',
                                            {
                                                keys: leftOut.join(', '),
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
                    </SheetBody>
                    <SheetFooter>
                        <Button type="button" variant="ghost" onClick={close}>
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
