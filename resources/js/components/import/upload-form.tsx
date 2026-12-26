import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { Progress } from '@/components/ui/progress';
import { SelectField } from '@/components/ui/select-field';
import { Spinner } from '@/components/ui/spinner';
import { __ } from '@/lib/i18n';
import type { ImportReaderChoice } from '@/types/import';
import { limitWords, uploadInPieces } from '@/lib/upload-in-pieces';
import { router } from '@inertiajs/react';

type Phase = 'choose' | 'uploading' | 'retrying' | 'reading' | 'refused';

/** How often a file being read is asked after, in milliseconds. */
const ASK_MS = 2000;

/** How long reading takes before the page says it may be left, in milliseconds. */
const SLOW_MS = 60_000;

/**
 * Uploading a WordPress export file in pieces on Tools › Import.
 */
export function UploadForm({
    maxFileMb,
    readers = [],
}: {
    maxFileMb: number;
    /** The import readers to choose from; a screen that offers WordPress's export alone passes none. */
    readers?: ImportReaderChoice[];
}) {
    const inputRef = useRef<HTMLInputElement>(null);
    const abortRef = useRef<AbortController | null>(null);
    const fileIdRef = useRef<string | null>(null);
    const [phase, setPhase] = useState<Phase>('choose');
    const [fileName, setFileName] = useState('');
    const [doneBytes, setDoneBytes] = useState(0);
    const [totalBytes, setTotalBytes] = useState(0);
    const [pieceLabel, setPieceLabel] = useState('');
    const [refused, setRefused] = useState('');
    const [dragging, setDragging] = useState(false);
    /** The uploaded file being read, asked after until it is ready or refused. */
    const [readingId, setReadingId] = useState<string | null>(null);
    const [slow, setSlow] = useState(false);
    /** The reader the file is read with; empty for WordPress's export. */
    const [reader, setReader] = useState('');
    const chosenReader = readers.find((offer) => offer.key === reader);

    const limit = limitWords(maxFileMb);

    async function begin(file: File): Promise<void> {
        abortRef.current?.abort();
        const controller = new AbortController();
        abortRef.current = controller;

        setFileName(file.name);
        setTotalBytes(file.size);
        setDoneBytes(0);
        setRefused('');
        fileIdRef.current = null;
        setPhase('uploading');

        const result = await uploadInPieces({
            file,
            reader: reader === '' ? undefined : reader,
            signal: controller.signal,
            urls: {
                start: '/admin/tools/import/files/start',
                piece: (id) => `/admin/tools/import/files/${id}/pieces`,
                finish: (id) => `/admin/tools/import/files/${id}/finish`,
                cancel: (id) => `/admin/tools/import/files/${id}/cancel`,
            },
            onStarted: (id) => {
                fileIdRef.current = id;
            },
            onProgress: (done, total) => {
                setDoneBytes(done);
                setTotalBytes(total);
                if (done > 0) {
                    setPhase((current) =>
                        current === 'retrying' ? 'uploading' : current,
                    );
                }
            },
            onRetrying: (pieceBytes) => {
                setPhase('retrying');
                setPieceLabel(formatPiece(pieceBytes));
            },
        });

        if (controller.signal.aborted) {
            return;
        }

        if (!result.ok && result.refused) {
            setPhase('refused');
            setRefused(result.message);
            return;
        }

        if (!result.ok) {
            if (result.message.includes('cancelled')) {
                setPhase('choose');
                setFileName('');
                return;
            }
            setPhase('refused');
            setRefused(result.message);
            return;
        }

        setPhase('reading');
        setDoneBytes(file.size);
        setSlow(false);
        setReadingId(result.fileId);
    }

    // Until the file is ready or refused, however long it takes, and never
    // after the person has left this screen (issues 1472 and 1534).
    useEffect(() => {
        if (readingId === null) {
            return;
        }

        const controller = new AbortController();
        const started = Date.now();
        let timer = 0;

        const ask = async () => {
            try {
                const response = await fetch(
                    `/admin/tools/import/files/${readingId}`,
                    {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        signal: controller.signal,
                    },
                );

                if (response.ok) {
                    const status = (await response.json()) as {
                        state: string;
                        refused: string | null;
                        sourceId: string | null;
                    };

                    if (status.state === 'refused') {
                        setReadingId(null);
                        setPhase('refused');
                        setRefused(status.refused ?? '');

                        return;
                    }

                    if (status.state === 'ready' && status.sourceId) {
                        router.visit(`/admin/tools/import/${status.sourceId}`);

                        return;
                    }
                }
            } catch {
                // The connection dropped, or the screen was left: the next turn asks again, if there is one.
            }

            if (!controller.signal.aborted) {
                setSlow(Date.now() - started > SLOW_MS);
                timer = window.setTimeout(() => void ask(), ASK_MS);
            }
        };

        timer = window.setTimeout(() => void ask(), ASK_MS);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [readingId]);

    async function cancel(): Promise<void> {
        const controller = abortRef.current;
        abortRef.current = null;
        controller?.abort();
        const id = fileIdRef.current;
        fileIdRef.current = null;
        if (id) {
            try {
                const match = document.cookie.match(
                    /(?:^|; )XSRF-TOKEN=([^;]*)/,
                );
                const token = match ? decodeURIComponent(match[1]) : '';
                await fetch(`/admin/tools/import/files/${id}/cancel`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': token,
                    },
                    body: '{}',
                });
            } catch {
                // The row may already be gone; the toast still tells the person.
            }
        }
        setPhase('choose');
        setFileName('');
        toast.message(__('Upload cancelled. Nothing was kept.'));
    }

    function onChosen(list: FileList | null): void {
        const file = list?.[0];
        if (file) {
            void begin(file);
        }
    }

    const doneMb = (doneBytes / (1024 * 1024)).toFixed(1);
    const totalMb = (totalBytes / (1024 * 1024)).toFixed(1);

    return (
        <Panel
            aria-labelledby="import-upload-heading"
            data-test="import-upload"
        >
            <PanelHeader>
                <h2
                    id="import-upload-heading"
                    className="text-lead font-semibold"
                >
                    {__('Upload an export file')}
                </h2>
            </PanelHeader>
            <PanelBody>
                <div className="grid max-w-(--form-max) gap-5">
                    <p className="text-body text-ink-2">
                        {__(
                            'In WordPress, open Tools › Export, choose All content and download the file. Nothing needs installing on the old site.',
                        )}
                    </p>

                    {phase === 'refused' && (
                        <Notice tone="danger" data-test="import-upload-refused">
                            {refused ||
                                __(
                                    'That isn’t a WordPress export file. Teme reads the .xml file from WordPress’s Tools › Export. Choose that file and try again.',
                                )}
                        </Notice>
                    )}

                    {(phase === 'choose' || phase === 'refused') && (
                        <div
                            data-test="import-upload-drop"
                            onDragEnter={(event) => {
                                event.preventDefault();
                                setDragging(true);
                            }}
                            onDragOver={(event) => event.preventDefault()}
                            onDragLeave={() => setDragging(false)}
                            onDrop={(event) => {
                                event.preventDefault();
                                setDragging(false);
                                onChosen(event.dataTransfer.files);
                            }}
                            className={
                                dragging
                                    ? 'border-accent bg-accent-soft grid gap-2 rounded-md border border-dashed p-8 text-center'
                                    : 'border-edge grid gap-2 rounded-md border border-dashed p-8 text-center'
                            }
                        >
                            {readers.length > 0 && (
                                <div className="grid gap-1 text-left">
                                    <span className="text-small text-ink-3">
                                        {__('Read the file with')}
                                    </span>
                                    <SelectField
                                        aria-label={__('Read the file with')}
                                        value={reader}
                                        onValueChange={setReader}
                                        emptyLabel={__(
                                            'WordPress export (.xml)',
                                        )}
                                        options={readers.map((offer) => ({
                                            value: offer.key,
                                            label: offer.label,
                                        }))}
                                    />
                                </div>
                            )}
                            <p className="text-body font-medium">
                                {__('Drop the export file here, or choose it')}
                            </p>
                            <p className="text-small text-ink-3">
                                {chosenReader
                                    ? __(
                                          'The file :type that :label reads, up to :size.',
                                          {
                                              type: chosenReader.fileTypes
                                                  .map((type) => `.${type}`)
                                                  .join(', '),
                                              label: chosenReader.label,
                                              size: limit,
                                          },
                                      )
                                    : __(
                                          'The .xml file from Tools › Export in WordPress, up to :size.',
                                          { size: limit },
                                      )}
                            </p>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => inputRef.current?.click()}
                                    data-test="import-upload-choose"
                                >
                                    {__('Choose a file')}
                                </Button>
                                <input
                                    ref={inputRef}
                                    type="file"
                                    accept={
                                        chosenReader
                                            ? chosenReader.fileTypes
                                                  .map((type) => `.${type}`)
                                                  .join(',')
                                            : '.xml,text/xml,application/xml'
                                    }
                                    className="sr-only"
                                    data-test="import-upload-input"
                                    onChange={(event) =>
                                        onChosen(event.target.files)
                                    }
                                />
                            </div>
                        </div>
                    )}

                    {(phase === 'uploading' || phase === 'retrying') && (
                        <div
                            className="grid gap-4"
                            data-test="import-upload-progress"
                        >
                            <div className="grid gap-1">
                                <p className="text-body font-medium">
                                    {fileName}
                                </p>
                                <p className="text-small text-ink-2">
                                    {__(':done of :total MB', {
                                        done: doneMb,
                                        total: totalMb,
                                    })}
                                </p>
                            </div>
                            <Progress
                                value={doneBytes}
                                max={Math.max(totalBytes, 1)}
                                label={__('Upload progress')}
                            />
                            {phase === 'retrying' ? (
                                <p
                                    className="text-body text-ink-2"
                                    data-test="import-upload-retrying"
                                >
                                    {__(
                                        'The connection dropped. Trying again in smaller pieces (:size each). Nothing sent so far is lost.',
                                        { size: pieceLabel },
                                    )}
                                </p>
                            ) : (
                                <p className="text-body text-ink-2">
                                    {__(
                                        'The file goes up in pieces, so a dropped connection carries on where it was. If you close this page, open Import again and choose the same file: the upload picks up where it stopped.',
                                    )}
                                </p>
                            )}
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => void cancel()}
                                    data-test="import-upload-cancel"
                                >
                                    {__('Cancel the upload')}
                                </Button>
                            </div>
                        </div>
                    )}

                    {phase === 'reading' && (
                        <div
                            className="grid gap-3"
                            data-test="import-upload-reading"
                        >
                            <div className="flex items-center gap-3">
                                <Spinner className="text-accent size-5" />
                                <div className="grid gap-1">
                                    <p className="text-body font-medium">
                                        {fileName}
                                    </p>
                                    <p className="text-small text-ink-2">
                                        {__(':size MB · uploaded', {
                                            size: totalMb,
                                        })}
                                    </p>
                                </div>
                            </div>
                            <p className="text-body text-ink-2">
                                {__(
                                    'Reading the file: counting its posts, pages, media and authors…',
                                )}
                            </p>
                            {slow && (
                                <p
                                    className="text-body text-ink-2"
                                    data-test="import-upload-slow"
                                >
                                    {__(
                                        'A large file takes a while. You can leave this page: the site is listed under Tools › Import once its file is read.',
                                    )}
                                </p>
                            )}
                        </div>
                    )}
                </div>
            </PanelBody>
        </Panel>
    );
}

function formatPiece(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(bytes % (1024 * 1024) === 0 ? 0 : 1)} MB`;
    }

    return `${Math.round(bytes / 1024)} KB`;
}
