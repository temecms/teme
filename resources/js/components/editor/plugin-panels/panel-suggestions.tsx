import type { Editor } from '@tiptap/core';
import { Minus, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import EditorPanelController from '@/actions/App/Http/Admin/Contents/EditorPanelController';
import { Proposal } from '@/components/ai/proposal';
import { send } from '@/components/editor/editor-http';
import type { Answer } from '@/components/editor/editor-http';
import { showToast } from '@/components/flash-toast';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { TextButton } from '@/components/ui/text-button';
import { __, __n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type {
    EditorPluginPanel,
    PanelAnswer,
    PanelChange,
    PanelSuggestion,
} from '@/types';
import {
    addLinksUndoable,
    applyBody,
    placeOfPhrase,
    placeOfWords,
    plainText,
} from './apply-change';
import type { LinkPlace, NoPlace, WordRange } from './apply-change';
import {
    around,
    countWords,
    fewerWords,
    moreWords,
    startingWords,
} from './link-words';
import { PANEL_WORDS } from './panel-words';

/** An undo for a change just made, or null when it couldn't be made. */
type Undo = (() => void) | null;

/** What a panel needs of the editor to use a suggestion: nothing is saved until the person saves. */
export type PanelApply = {
    editor: Editor | null;
    /** The editor has changes that are not saved yet. */
    unsaved: boolean;
    checkpoint: () => Promise<string | null>;
    markStale: (answer: Record<string, unknown>) => void;
    /** Sets the title; returns how to put the old one back. */
    title: (title: string) => Undo;
    /** Sets a field by its key; returns how to put the old value back. */
    field: (key: string, value: string | number | boolean | null) => Undo;
    /** Adds the terms, creating those that don't exist yet by the person's own rights. */
    terms: (change: Extract<PanelChange, { kind: 'terms' }>) => Promise<Undo>;
};

/** The suggestions' own sentences. */
const WORDS = {
    used: 'Suggestion used as one change.',
    phraseGone: 'The phrase isn’t in the article any more.',
    matchGone:
        'That match of the phrase isn’t in the article any more. Find suggestions again to refresh them.',
    overlap:
        'Its words are part of another link you chose. Use it on its own after that one.',
    changedSince:
        'The article has changed since. Use the editor’s own Undo to go back.',
    termsFailed:
        'Some of these terms couldn’t be added, so nothing was changed.',
};

/** What came of using several together: how many, how many links of them, how many failed, and the way back. */
type Result = {
    used: number;
    failed: number;
    links: boolean;
    undo: () => void;
};

/** A link suggestion whose words may be changed: its sentence, and the words it starts from. */
function adjustable(
    change: PanelChange,
): { sentence: string; words: WordRange } | null {
    if (
        change.kind !== 'link' ||
        !change.adjustable ||
        change.context === null
    ) {
        return null;
    }

    const words = startingWords(change.context, change.phrase);

    return words === null ? null : { sentence: change.context, words };
}

/** What using several together did, in a sentence. */
function resultLine({ used, failed, links }: Result): string {
    const done = links
        ? __n(':count link added.|:count links added.', used)
        : __n(':count suggestion used.|:count suggestions used.', used);

    return failed === 0
        ? done
        : `${done} ${__n(':count couldn’t be placed.|:count couldn’t be placed.', failed)}`;
}

/**
 * A panel's suggestions: what each would change, then Use and Discard, and
 * the plugin's own answers. Several can be ticked and used or discarded
 * together (issue 1157). Using is one change the person can undo; a whole
 * article opens as a proposal with the word diff first. Either way the
 * plugin is told.
 */
export function PanelSuggestions({
    panel,
    contentId,
    suggestions,
    apply,
    onAnswer,
}: {
    panel: EditorPluginPanel;
    contentId: string;
    suggestions: PanelSuggestion[];
    apply: PanelApply;
    onAnswer: (answer: PanelAnswer) => void;
}) {
    const [gone, setGone] = useState<string[]>([]);
    const [working, setWorking] = useState<string | null>(null);
    const [opened, setOpened] = useState<string | null>(null);
    const [problems, setProblems] = useState<Record<string, string>>({});
    const [ticked, setTicked] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState<Result | null>(null);
    // Suggestions undone together come back here, though the plugin no longer lists them.
    const [returned, setReturned] = useState<PanelSuggestion[]>([]);
    /** The words the person chose for a link, by suggestion. */
    const [words, setWords] = useState<Record<string, WordRange>>({});

    const receive = (answer: Answer) => {
        if (answer.status === 200) {
            onAnswer(answer.body as unknown as PanelAnswer);

            if (typeof answer.body.refused === 'string') {
                showToast({ type: 'error', message: answer.body.refused });
            }
        } else if (answer.status === 422) {
            const errors = (answer.body.errors ?? {}) as Record<
                string,
                string[]
            >;

            showToast({
                type: 'error',
                message: errors.suggestion?.[0] ?? __(PANEL_WORDS.unexpected),
            });
        }
    };

    const settle = async (
        suggestion: PanelSuggestion,
        given: { used: boolean; answer?: string },
    ) => {
        setGone((was) => [...was, suggestion.id]);
        setTicked((was) => was.filter((id) => id !== suggestion.id));

        try {
            receive(
                await send(
                    EditorPanelController.settle({
                        content: contentId,
                        code: panel.code,
                        panel: panel.id,
                        suggestion: suggestion.id,
                    }),
                    given,
                ),
            );
        } catch {
            showToast({ type: 'error', message: __(PANEL_WORDS.offline) });
        }
    };

    const settleMany = async (settled: PanelSuggestion[], used: boolean) => {
        const ids = settled.map((each) => each.id);
        setGone((was) => [...was, ...ids]);
        setTicked((was) => was.filter((id) => !ids.includes(id)));

        try {
            receive(
                await send(
                    EditorPanelController.settleMany({
                        content: contentId,
                        code: panel.code,
                        panel: panel.id,
                    }),
                    { suggestions: ids, used },
                ),
            );
        } catch {
            showToast({ type: 'error', message: __(PANEL_WORDS.offline) });
        }
    };

    const used = (suggestion: PanelSuggestion, undo: () => void) => {
        showToast({
            type: 'success',
            message: __(WORDS.used),
            action: { label: __('Undo'), onClick: undo },
        });
        void settle(suggestion, { used: true });
    };

    /** The editor's own undo, only while its last change is still this one. */
    const undoWhole = (editor: Editor) => {
        const after = editor.state.doc;

        return () => {
            if (editor.state.doc.eq(after)) {
                editor.chain().focus().undo().run();
            } else {
                showToast({ type: 'error', message: __(WORDS.changedSince) });
            }
        };
    };

    /** Where a link suggestion goes now, with the words the person chose. */
    const placeOf = (suggestion: PanelSuggestion): LinkPlace | NoPlace => {
        const { change } = suggestion;

        if (apply.editor === null || change.kind !== 'link') {
            return 'missing';
        }

        const chosen = words[suggestion.id];

        return chosen !== undefined && change.context !== null
            ? placeOfWords(apply.editor, change.context, chosen)
            : placeOfPhrase(
                  apply.editor,
                  change.phrase,
                  change.occurrence,
                  change.context,
              );
    };

    const problem = (suggestion: PanelSuggestion, line: string) =>
        setProblems((was) => ({ ...was, [suggestion.id]: line }));

    const noPlace = (why: NoPlace) =>
        __(why === 'missing' ? WORDS.phraseGone : WORDS.matchGone);

    /** Makes a change other than a link's or a whole article's; null when it couldn't. */
    const change = async (suggestion: PanelSuggestion): Promise<Undo> => {
        const wanted = suggestion.change;

        switch (wanted.kind) {
            case 'title':
                return apply.title(wanted.title);
            case 'field':
                return apply.field(wanted.key, wanted.value);
            case 'terms': {
                const undo = await apply.terms(wanted);

                if (undo === null) {
                    problem(suggestion, __(WORDS.termsFailed));
                }

                return undo;
            }
            default:
                return null;
        }
    };

    const use = async (suggestion: PanelSuggestion) => {
        problem(suggestion, '');
        setResult(null);

        if (suggestion.change.kind === 'body') {
            setOpened(suggestion.id);

            return;
        }

        if (suggestion.change.kind === 'link') {
            const place = placeOf(suggestion);

            if (typeof place === 'string' || apply.editor === null) {
                problem(
                    suggestion,
                    noPlace(typeof place === 'string' ? place : 'missing'),
                );

                return;
            }

            used(
                suggestion,
                addLinksUndoable(apply.editor, [
                    { place, itemId: suggestion.change.itemId },
                ]).undo,
            );

            return;
        }

        setWorking(suggestion.id);
        const undo = await change(suggestion);
        setWorking(null);

        if (undo !== null) {
            used(suggestion, undo);
        }
    };

    const shown = [
        ...returned,
        ...suggestions.filter(
            (each) => !returned.some((back) => back.id === each.id),
        ),
    ].filter((each) => !gone.includes(each.id));
    // A whole article is reviewed on its own, so it is never one of several.
    const together = shown.filter((each) => each.change.kind !== 'body');
    const chosen = together.filter((each) => ticked.includes(each.id));

    const useChosen = async () => {
        setBusy(true);
        setProblems({});

        const undos: (() => void)[] = [];
        const done: PanelSuggestion[] = [];
        const links: {
            suggestion: PanelSuggestion;
            place: LinkPlace;
            itemId: string;
        }[] = [];

        for (const suggestion of chosen) {
            if (suggestion.change.kind === 'link') {
                continue;
            }

            const undo = await change(suggestion);

            if (undo !== null) {
                undos.push(undo);
                done.push(suggestion);
            }
        }

        // The links' places are found after the waiting, as typing meanwhile moves the words (issue 1675).
        for (const suggestion of chosen) {
            if (suggestion.change.kind !== 'link') {
                continue;
            }

            const place = placeOf(suggestion);

            if (typeof place === 'string') {
                problem(suggestion, noPlace(place));
            } else {
                links.push({
                    suggestion,
                    place,
                    itemId: suggestion.change.itemId,
                });
            }
        }

        if (apply.editor !== null && links.length > 0) {
            const { skipped, undo } = addLinksUndoable(apply.editor, links);
            links.forEach((link, index) =>
                skipped.includes(index)
                    ? problem(link.suggestion, __(WORDS.overlap))
                    : done.push(link.suggestion),
            );
            undos.push(undo);
        }

        setResult({
            used: done.length,
            failed: chosen.length - done.length,
            links: chosen.every((each) => each.change.kind === 'link'),
            undo: () => {
                [...undos].reverse().forEach((undo) => undo());
                const ids = done.map((each) => each.id);
                setReturned((was) => [
                    ...was.filter((each) => !ids.includes(each.id)),
                    ...done,
                ]);
                setGone((was) => was.filter((id) => !ids.includes(id)));
                setResult(null);
            },
        });
        setTicked([]);
        setBusy(false);

        if (done.length > 0) {
            void settleMany(done, true);
        }
    };

    // The article shows where the ticked links, and the one being changed, would go.
    const shownPlaces = shown
        .filter(
            (each) => ticked.includes(each.id) || words[each.id] !== undefined,
        )
        .map(placeOf)
        .filter((place): place is LinkPlace => typeof place !== 'string');
    usePlacesShown(apply.editor, shownPlaces);

    return (
        <div className="grid grid-cols-1 gap-3">
            {result !== null && (
                <div
                    role="status"
                    data-test="panel-suggestions-result"
                    className={cn(
                        'rounded-md px-3 py-2',
                        result.used > 0
                            ? 'bg-ok-soft text-ok-ink'
                            : 'bg-warn-soft text-warn-ink',
                    )}
                >
                    {resultLine(result)}{' '}
                    {result.used > 0 && (
                        <TextButton
                            type="button"
                            className="text-inherit"
                            onClick={result.undo}
                        >
                            {__('Undo')}
                        </TextButton>
                    )}
                </div>
            )}
            {together.length > 1 && (
                <Label className="flex min-h-6 items-center gap-2 font-medium">
                    <Checkbox
                        checked={
                            chosen.length === together.length
                                ? true
                                : chosen.length > 0
                                  ? 'indeterminate'
                                  : false
                        }
                        data-test="panel-suggestions-all"
                        onCheckedChange={(on) =>
                            setTicked(
                                on === true
                                    ? together.map((each) => each.id)
                                    : [],
                            )
                        }
                    />
                    {__('Select all')}
                    <span className="text-ink-3 ms-auto font-normal">
                        {chosen.length > 0
                            ? __(':count selected', { count: chosen.length })
                            : __n(
                                  ':count suggestion|:count suggestions',
                                  shown.length,
                              )}
                    </span>
                </Label>
            )}
            <ul
                className="grid grid-cols-1 gap-3"
                data-test="panel-suggestions"
            >
                {shown.map((suggestion) => {
                    const selectable =
                        together.length > 1 &&
                        suggestion.change.kind !== 'body';
                    const on = ticked.includes(suggestion.id);
                    const own = adjustable(suggestion.change);
                    const range = own && (words[suggestion.id] ?? own.words);

                    return (
                        <li
                            key={suggestion.id}
                            data-test={`panel-suggestion-${suggestion.id}`}
                            className={cn(
                                'grid grid-cols-1 gap-2 rounded-md border p-3',
                                on
                                    ? 'border-accent bg-accent-soft'
                                    : 'border-line',
                            )}
                        >
                            <div className="flex items-start gap-2">
                                {selectable && (
                                    <Checkbox
                                        checked={on}
                                        aria-label={__('Select “:label”', {
                                            label: suggestion.label,
                                        })}
                                        data-test="panel-suggestion-tick"
                                        onCheckedChange={(next) =>
                                            setTicked((was) =>
                                                next === true
                                                    ? [...was, suggestion.id]
                                                    : was.filter(
                                                          (id) =>
                                                              id !==
                                                              suggestion.id,
                                                      ),
                                            )
                                        }
                                    />
                                )}
                                <p className="text-ink min-w-0 font-medium">
                                    {suggestion.label}
                                </p>
                            </div>
                            {suggestion.detail !== '' && (
                                <p className="text-ink-2">
                                    {suggestion.detail}
                                </p>
                            )}
                            {own !== null && range !== null ? (
                                <LinkWords
                                    sentence={own.sentence}
                                    range={range}
                                    target={
                                        suggestion.change.kind === 'link'
                                            ? suggestion.change.target
                                            : ''
                                    }
                                    onChange={(next) =>
                                        setWords((was) => ({
                                            ...was,
                                            [suggestion.id]: next,
                                        }))
                                    }
                                />
                            ) : (
                                <ChangeLine change={suggestion.change} />
                            )}

                            {opened === suggestion.id &&
                            suggestion.change.kind === 'body' ? (
                                <Proposal
                                    before={
                                        apply.editor?.getText({
                                            blockSeparator: '\n\n',
                                        }) ?? ''
                                    }
                                    after={plainText(
                                        suggestion.change.document,
                                    )}
                                    onUse={() => {
                                        const wanted = suggestion.change;

                                        if (
                                            wanted.kind === 'body' &&
                                            apply.editor !== null &&
                                            applyBody(
                                                apply.editor,
                                                wanted.document,
                                            )
                                        ) {
                                            setOpened(null);
                                            used(
                                                suggestion,
                                                undoWhole(apply.editor),
                                            );
                                        }
                                    }}
                                    onDiscard={() => {
                                        setOpened(null);
                                        void settle(suggestion, {
                                            used: false,
                                        });
                                    }}
                                />
                            ) : (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        loading={working === suggestion.id}
                                        data-test="panel-suggestion-use"
                                        onClick={() => void use(suggestion)}
                                    >
                                        {suggestion.change.kind === 'body'
                                            ? __('Review the changes')
                                            : __('Use')}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        data-test="panel-suggestion-discard"
                                        onClick={() =>
                                            void settle(suggestion, {
                                                used: false,
                                            })
                                        }
                                    >
                                        {__('Discard')}
                                    </Button>
                                    {suggestion.answers.map((answer) => (
                                        <Button
                                            key={answer.id}
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            data-test={`panel-suggestion-answer-${answer.id}`}
                                            onClick={() =>
                                                void settle(suggestion, {
                                                    used: false,
                                                    answer: answer.id,
                                                })
                                            }
                                        >
                                            {answer.label}
                                        </Button>
                                    ))}
                                </div>
                            )}

                            {(problems[suggestion.id] ?? '') !== '' && (
                                <p role="alert" className="text-danger-ink">
                                    {problems[suggestion.id]}
                                </p>
                            )}
                        </li>
                    );
                })}
            </ul>
            {chosen.length > 0 && (
                <div
                    className="border-line bg-chrome sticky bottom-0 flex flex-wrap gap-2 border-t py-3"
                    data-test="panel-suggestions-chosen"
                >
                    <Button
                        type="button"
                        variant="primary"
                        loading={busy}
                        data-test="panel-suggestions-use"
                        onClick={() => void useChosen()}
                    >
                        {__('Use :count', { count: chosen.length })}
                    </Button>
                    <Button
                        type="button"
                        variant="neutral"
                        disabled={busy}
                        data-test="panel-suggestions-discard"
                        onClick={() => {
                            setResult(null);
                            void settleMany(chosen, false);
                        }}
                    >
                        {__('Discard :count', { count: chosen.length })}
                    </Button>
                </div>
            )}
        </div>
    );
}

/** The name the editor's stylesheet gives the places a ticked link would take. */
const PLACES = 'teme-suggested-link';

/**
 * Marks these places in the article while the panel is open, with the
 * browser's own highlights: nothing is added to the document, and a browser
 * without them shows none.
 */
function usePlacesShown(editor: Editor | null, places: LinkPlace[]) {
    const key = places.map(({ from, to }) => `${from}-${to}`).join();

    useEffect(() => {
        if (
            editor === null ||
            key === '' ||
            typeof Highlight === 'undefined' ||
            CSS.highlights === undefined
        ) {
            return;
        }

        const ranges = key.split(',').map((place) => {
            const [from, to] = place.split('-').map(Number);
            const range = document.createRange();
            const start = editor.view.domAtPos(from);
            const end = editor.view.domAtPos(to);
            range.setStart(start.node, start.offset);
            range.setEnd(end.node, end.offset);

            return range;
        });

        CSS.highlights.set(PLACES, new Highlight(...ranges));

        return () => {
            CSS.highlights.delete(PLACES);
        };
    }, [editor, key]);
}

/**
 * A link's words in their sentence, and the way to link one word fewer or
 * more before using it (issue 1188).
 */
function LinkWords({
    sentence,
    range,
    target,
    onChange,
}: {
    sentence: string;
    range: WordRange;
    target: string;
    onChange: (next: WordRange) => void;
}) {
    const { before, words, after } = around(sentence, range);
    const fewer = fewerWords(sentence, range);
    const more = moreWords(sentence, range);
    const count = countWords(sentence, range);

    return (
        <div className="grid gap-2" data-test="panel-suggestion-words">
            <p className="text-ink-2">
                {before}
                <span className="text-ink decoration-accent font-semibold underline decoration-2 underline-offset-2">
                    {words}
                </span>
                {after}
            </p>
            <p className="text-ink-2">{__('To :target', { target })}</p>
            <div className="flex items-center gap-2">
                <Button
                    type="button"
                    size="icon-sm"
                    variant="outline"
                    disabled={fewer === null}
                    aria-label={__('Fewer words in the link')}
                    onClick={() => fewer !== null && onChange(fewer)}
                >
                    <Minus aria-hidden="true" />
                </Button>
                <Button
                    type="button"
                    size="icon-sm"
                    variant="outline"
                    disabled={more === null}
                    aria-label={__('More words in the link')}
                    onClick={() => more !== null && onChange(more)}
                >
                    <Plus aria-hidden="true" />
                </Button>
                <span className="text-small text-ink-2" role="status">
                    {__n(':count word|:count words', count)}
                </span>
            </div>
        </div>
    );
}

/** What a suggestion would change, in words. */
function ChangeLine({ change }: { change: PanelChange }) {
    switch (change.kind) {
        case 'title':
            return (
                <p className="text-ink-2">
                    {__('Title: :title', { title: change.title })}
                </p>
            );
        case 'field':
            return (
                <p className="text-ink-2">
                    {__(':field: :value', {
                        field: change.label,
                        value:
                            change.value === null
                                ? __('(empty)')
                                : typeof change.value === 'boolean'
                                  ? change.value
                                      ? __('Yes')
                                      : __('No')
                                  : String(change.value),
                    })}
                </p>
            );
        case 'terms':
            return (
                <p className="text-ink-2">
                    {__(':taxonomy: :terms', {
                        taxonomy: change.taxonomyLabel,
                        terms: [
                            ...change.terms.map((term) => term.name),
                            ...change.create,
                        ].join(', '),
                    })}
                </p>
            );
        case 'link':
            return (
                <p className="text-ink-2">
                    {__('Link “:phrase” to :target', {
                        phrase: change.phrase,
                        target: change.target,
                    })}
                </p>
            );
        default:
            return (
                <p className="text-ink-2">
                    {__(
                        'Replaces the whole article. Review it before you use it.',
                    )}
                </p>
            );
    }
}
