import { router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import ImportedBlocksController from '@/actions/App/Http/Admin/ImportedBlocksController';
import { FreshPasswordDialog } from '@/components/patterns/fresh-password';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { __, __n } from '@/lib/i18n';
import type { ImportedBlockRow } from '@/types';

/**
 * The blocks and shortcodes an import kept that a running plugin can take over: one line for each,
 * with Convert all, and while a run goes how far it is, with Stop; a stopped one has Carry on.
 * Starting asks for the password, since it gives every article holding one a new revision.
 */
export function ImportedBlockConversions({
    rows,
}: {
    rows: ImportedBlockRow[];
}) {
    const [asking, setAsking] = useState<ImportedBlockRow | null>(null);
    const running = rows.some((row) => row.run?.state === 'running');

    const { start, stop } = usePoll(
        3000,
        { only: ['importedBlocks'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (running) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [running, start, stop]);

    if (rows.length === 0) {
        return null;
    }

    const post = (
        row: ImportedBlockRow,
        action: (args: { code: string }) => { url: string },
    ) =>
        router.post(
            action({ code: row.plugin }).url,
            { kind: row.kind, name: row.name },
            { preserveScroll: true },
        );

    return (
        <section
            className="grid gap-2"
            aria-labelledby="imported-blocks-heading"
            data-test="imported-block-conversions"
        >
            <h3
                id="imported-blocks-heading"
                className="text-body font-semibold"
            >
                {__('Waiting for a plugin')}
            </h3>
            <ul className="grid gap-3">
                {rows.map((row) => (
                    <li
                        key={`${row.plugin}-${row.kind}-${row.name}`}
                        className="grid gap-2"
                        data-test={`imported-block-${row.name}`}
                    >
                        <p className="text-body">
                            {row.run === null
                                ? __n(
                                      ':count “:name” :kind is waiting · Convert all with :plugin|:count “:name” :kinds are waiting · Convert all with :plugin',
                                      row.count,
                                      {
                                          count: row.count.toLocaleString(),
                                          name: row.name,
                                          kind: kindWord(row.kind),
                                          kinds: kindWord(row.kind, true),
                                          plugin: row.pluginLabel,
                                      },
                                  )
                                : row.run.state === 'running'
                                  ? __('Converting · :done of :total', {
                                        done: row.run.done.toLocaleString(),
                                        total: row.run.total.toLocaleString(),
                                    })
                                  : __('Stopped · :done of :total', {
                                        done: row.run.done.toLocaleString(),
                                        total: row.run.total.toLocaleString(),
                                    })}
                        </p>
                        {row.run !== null && (
                            <Progress
                                value={row.run.done}
                                max={row.run.total}
                                label={__('Converting “:name”', {
                                    name: row.name,
                                })}
                            />
                        )}
                        {row.run !== null && row.run.failed > 0 && (
                            <p className="text-small text-ink-2">
                                {__n(
                                    ':count block was left as it was: :plugin couldn’t convert it.|:count blocks were left as they were: :plugin couldn’t convert them.',
                                    row.run.failed,
                                    {
                                        count: row.run.failed.toLocaleString(),
                                        plugin: row.pluginLabel,
                                    },
                                )}
                            </p>
                        )}
                        {row.canChange && (
                            <div className="flex flex-wrap gap-2">
                                {row.run?.state === 'running' && (
                                    <Button
                                        type="button"
                                        variant="neutral"
                                        onClick={() =>
                                            post(
                                                row,
                                                ImportedBlocksController.stop,
                                            )
                                        }
                                        data-test="imported-block-stop"
                                    >
                                        {__('Stop')}
                                    </Button>
                                )}
                                {row.run?.state === 'stopped' && (
                                    <Button
                                        type="button"
                                        onClick={() =>
                                            post(
                                                row,
                                                ImportedBlocksController.resume,
                                            )
                                        }
                                        data-test="imported-block-resume"
                                    >
                                        {__('Carry on')}
                                    </Button>
                                )}
                                {row.run === null && (
                                    <Button
                                        type="button"
                                        variant="neutral"
                                        onClick={() => setAsking(row)}
                                        data-test="imported-block-convert"
                                    >
                                        {__('Convert all with :plugin', {
                                            plugin: row.pluginLabel,
                                        })}
                                    </Button>
                                )}
                            </div>
                        )}
                    </li>
                ))}
            </ul>

            <FreshPasswordDialog
                open={asking !== null}
                onOpenChange={(open) => !open && setAsking(null)}
                title={__('Convert all with :plugin', {
                    plugin: asking?.pluginLabel ?? '',
                })}
                text={__(
                    'Every article holding one gets a new revision made by you, so what was there stays in History. Confirm your password to start.',
                )}
                onConfirmed={() => {
                    if (asking !== null) {
                        post(asking, ImportedBlocksController.convert);
                    }
                }}
            />
        </section>
    );
}

function kindWord(kind: string, plural = false): string {
    if (kind === 'shortcode') {
        return plural ? __('shortcodes') : __('shortcode');
    }

    return plural ? __('blocks') : __('block');
}
