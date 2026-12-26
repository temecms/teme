import { ChevronDown, Loader2 } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { noteLines, stepLabel } from '@/components/extensions/words';
import { Button } from '@/components/ui/button';
import { TextButton } from '@/components/ui/text-button';
import { formatDate } from '@/lib/dates';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type {
    ExtensionActive,
    ExtensionRequestLine,
    ExtensionUpdate,
} from '@/types';

/** How long a finished update keeps its line, in milliseconds: a day. */
const FRESH = 24 * 60 * 60 * 1000;

/** What is known of a plugin's versions, for its row. */
export type PluginVersions = {
    update?: ExtensionUpdate;
    active?: ExtensionActive;
    earlier?: { version: string; to: string; at: string };
    /** Its last request, when that failed. */
    failed?: ExtensionRequestLine;
    installerPresent: boolean;
};

/** The coloured strip under a plugin, with its words and what to press. */
function Strip({
    tone,
    children,
    ...props
}: {
    tone: 'info' | 'warn' | 'danger' | 'ok';
    children: ReactNode;
    role?: 'status';
}) {
    return (
        <div
            data-test="plugin-update-line"
            className={cn(
                'text-body mt-2 grid gap-2 rounded-md px-4 py-3',
                tone === 'info' && 'bg-info-soft text-info-ink',
                tone === 'warn' && 'bg-warn-soft text-warn-ink',
                tone === 'danger' && 'bg-danger-soft text-danger-ink',
                tone === 'ok' && 'bg-ok-soft text-ok-ink',
            )}
            {...props}
        >
            {children}
        </div>
    );
}

const TOP = 'flex flex-wrap items-center gap-x-3 gap-y-2';
const GROW = 'min-w-0 flex-1 basis-56 font-semibold';

/**
 * What a plugin's row says of its versions (issue 1373): a newer one and
 * what changed in it, how far an update is, that it waits for a yes, that it
 * failed, or that it just worked, with a way back. Nothing for a plugin with
 * none of these.
 */
export function UpdateLine({
    plugin,
    versions,
    working,
    onUpdate,
    onRead,
    onOpen,
}: {
    /** The plugin, or the theme, it is about. */
    plugin: { label: string; version: string };
    versions: PluginVersions;
    /** A change to this plugin is being sent. */
    working: boolean;
    /** Asks for this version of the plugin. */
    onUpdate: (constraint: string) => void;
    /** Opens what the waiting version asks for. */
    onRead: () => void;
    /** Opens a request's sheet, with its steps. */
    onOpen: (id: string) => void;
}) {
    const [open, setOpen] = useState(false);
    const { update, active, earlier, failed, installerPresent } = versions;

    if (active !== undefined) {
        const id = active.id;

        if (active.status === 'waiting') {
            return (
                <Strip tone="warn" role="status">
                    <div className={TOP}>
                        <span className={GROW}>
                            {__(
                                'It needs your yes. Until then :version stays.',
                                {
                                    version: plugin.version,
                                },
                            )}
                        </span>
                        <Button
                            type="button"
                            size="sm"
                            variant="primary"
                            data-test="plugin-update-read"
                            onClick={onRead}
                        >
                            {__('Read what it asks')}
                        </Button>
                    </div>
                </Strip>
            );
        }

        const removing = active.action === 'remove';

        return (
            <Strip tone="info" role="status">
                <div className={TOP}>
                    <Loader2
                        aria-hidden="true"
                        className="size-4 shrink-0 motion-safe:animate-spin"
                    />
                    <span className={GROW}>
                        {active.status === 'queued'
                            ? __('Waiting its turn')
                            : !installerPresent
                              ? __('Waiting for the installer')
                              : removing
                                ? __('Taking it out')
                                : active.step === null
                                  ? __('Getting ready')
                                  : stepLabel(active.step)}
                    </span>
                    {!removing && (
                        <span className="text-small">
                            {__(':version stays until this is done.', {
                                version: plugin.version,
                            })}
                        </span>
                    )}
                    {id !== null && (
                        <TextButton
                            type="button"
                            className="text-inherit"
                            onClick={() => onOpen(id)}
                        >
                            {__('Show the steps')}
                        </TextButton>
                    )}
                </div>
            </Strip>
        );
    }

    const updateButton =
        update === undefined || update.blocked !== null ? null : (
            <Button
                type="button"
                size="sm"
                variant="primary"
                loading={working}
                data-test="plugin-update"
                onClick={() => onUpdate(`^${update.latest}`)}
            >
                {__('Update to :version', { version: update.latest })}
                <span className="sr-only"> {plugin.label}</span>
            </Button>
        );

    if (failed !== undefined) {
        return (
            <Strip tone="danger">
                <div className={TOP}>
                    <span className={GROW}>
                        {failed.action === 'remove'
                            ? __('It couldn’t be uninstalled.')
                            : __(
                                  'The update didn’t work. You still have :version.',
                                  {
                                      version: plugin.version,
                                  },
                              )}
                    </span>
                    <TextButton
                        type="button"
                        className="text-inherit"
                        onClick={() => onOpen(failed.id)}
                    >
                        {__('See why')}
                    </TextButton>
                    {updateButton}
                </div>
            </Strip>
        );
    }

    if (update !== undefined && update.blocked !== null) {
        return (
            <p
                data-test="plugin-update-blocked"
                className="text-small text-ink-2"
            >
                {__(
                    'Version :version is out, but doesn’t work with this Teme yet. Teme offers it once it does.',
                    { version: update.latest },
                )}
            </p>
        );
    }

    if (update !== undefined) {
        const lines = update.notes === null ? [] : noteLines(update.notes);

        return (
            <Strip tone="info">
                <div className={TOP}>
                    <span className={GROW}>
                        {__('Version :version is ready', {
                            version: update.latest,
                        })}
                        {update.releasedAt !== null && (
                            <span className="text-small font-normal">
                                {' · '}
                                {formatDate(update.releasedAt)}
                            </span>
                        )}
                    </span>
                    {lines.length > 0 && (
                        <TextButton
                            type="button"
                            className="inline-flex items-center gap-1 text-inherit"
                            aria-expanded={open}
                            data-test="plugin-update-news"
                            onClick={() => setOpen(!open)}
                        >
                            {__('What’s new')}
                            <ChevronDown
                                aria-hidden="true"
                                className={cn(
                                    'size-4 transition-transform',
                                    open && 'rotate-180',
                                )}
                            />
                        </TextButton>
                    )}
                    {updateButton}
                </div>
                {open && (
                    <ul className="text-small list-disc ps-5">
                        {lines.map((line, index) => (
                            <li key={index}>{line}</li>
                        ))}
                    </ul>
                )}
            </Strip>
        );
    }

    if (
        earlier !== undefined &&
        Date.now() - new Date(earlier.at).getTime() < FRESH
    ) {
        return (
            <Strip tone="ok" role="status">
                <div className={TOP}>
                    <span className={GROW}>
                        {__('Now :version', { version: earlier.to })}
                    </span>
                    <TextButton
                        type="button"
                        className="text-inherit"
                        disabled={working}
                        data-test="plugin-go-back"
                        onClick={() => onUpdate(earlier.version)}
                    >
                        {__('Go back to :version', {
                            version: earlier.version,
                        })}
                    </TextButton>
                </div>
            </Strip>
        );
    }

    return null;
}
