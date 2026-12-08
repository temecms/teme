import type { JSONContent } from '@tiptap/core';
import { Node } from '@tiptap/core';
import { Placeholder } from '@tiptap/extensions';
import { StarterKit } from '@tiptap/starter-kit';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import { Bold, Italic, Link as LinkIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { LinkPanel } from '../link-popover';
import { TemeLink } from '../schema';
import { useCardEnvironment } from './card-environment';
import { CardField } from './card-frame';
import { proseText } from './card-prose';

/**
 * A card's caption as stored (app/Domain/Cards/CardCaption.php): plain
 * words, as every caption was before, or one paragraph whose words may be
 * bold, italic or linked.
 */
export type CardCaptionValue = string | JSONContent | null | undefined;

/** Its words on one line, for previews and checks. */
export function captionText(value: unknown): string {
    if (typeof value === 'string') {
        return value.trim();
    }

    return value !== null && typeof value === 'object' ? proseText(value) : '';
}

/** The caption as a one-paragraph document the editor can hold. */
function asDocument(value: unknown): JSONContent {
    if (value !== null && typeof value === 'object') {
        return value as JSONContent;
    }

    const text = typeof value === 'string' ? value : '';

    return {
        type: 'doc',
        content: [
            text === ''
                ? { type: 'paragraph' }
                : { type: 'paragraph', content: [{ type: 'text', text }] },
        ],
    };
}

/** A document of exactly one paragraph: a caption is one line of text. */
const CaptionDocument = Node.create({
    name: 'doc',
    topNode: true,
    content: 'paragraph',
});

/**
 * A caption written in place: one line whose words may be bold, italic or
 * a link, as the server's CardCaption keeps them. A link is chosen as in
 * the body (rule 9: by ID). An empty caption is stored as null.
 */
export function CaptionEditor({
    value,
    onChange,
    label,
    placeholder,
    className,
}: {
    value: unknown;
    onChange: (value: JSONContent | null) => void;
    label: string;
    placeholder?: string;
    className?: string;
}) {
    const siteUrl = useCardEnvironment().siteUrl ?? '';
    const [linking, setLinking] = useState(false);
    // The buttons are drawn only while the caption is being written, so the
    // body's own toolbar stays the only one on the page.
    const [inside, setInside] = useState(false);
    const written = useRef<string>(JSON.stringify(value ?? null));
    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                document: false,
                heading: false,
                blockquote: false,
                bulletList: false,
                orderedList: false,
                listItem: false,
                listKeymap: false,
                codeBlock: false,
                code: false,
                horizontalRule: false,
                strike: false,
                underline: false,
                link: false,
                dropcursor: false,
                gapcursor: false,
                trailingNode: false,
            }),
            CaptionDocument,
            TemeLink,
            Placeholder.configure({ placeholder: placeholder ?? '' }),
        ],
        content: asDocument(value),
        editorProps: {
            attributes: {
                class: 'min-h-6 outline-none focus-visible:ring-0',
                'aria-label': label,
                role: 'textbox',
            },
        },
        onUpdate: ({ editor: changed }) => {
            const next = changed.getJSON();
            const stored = proseText(next) === '' ? null : next;

            written.current = JSON.stringify(stored);
            onChange(stored);
        },
    });

    // A change from outside, such as undo in the article, is shown here too.
    useEffect(() => {
        const incoming = JSON.stringify(value ?? null);

        if (editor !== null && incoming !== written.current) {
            written.current = incoming;
            editor.commands.setContent(asDocument(value), {
                emitUpdate: false,
            });
        }
    }, [editor, value]);

    const marks = useEditorState({
        editor,
        selector: ({ editor: current }) => ({
            bold: current?.isActive('bold') ?? false,
            italic: current?.isActive('italic') ?? false,
            link: current?.isActive('link') ?? false,
        }),
    });

    const tools = [
        {
            key: 'bold',
            label: __('Bold'),
            icon: Bold,
            run: () => editor?.chain().focus().toggleBold().run(),
        },
        {
            key: 'italic',
            label: __('Italic'),
            icon: Italic,
            run: () => editor?.chain().focus().toggleItalic().run(),
        },
    ] as const;

    return (
        <div
            data-slot="card-caption"
            onFocus={() => setInside(true)}
            onBlur={(event) => {
                if (
                    !event.currentTarget.contains(
                        event.relatedTarget as globalThis.Node | null,
                    )
                ) {
                    setInside(false);
                }
            }}
            className={cn(
                'focus-within:ring-ring flex items-baseline gap-1 rounded-sm focus-within:ring-2',
                className,
            )}
        >
            <EditorContent editor={editor} className="min-w-0 flex-1" />
            {(inside || linking) && (
                <div
                    role="toolbar"
                    aria-label={__(':label formatting', { label })}
                    className="flex shrink-0 gap-0.5"
                >
                    {tools.map((tool) => (
                        <Button
                            key={tool.key}
                            type="button"
                            variant="ghost"
                            size="icon-xs"
                            aria-label={tool.label}
                            aria-pressed={marks?.[tool.key] ?? false}
                            className={cn(
                                marks?.[tool.key] && 'bg-surface text-ink',
                            )}
                            onMouseDown={(event) => event.preventDefault()}
                            onClick={tool.run}
                        >
                            <tool.icon />
                        </Button>
                    ))}
                    {editor !== null && (
                        <Popover open={linking} onOpenChange={setLinking}>
                            <PopoverTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-xs"
                                    aria-label={__('Link')}
                                    aria-pressed={marks?.link ?? false}
                                    data-test="caption-link-button"
                                    className={cn(
                                        marks?.link && 'bg-surface text-ink',
                                    )}
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                >
                                    <LinkIcon />
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent
                                align="end"
                                className="w-auto p-0"
                                aria-label={__('Link words in the caption')}
                                onOpenAutoFocus={(event) =>
                                    event.preventDefault()
                                }
                            >
                                <LinkPanel
                                    editor={editor}
                                    siteUrl={siteUrl}
                                    onDone={() => setLinking(false)}
                                />
                            </PopoverContent>
                        </Popover>
                    )}
                </div>
            )}
        </div>
    );
}

/** A caption setting in a card's settings panel: the caption editor under its label. */
export function CaptionSetting({
    label,
    value,
    onChange,
}: {
    label: string;
    value: unknown;
    onChange: (value: JSONContent | null) => void;
}) {
    return (
        <CardField label={label}>
            {() => (
                <CaptionEditor
                    value={value}
                    onChange={onChange}
                    label={label}
                    className="bg-surface-2 border-line min-h-(--ctl-h) border px-2 py-2"
                />
            )}
        </CardField>
    );
}
