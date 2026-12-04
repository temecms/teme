import { usePage } from '@inertiajs/react';
import type { ReactNodeViewProps } from '@tiptap/react';
import { ChevronRight, CodeXml } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { IconTile } from '@/components/ui/icon-tile';
import { Textarea } from '@/components/ui/textarea';
import { websiteKinds } from '@/components/fields/ad-websites';
import { __ } from '@/lib/i18n';
import type { ContentEditPage } from '@/types';
import { CardField, CardFrame } from './card-frame';
import type { CardSettingsProps } from './card-environment';

/** Whether this person may read and change a card's code, and whether the host has switched site code off. */
function useCodeRights(): { manages: boolean; locked: boolean } {
    const props = usePage<ContentEditPage>().props;

    return {
        manages: props.canManageSiteCode === true,
        locked: props.siteCodeLocked === true,
    };
}

/** The hosts a card keeps, one a line, as the person typed them. */
function hostsOf(value: unknown): string[] {
    return Array.isArray(value)
        ? value.filter((host): host is string => typeof host === 'string')
        : [];
}

/**
 * Each kind's websites as the card shows them (issue 883): those it names
 * for the kind, then the hosts kept from before kinds, which join every
 * kind, as they did.
 */
function websitesOf(attrs: Record<string, unknown>): Record<string, string[]> {
    const named =
        typeof attrs.websites === 'object' && attrs.websites !== null
            ? (attrs.websites as Record<string, unknown>)
            : {};
    const kept = hostsOf(attrs.origins);

    return Object.fromEntries(
        websiteKinds().map(({ kind }) => [
            kind,
            [...new Set([...hostsOf(named[kind]), ...kept])],
        ]),
    );
}

/** A kind's lines as typed, made the hosts a card keeps. */
function linesToHosts(lines: string): string[] {
    return lines
        .split('\n')
        .map((host) => host.trim())
        .filter((host) => host !== '');
}

/**
 * Custom HTML: code of its own, such as one ad unit, with the hosts it
 * connects to. Only someone who may manage site code reads or writes it,
 * here in place; anyone else sees the card, and may move or remove it, but
 * never its code, which the server hides from them and keeps as it was.
 */
export function SiteCodeCard({
    node,
    selected,
    updateAttributes,
    deleteNode,
}: ReactNodeViewProps) {
    const { manages, locked } = useCodeRights();
    const code = typeof node.attrs.code === 'string' ? node.attrs.code : '';

    let words: string;

    if (locked) {
        words = __(
            'The host has switched site code off, so readers see nothing here.',
        );
    } else if (!manages) {
        words = __('Only administrators can read or change this code.');
    } else if (code === '') {
        words = __(
            'Paste the code below. Readers see nothing here until then.',
        );
    } else {
        words = __('Readers see it here, drawn exactly as it was pasted.');
    }

    return (
        <CardFrame
            label={__('Custom HTML')}
            selected={selected}
            onRemove={deleteNode}
            defaultOpen={false}
            settings={
                <SiteCodeSettings
                    attrs={node.attrs}
                    update={updateAttributes}
                />
            }
        >
            <div className="grid min-w-0 gap-3">
                <div className="flex min-w-0 items-start gap-3">
                    <IconTile icon={CodeXml} />
                    <p className="text-ink-2 text-small">{words}</p>
                </div>
                {manages && !locked && (
                    <CardField
                        label={__('Code')}
                        hint={__(
                            'Paste the ad unit or embed code exactly as the service gives it.',
                        )}
                    >
                        {(props) => (
                            <Textarea
                                {...props}
                                rows={4}
                                spellCheck={false}
                                value={code}
                                onChange={(event) =>
                                    updateAttributes({
                                        code: event.target.value,
                                    })
                                }
                                className="text-small font-mono"
                            />
                        )}
                    </CardField>
                )}
            </div>
        </CardFrame>
    );
}

/**
 * A Custom HTML card's settings, for someone who may manage site code: the
 * websites its code loads from, by kind, folded away (issue 883). Anyone
 * else is told who may change it.
 */
export function SiteCodeSettings({
    attrs,
    update: updateAttributes,
}: CardSettingsProps) {
    const { manages, locked } = useCodeRights();
    // Each kind's lines as typed, so an empty line being written survives; the card keeps the hosts.
    const [lines, setLines] = useState<Record<string, string>>(() =>
        Object.fromEntries(
            Object.entries(websitesOf(attrs)).map(([kind, hosts]) => [
                kind,
                hosts.join('\n'),
            ]),
        ),
    );

    if (!manages || locked) {
        return (
            <p className="text-ink-2 text-small">
                {locked
                    ? __(
                          'The host has switched site code off, so this code can’t be changed. You can still remove the card.',
                      )
                    : __(
                          'Only administrators can read or change this code. You can move the card or remove it.',
                      )}
            </p>
        );
    }

    // A change to one kind writes every kind's websites, so the hosts kept from before become each kind's own.
    const change = (kind: string, value: string) => {
        const next = { ...lines, [kind]: value };
        setLines(next);
        updateAttributes({
            origins: [],
            websites: Object.fromEntries(
                Object.entries(next)
                    .map(([one, typed]) => [one, linesToHosts(typed)])
                    .filter(([, hosts]) => hosts.length > 0),
            ),
        });
    };

    return (
        <>
            <Collapsible
                defaultOpen={Object.values(websitesOf(attrs)).some(
                    (hosts) => hosts.length > 0,
                )}
                className="group grid gap-2"
            >
                <CollapsibleTrigger className="text-small text-ink-2 hover:text-ink flex items-center gap-1 text-left">
                    <ChevronRight
                        aria-hidden="true"
                        className="size-4 transition-transform group-data-[state=open]:rotate-90"
                    />
                    {__('More: hosts this code loads from')}
                </CollapsibleTrigger>
                <CollapsibleContent asChild>
                    <fieldset className="grid gap-3">
                        <legend className="text-small text-ink mb-1 font-medium">
                            {__('Hosts it connects to')}
                        </legend>
                        <p className="text-small text-ink-3">
                            {__(
                                'One a line, such as securepubads.g.doubleclick.net. Hosts the code names itself are found without this.',
                            )}
                        </p>
                        {websiteKinds().map(({ kind, label }) => (
                            <CardField key={kind} label={label}>
                                {(props) => (
                                    <Textarea
                                        {...props}
                                        rows={1}
                                        autoGrow
                                        spellCheck={false}
                                        value={lines[kind] ?? ''}
                                        onChange={(event) =>
                                            change(kind, event.target.value)
                                        }
                                        className="font-mono"
                                        data-test={`site-code-card-websites-${kind}`}
                                    />
                                )}
                            </CardField>
                        ))}
                    </fieldset>
                </CollapsibleContent>
            </Collapsible>
            <p className="text-small text-ink-3">
                {__(
                    'Written exactly as pasted; each card is its own ad unit. Saving or publishing a change asks for your password again.',
                )}
            </p>
        </>
    );
}
