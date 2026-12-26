import { NodeViewWrapper } from '@tiptap/react';
import type { ReactNodeViewProps } from '@tiptap/react';
import { ChevronRight, Puzzle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { ScrollArea } from '@/components/ui/scroll-area';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { ImportedConverter } from '@/types';
import type { CardSettingsProps } from './card-environment';
import { useCardEnvironment } from './card-environment';
import {
    CARD_ACTION_EVENT,
    convertImportedBlock,
    requestCardAction,
} from './card-actions';
import type { ImportedBlockAttrs } from './card-actions';
import { settingWords } from './setting-words';

/** The block as the card holds it, read from its attributes. */
function blockOf(attrs: Record<string, unknown>): ImportedBlockAttrs {
    const settings =
        attrs.settings !== null &&
        typeof attrs.settings === 'object' &&
        !Array.isArray(attrs.settings)
            ? (attrs.settings as Record<string, unknown>)
            : {};

    return {
        kind: attrs.kind === 'shortcode' ? 'shortcode' : 'block',
        name: typeof attrs.name === 'string' ? attrs.name : '',
        plugin: typeof attrs.plugin === 'string' ? attrs.plugin : null,
        settings,
        original: typeof attrs.original === 'string' ? attrs.original : '',
    };
}

/** The plugin that takes this block over, when an enabled one declares it. */
function converterFor(
    converters: ImportedConverter[],
    block: ImportedBlockAttrs,
): ImportedConverter | null {
    return (
        converters.find(
            (converter) =>
                converter.kind === block.kind && converter.name === block.name,
        ) ?? null
    );
}

/** The block as it was written on the old site: [name key="value"] or the block's name. */
function written(block: ImportedBlockAttrs): string {
    if (block.kind === 'block') {
        return block.name;
    }

    const pairs = Object.entries(block.settings)
        .filter(
            ([, value]) =>
                typeof value === 'string' || typeof value === 'number',
        )
        .map(([key, value]) => ` ${key}="${String(value)}"`)
        .join('');

    return `[${block.name}${pairs}]`;
}

/**
 * An imported plugin block in the editor (docs/guides/developers/plugins/import.md):
 * a placeholder saying what it was on the old site and that it is kept with
 * its settings, its original text under a disclosure, and Convert with the
 * plugin that takes it over, where one is enabled. Readers see nothing until
 * a plugin takes it over.
 */
export function ImportedBlockView({
    node,
    selected,
    editor,
    getPos,
    deleteNode,
}: ReactNodeViewProps) {
    const { manifest, uploadedFor } = useCardEnvironment();
    const block = blockOf(node.attrs);
    const converter = converterFor(manifest.importedConverters, block);
    const settingNames = Object.keys(block.settings);
    const [converting, setConverting] = useState(false);

    const convert = async (): Promise<void> => {
        const position = getPos();

        if (typeof position !== 'number' || converter === null) {
            return;
        }

        setConverting(true);

        try {
            const answer = await convertImportedBlock(uploadedFor.id, block);
            const type = answer.card.includes(':')
                ? 'plugin-card'
                : answer.card;

            // One step, so Undo brings the placeholder back whole.
            editor
                .chain()
                .focus()
                .insertContentAt(
                    { from: position, to: position + node.nodeSize },
                    {
                        type,
                        attrs: {
                            id: node.attrs.id,
                            card: answer.card,
                            values: answer.values,
                        },
                    },
                )
                .run();

            toast(__('Converted. The original stays in History.'), {
                action: {
                    label: __('Undo'),
                    onClick: () => editor.commands.undo(),
                },
            });
        } catch (failure) {
            toast.error(
                failure instanceof Error
                    ? failure.message
                    : __('The block could not be converted.'),
            );
        } finally {
            setConverting(false);
        }
    };

    // The rail asks this card to convert or remove itself, by its id (card-actions.ts).
    const act = useRef<(action: string) => void>(() => undefined);
    act.current = (action: string): void => {
        if (action === 'convert') {
            void convert();
        }

        if (action === 'remove') {
            deleteNode();
        }
    };

    useEffect(() => {
        const handle = (event: Event): void => {
            const detail = (event as CustomEvent).detail as
                | { id?: string; action?: string }
                | undefined;

            if (detail !== undefined && detail.id === node.attrs.id) {
                act.current(detail.action ?? '');
            }
        };

        window.addEventListener(CARD_ACTION_EVENT, handle);

        return () => window.removeEventListener(CARD_ACTION_EVENT, handle);
    }, [node.attrs.id]);

    return (
        <NodeViewWrapper
            role="group"
            aria-label={__('Imported plugin block')}
            className={cn(
                'border-line bg-surface relative my-4 grid gap-2 rounded-md border p-3',
                selected && 'ring-ring ring-2',
            )}
            contentEditable={false}
        >
            <div className="flex flex-wrap items-center gap-2">
                <Puzzle className="text-ink-2 size-4" aria-hidden />
                <p className="text-small font-medium">
                    {__('From WordPress: :written', {
                        written: written(block),
                    })}
                </p>
                <span className="text-caption text-ink-2 bg-surface-2 ml-auto rounded-md px-2 py-1">
                    {block.kind === 'shortcode' ? __('Shortcode') : __('Block')}
                </span>
            </div>
            <p className="text-ink-2 text-small">
                {__('kept with its settings; a plugin can take it over')}
            </p>
            <Collapsible className="text-small">
                <CollapsibleTrigger className="text-ink-2 flex cursor-pointer items-center gap-1">
                    <ChevronRight
                        className="size-4 transition-transform data-[state=open]:rotate-90"
                        aria-hidden
                    />
                    {__('Its settings (:count) and the original text', {
                        count: String(settingNames.length),
                    })}
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <dl className="mt-2 grid gap-1">
                        {settingNames.map((key) => (
                            <div key={key} className="flex gap-2">
                                <dt className="text-ink-2">{key}</dt>
                                <dd className="min-w-0 truncate">
                                    {settingWords(block.settings[key])}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <ScrollArea axis="x" label={__('Original text')}>
                        <pre className="bg-surface-2 text-caption mt-2 rounded-md p-2 whitespace-pre-wrap">
                            {block.original}
                        </pre>
                    </ScrollArea>
                </CollapsibleContent>
            </Collapsible>
            {converter !== null && (
                <div className="grid gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={converting}
                        onClick={() => void convert()}
                        className="justify-self-start"
                    >
                        {__('Convert with :plugin', {
                            plugin: converter.pluginLabel,
                        })}
                    </Button>
                    <p className="text-ink-2 text-caption">
                        {__(
                            'It becomes :plugin’s card. The original stays in History.',
                            { plugin: converter.pluginLabel },
                        )}
                    </p>
                </div>
            )}
        </NodeViewWrapper>
    );
}

/**
 * An imported plugin block's rail: what it is, the plugin it came from, what
 * readers see, its settings and original text read only, and the conversion
 * when a plugin takes it over.
 */
export function ImportedBlockSettings({ attrs }: CardSettingsProps) {
    const { manifest } = useCardEnvironment();
    const block = blockOf(attrs);
    const converter = converterFor(manifest.importedConverters, block);
    const id = typeof attrs.id === 'string' ? attrs.id : '';

    return (
        <dl className="text-small grid gap-2">
            <div>
                <dt className="text-ink-2">{__('Kind')}</dt>
                <dd>
                    {block.kind === 'shortcode' ? __('Shortcode') : __('Block')}
                </dd>
            </div>
            <div>
                <dt className="text-ink-2">{__('Name')}</dt>
                <dd>{block.name}</dd>
            </div>
            <div>
                <dt className="text-ink-2">{__('Plugin on the old site')}</dt>
                <dd>{block.plugin ?? __('Not named in the export')}</dd>
            </div>
            <div>
                <dt className="text-ink-2">{__('What readers see')}</dt>
                <dd>{__('Nothing, until a plugin takes it over')}</dd>
            </div>
            <div>
                <dt className="text-ink-2">{__('Settings')}</dt>
                <dd>
                    {Object.entries(block.settings).map(([key, value]) => (
                        <p key={key}>
                            {key}: {settingWords(value)}
                        </p>
                    ))}
                </dd>
            </div>
            <div>
                <dt className="text-ink-2">{__('Original text')}</dt>
                <dd>
                    <ScrollArea axis="x" label={__('Original text')}>
                        <pre className="bg-surface-2 text-caption rounded-md p-2 whitespace-pre-wrap">
                            {block.original}
                        </pre>
                    </ScrollArea>
                </dd>
            </div>
            {converter !== null && (
                <div className="grid gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => requestCardAction(id, 'convert')}
                        className="justify-self-start"
                    >
                        {__('Convert with :plugin', {
                            plugin: converter.pluginLabel,
                        })}
                    </Button>
                    <p className="text-ink-2 text-caption">
                        {__(
                            'It becomes :plugin’s card. The original stays in History.',
                            { plugin: converter.pluginLabel },
                        )}
                    </p>
                </div>
            )}
        </dl>
    );
}
