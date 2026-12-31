import { Link } from '@inertiajs/react';
import { Form } from '@/components/form';
import type { Editor } from '@tiptap/core';
import { NodeSelection } from '@tiptap/pm/state';
import {
    ArrowLeft,
    CalendarClock,
    ChevronDown,
    CircleCheck,
    Eye,
    Send,
    Trash2,
    X,
} from 'lucide-react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { createPortal } from 'react-dom';
import type { ReactNode } from 'react';
import ContentActionController from '@/actions/App/Http/Admin/Contents/ContentActionController';
import { ConfirmAction } from '@/components/confirm-action';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { PluginMark } from '@/components/ui/plugin-mark';
import { ScrollArea } from '@/components/ui/scroll-area';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { __ } from '@/lib/i18n';
import { nextWholeHour } from '@/lib/zoned-time';
import { compare } from '@/routes/content';
import type {
    CardManifestEntry,
    EditorAuthorChoice,
    EditorPerson,
    EditorReview,
    EditorSchedule,
    EditorSession,
    RailPane,
} from '@/types';
import { CardInspector } from './rail/card-inspector';
import type { RegionFacts } from './rail/checks';
import type { WritingCheck } from './rail/writing-checks';
import type { PluginCheckGroup, PluginCheckResult } from '@/types/editor';
import { ChecksPanel, RegionChecksPanel } from './rail/checks-panel';
import { OutlineSection } from './rail/document-panel';
import { RegionFactsSection, RegionHistory } from './rail/region-facts';
import { RailSection } from './rail/rail-section';
import { PublishPanel } from './rail/publish-panel';
import type { Visibility, VisibilityRefusal } from './rail/publish-panel';
import { TaxonomyPanel } from './rail/taxonomy-panel';
import { TranslationsSection } from './rail/translations-section';
import type { ChosenTerm } from './rail/taxonomy-panel';
import type { Discussion } from '@/lib/discussion';
import type { WhenChoice } from './rail/publish-when';
import {
    defaultAt,
    futureIso,
    SCHEDULE_WORDS,
    ScheduleControl,
} from './schedule-control';

/** The publishing decisions the action bar can make, each posted by the page. */
export type PublishingActions = {
    publish: () => void;
    schedule: (runAt: string, action: 'publish' | 'update') => void;
    cancelSchedule: () => void;
    submit: () => void;
    /** Publishes the submitted version now, or at `runAt` (I-437). */
    approve: (runAt?: string) => void;
    /** Whether the item went back to its writer. */
    sendBack: (note: string) => Promise<boolean>;
    /** Takes a live item off the site, a draft again. */
    unpublish: () => void;
};

export type RailContext = {
    pane: RailPane | null;
    openPane: (pane: RailPane) => void;
    closePane: (id?: string) => void;
    /** Closes the pane from its head, and puts focus back on what opened it. */
    leavePane: () => void;
};

const Rail = createContext<RailContext | null>(null);

/**
 * The rail's one pane (I-234), as state the page holds. A pane takes the
 * rail's whole height for a while: a card's settings, the assistant,
 * History or Share, and later a plugin's own (I-234). Opening one replaces
 * any other; closing it brings the sections back. There is no special case
 * per kind of pane.
 */
export function useRailPanes(): RailContext {
    const [pane, setPane] = useState<RailPane | null>(null);
    // What had focus as the pane opened, and its id, should the sections draw it again.
    const opener = useRef<{ element: HTMLElement; id: string } | null>(null);

    const openPane = useCallback((next: RailPane) => {
        const active = document.activeElement;

        if (active instanceof HTMLElement && active !== document.body) {
            opener.current = { element: active, id: active.id };
        }

        setPane(next);
    }, []);
    const closePane = useCallback(
        (id?: string) =>
            setPane((current) =>
                id === undefined || current?.id === id ? null : current,
            ),
        [],
    );
    const leavePane = useCallback(() => {
        const back = opener.current;

        setPane(null);
        opener.current = null;

        // Once the sections are drawn again.
        requestAnimationFrame(() => {
            const target =
                back === null
                    ? null
                    : back.element.isConnected
                      ? back.element
                      : back.id !== ''
                        ? document.getElementById(back.id)
                        : null;

            target?.focus();
        });
    }, []);

    return useMemo(
        () => ({ pane, openPane, closePane, leavePane }),
        [pane, openPane, closePane, leavePane],
    );
}

/** Gives the page's rail state, from useRailPanes(), to everything under it. */
export function RailScope({
    value,
    children,
}: {
    value: RailContext;
    children: ReactNode;
}) {
    return <Rail.Provider value={value}>{children}</Rail.Provider>;
}

/** The rail's pane, and the way to open or close it. */
export function useRail(): RailContext {
    const rail = useContext(Rail);

    if (rail === null) {
        throw new Error('useRail() needs a RailProvider around it.');
    }

    return rail;
}

/**
 * Selecting a card opens the card pane, CardInspector, and deselecting it
 * closes that pane. The pane is an ordinary occupant: another pane opened
 * over it replaces it.
 */
function useCardPane(editor: Editor | null, cards: CardManifestEntry[]) {
    const { openPane, closePane } = useRail();

    useEffect(() => {
        if (editor === null) {
            return;
        }

        const follow = () => {
            const { selection } = editor.state;
            const card =
                selection instanceof NodeSelection
                    ? cards.find(
                          (entry) => entry.name === selection.node.type.name,
                      )
                    : undefined;

            if (card === undefined) {
                closePane('card');

                return;
            }

            openPane({
                id: 'card',
                owner: 'core',
                title: card.label,
                render: () => <CardInspector editor={editor} cards={cards} />,
            });
        };

        editor.on('selectionUpdate', follow);

        return () => {
            editor.off('selectionUpdate', follow);
        };
    }, [editor, cards, openPane, closePane]);
}

/**
 * The rail's pinned action bar: the one place publishing decisions are made.
 * What it offers follows the article's state and what this person may do —
 * the policy's publish ability on this item, never a role name. A pending
 * review offers no Publish: publishing around it would skip the review the
 * writer asked for.
 */
function ActionBar({
    session,
    status,
    schedule,
    review,
    siteTimezone,
    saveDisabled,
    onSave,
    onPreview,
    actions,
    busy,
    notice,
    when,
    onWhenChange,
    region = false,
    noun,
    unpublished,
    liveAddress,
    onShowLive,
    returning,
    setReturning,
    note,
    setNote,
}: {
    session: EditorSession;
    status: string;
    schedule: EditorSchedule | null;
    review: EditorReview | null;
    siteTimezone: string;
    saveDisabled: boolean;
    onSave: () => void;
    /** Saves, then opens the latest saved version in its own tab; null for a theme region. */
    onPreview: (() => void) | null;
    actions: PublishingActions;
    busy: boolean;
    notice: string | null;
    /** The Publish row's choice: now, or a set time. */
    when: WhenChoice;
    onWhenChange: (next: WhenChoice) => void;
    /** A theme region: Save draft and its one decision, with no more choices. */
    region?: boolean;
    /** The type's singular in lower case. */
    noun: string;
    /** Whether a live item has changes readers don't see yet. */
    unpublished: boolean;
    /** A live item's address on the site. */
    liveAddress: string;
    /** Shows a live item's card: view it, copy its link, share it. */
    onShowLive: () => void;
    /** The form that returns the item to its writer, and its note: kept by the rail, so a card's settings opening over this bar never lose them (issue 1527). */
    returning: boolean;
    setReturning: (open: boolean) => void;
    note: string;
    setNote: (note: string) => void;
}) {
    const split = session.can.publish && !region;
    const [approvingLater, setApprovingLater] = useState(false);
    const [approveAt, setApproveAt] = useState('');
    const [approveError, setApproveError] = useState<string | null>(null);
    const canPublish = session.can.publish;
    const live = status === 'published';
    const pending = review?.state === 'pending' ? review : null;
    const problem =
        schedule !== null &&
        (schedule.failedReason !== null || schedule.heldReason !== null);
    const waiting = schedule !== null && !problem;
    const disabled = saveDisabled || busy;

    // A set time is checked before anything is saved or sent: empty or past
    // is said under the field, which takes the focus.
    const scheduleChosen = () => {
        const runAt = futureIso(when.at, siteTimezone);

        if (runAt === null) {
            onWhenChange({ ...when, error: SCHEDULE_WORDS.past });
            document.getElementById('editor-when-at')?.focus();

            return;
        }

        actions.schedule(runAt, live ? 'update' : 'publish');
    };

    // The bar's one decision outside a review, by the Publish row's choice:
    // nothing while a schedule waits, unless it is being moved.
    const decision: { label: string; run: () => void } | null =
        pending !== null
            ? null
            : !canPublish
              ? {
                    label: live
                        ? __('Submit update for review')
                        : __('Submit for review'),
                    run: actions.submit,
                }
              : when.later
                ? {
                      label: live ? __('Schedule update') : __('Schedule'),
                      run: scheduleChosen,
                  }
                : waiting
                  ? null
                  : {
                        label: region
                            ? live
                                ? __('Update')
                                : __('Publish')
                            : live
                              ? __('Update the live :noun', { noun })
                              : __('Publish…'),
                        run: actions.publish,
                    };

    // Live, nothing waiting and nothing being chosen: there is nothing to save or update, only to look at.
    const settled =
        live && !region && !unpublished && pending === null && !when.later;

    const reviewButtons = (
        <>
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={busy}
                aria-expanded={returning}
                onClick={() => setReturning(!returning)}
            >
                {__('Return')}
            </Button>
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={busy}
                aria-expanded={approvingLater}
                onClick={() => {
                    // Opens on the next whole hour, as built.
                    const next = nextWholeHour(siteTimezone);
                    setApproveAt(`${next.date}T${next.time}`);
                    setApproveError(null);
                    setApprovingLater((open) => !open);
                }}
            >
                {__('Approve and schedule…')}
            </Button>
            <Button
                type="button"
                size="sm"
                disabled={busy}
                onClick={() => actions.approve()}
            >
                {__('Approve')}
            </Button>
        </>
    );

    return (
        <div
            data-slot="action-bar"
            className="bg-chrome sticky top-0 z-(--z-sticky) grid gap-2 p-4"
        >
            <div className="flex flex-wrap items-center gap-1">
                {onPreview !== null && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        data-test="editor-preview"
                        disabled={disabled}
                        onClick={onPreview}
                    >
                        <Eye />
                        {__('Preview')}
                        <span className="sr-only">
                            {__(', opens in a new tab')}
                        </span>
                    </Button>
                )}
                {split && decision !== null && (
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={disabled}
                                aria-label={__('More publishing choices')}
                            >
                                {__('More')}
                                <ChevronDown />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="start">
                            <DropdownMenuItem
                                onSelect={() => {
                                    onWhenChange({
                                        ...when,
                                        later: false,
                                        error: null,
                                    });
                                    actions.publish();
                                }}
                            >
                                <Send aria-hidden />
                                {live ? __('Update now') : __('Publish now')}
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={() => {
                                    onWhenChange({
                                        ...when,
                                        later: true,
                                        error: null,
                                    });
                                    requestAnimationFrame(() =>
                                        document
                                            .getElementById('editor-when-at')
                                            ?.focus(),
                                    );
                                }}
                            >
                                <CalendarClock aria-hidden />
                                {live
                                    ? __('Schedule the update…')
                                    : __('Schedule…')}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                )}
            </div>

            {live && !region && pending === null && (
                <p
                    role="status"
                    data-test="readers-see"
                    className="text-small text-ink-2 flex items-center gap-2"
                >
                    {unpublished ? (
                        __('You have changes readers can’t see yet.')
                    ) : (
                        <>
                            <CircleCheck
                                aria-hidden="true"
                                className="text-ok size-4 shrink-0"
                            />
                            {__('Live, and up to date.')}
                        </>
                    )}
                </p>
            )}

            {pending !== null && canPublish && (
                <div className="flex flex-wrap items-center gap-2">
                    {reviewButtons}
                </div>
            )}
            {pending === null && decision !== null && !settled && (
                <div className="grid" data-test="editor-decision">
                    <Button
                        type="button"
                        variant="primary"
                        disabled={disabled}
                        onClick={decision.run}
                    >
                        {decision.label}
                    </Button>
                </div>
            )}
            {/* Two buttons, as before an update: the panel under them must not move when it lands. */}
            {settled ? (
                <>
                    <Button asChild variant="neutral">
                        <a
                            href={liveAddress}
                            target="_blank"
                            rel="noreferrer"
                            data-test="editor-view-live"
                        >
                            <Eye aria-hidden="true" />
                            {__('View it')}
                            <span className="sr-only">
                                {__(', opens in a new tab')}
                            </span>
                        </a>
                    </Button>
                    <Button
                        type="button"
                        variant="neutral"
                        data-test="editor-live-card"
                        onClick={onShowLive}
                    >
                        {__('Copy its link or share it')}
                    </Button>
                </>
            ) : (
                <Button
                    type="button"
                    variant="neutral"
                    data-test="editor-save"
                    disabled={saveDisabled}
                    onClick={onSave}
                >
                    {live && !region
                        ? __('Save, not live yet')
                        : __('Save draft')}
                </Button>
            )}

            {pending !== null && (
                <div className="text-caption grid gap-1">
                    <p>
                        {canPublish
                            ? __('Submitted by :name.', {
                                  name:
                                      pending.submittedBy ??
                                      __('a removed account'),
                              })
                            : __('Waiting for review. Submitted by :name.', {
                                  name:
                                      pending.submittedBy ??
                                      __('a removed account'),
                              })}
                    </p>
                    {/* Never published, there is nothing to compare with (issue 47). */}
                    {(live || session.publishedAt !== null) && (
                        <Link
                            href={
                                compare(session.id, {
                                    query: { to: pending.revisionId },
                                }).url
                            }
                            className="text-accent-ink underline-offset-2 hover:underline"
                        >
                            {__('Compare with the published version')}
                        </Link>
                    )}
                </div>
            )}

            {pending !== null && canPublish && approvingLater && (
                <div className="grid gap-2">
                    <Label htmlFor="editor-approve-at">
                        {__('Date and time')}
                    </Label>
                    <ScheduleControl
                        id="editor-approve-at"
                        siteTimezone={siteTimezone}
                        value={approveAt}
                        onChange={(at) => {
                            setApproveAt(at);
                            setApproveError(null);
                        }}
                        error={approveError}
                    />
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            size="sm"
                            disabled={busy}
                            onClick={() => {
                                const runAt = futureIso(
                                    approveAt,
                                    siteTimezone,
                                );

                                if (runAt === null) {
                                    setApproveError(SCHEDULE_WORDS.past);
                                    document
                                        .getElementById('editor-approve-at')
                                        ?.focus();

                                    return;
                                }

                                actions.approve(runAt);
                                setApprovingLater(false);
                            }}
                        >
                            {__('Approve and schedule')}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => setApprovingLater(false)}
                        >
                            {__('Not now')}
                        </Button>
                    </div>
                </div>
            )}

            {pending !== null && canPublish && returning && (
                <form
                    noValidate
                    className="grid gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void actions.sendBack(note).then((went) => {
                            // Kept until it is sent, so a lost connection loses nothing.
                            if (went) {
                                setReturning(false);
                                setNote('');
                            }
                        });
                    }}
                >
                    <label
                        htmlFor="editor-return-note"
                        className="text-caption"
                    >
                        {__('What needs to change? The writer sees this.')}
                    </label>
                    <Textarea
                        id="editor-return-note"
                        required
                        maxLength={2000}
                        rows={3}
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                        onKeyDown={(event) => event.stopPropagation()}
                        className="text-small px-2"
                    />
                    <div className="flex gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={busy || note.trim() === ''}
                        >
                            {__('Return to the writer')}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => setReturning(false)}
                        >
                            {__('Not now')}
                        </Button>
                    </div>
                </form>
            )}

            {review?.state === 'returned' && (
                <div className="bg-warn-soft text-caption rounded-md px-2 py-1.5">
                    <p className="font-medium">{__('Returned for changes')}</p>
                    <p className="whitespace-pre-line">{review.note}</p>
                </div>
            )}

            {notice && (
                <p role="status" className="text-caption whitespace-pre-line">
                    {notice}
                </p>
            )}
        </div>
    );
}

/** The pane's body, rendered once into a node that moves between the rail and the larger dialog, so its state survives (DS 4.39). */
function PaneBody({
    pane,
    large,
    railSlot,
    dialogSlot,
}: {
    pane: RailPane;
    large: boolean;
    railSlot: HTMLElement | null;
    dialogSlot: HTMLElement | null;
}) {
    const [host] = useState(() => document.createElement('div'));

    useLayoutEffect(() => {
        const slot = large ? dialogSlot : railSlot;

        slot?.appendChild(host);

        return () => {
            host.remove();
        };
    }, [host, large, railSlot, dialogSlot]);

    return createPortal(pane.render(), host);
}

/**
 * One pane in the rail (docs/architecture/design-system.md, 4.39): a
 * sticky head with Back, the title (focused as the pane opens, unless it
 * opened from the text, as a selected card's does), the plug mark for a
 * plugin's, "Open larger" where the pane offers it, and Close. Open larger
 * moves the same body into a large dialog and back, its state kept.
 */
function PaneView({
    pane,
    noun,
    onBack,
}: {
    pane: RailPane;
    noun: string;
    onBack: () => void;
}) {
    const [large, setLarge] = useState(false);
    const [railSlot, setRailSlot] = useState<HTMLElement | null>(null);
    const [dialogSlot, setDialogSlot] = useState<HTMLElement | null>(null);
    const title = useRef<HTMLHeadingElement>(null);
    const larger = useRef<HTMLButtonElement>(null);
    const plugin = pane.owner !== 'core';

    useEffect(() => {
        const fromText =
            document.activeElement?.closest('.ProseMirror') !== null &&
            document.activeElement?.closest('.ProseMirror') !== undefined;

        if (!fromText) {
            title.current?.focus();
        }
    }, []);

    return (
        <div className="flex min-h-full flex-col">
            <div
                data-slot="pane-head"
                className="bg-chrome sticky top-0 z-(--z-sticky) flex h-14 shrink-0 items-center gap-1 px-2"
            >
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-label={__('Back to the :noun settings', { noun })}
                    title={__('Back to the :noun settings', { noun })}
                    onClick={onBack}
                >
                    <ArrowLeft />
                </Button>
                <h2
                    ref={title}
                    tabIndex={-1}
                    className="text-body focus-visible:ring-ring min-w-0 flex-1 truncate rounded-sm font-semibold outline-none focus-visible:ring-2"
                >
                    {pane.title}
                </h2>
                {plugin && <PluginMark name={pane.owner} iconOnly />}
                {pane.openLarger === true && (
                    <Button
                        ref={larger}
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setLarge(true)}
                    >
                        {__('Open larger')}
                    </Button>
                )}
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    aria-label={__('Close :name', { name: pane.title })}
                    title={__('Close :name', { name: pane.title })}
                    onClick={onBack}
                >
                    <X />
                </Button>
            </div>
            <div ref={setRailSlot} className="min-h-0 flex-1 pb-6" />
            <PaneBody
                pane={pane}
                large={large}
                railSlot={railSlot}
                dialogSlot={dialogSlot}
            />
            {pane.openLarger === true && (
                <Dialog open={large} onOpenChange={setLarge}>
                    <DialogContent
                        size="xl"
                        onCloseAutoFocus={(event) => {
                            event.preventDefault();
                            larger.current?.focus();
                        }}
                    >
                        <div className="flex items-center gap-2 pe-10">
                            <DialogTitle className="min-w-0 flex-1 truncate">
                                {pane.title}
                            </DialogTitle>
                            {plugin && <PluginMark name={pane.owner} />}
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => setLarge(false)}
                            >
                                {__('Back to the pane')}
                            </Button>
                        </div>
                        <DialogDescription className="sr-only">
                            {pane.title}
                        </DialogDescription>
                        <ScrollArea className="min-h-0 flex-1">
                            <div ref={setDialogSlot} />
                        </ScrollArea>
                    </DialogContent>
                </Dialog>
            )}
        </div>
    );
}

/**
 * The editor's rail: a pinned action bar over labelled sections, or one
 * pane in their place (docs/architecture/admin-design.md, Layout). Publish
 * never collapses (I-230); the others may. Delete sits last, behind a rule.
 */
export function EditorRail({
    session,
    editor,
    cards,
    siteUrl,
    typeSegment,
    status,
    publishedAt,
    slug,
    savedSlug,
    title,
    onChangeSlug,
    slugProblem = null,
    saveDisabled,
    onSave,
    onPreview,
    unpublished,
    liveAddress,
    onShowLive,
    actions,
    busy,
    schedule,
    review,
    siteTimezone,
    notice,
    writing,
    searchCount,
    regionFacts,
    region,
    onGoToWriting,
    onGoToSearch,
    pluginChecks,
    onGoToPlugin,
    chosenTerms,
    onTermsChange,
    primaryCategory,
    pluginSections,
    onOpenHistory,
    template,
    onChangeTemplate,
    discussion,
    onChangeDiscussion,
    visibility,
    readerPassword,
    passwordUnreadable,
    onChangeVisibility,
    themeRegion = false,
    under,
    author,
    authors,
    onChangeAuthor,
    noun,
    addressPattern,
    sticky,
    onChangeSticky,
}: {
    session: EditorSession;
    editor: Editor | null;
    cards: CardManifestEntry[];
    siteUrl: string;
    typeSegment: string | null;
    status: string;
    publishedAt: string | null;
    slug: string;
    /** The address last saved on the server. */
    savedSlug: string;
    /** The working title, for an emptied address field. */
    title: string;
    onChangeSlug: (slug: string) => Promise<string | null>;
    /** A taken-address message from a refused save. */
    slugProblem?: string | null;
    saveDisabled: boolean;
    onSave: () => void;
    /** Saves, then opens the latest saved version in its own tab; null for a theme region, which has no page. */
    onPreview: (() => void) | null;
    /** Whether a live item has changes readers don't see yet. */
    unpublished: boolean;
    /** A live item's address on the site. */
    liveAddress: string;
    /** Shows a live item's card: view it, copy its link, share it. */
    onShowLive: () => void;
    actions: PublishingActions;
    busy: boolean;
    schedule: EditorSchedule | null;
    review: EditorReview | null;
    siteTimezone: string;
    notice: string | null;
    /** The rail's writing checks. */
    writing: WritingCheck[];
    /** How many of Search and social's checks want a look. */
    searchCount: number;
    /** A theme region's own facts, checked in place of a post's search checks; absent for any other item. */
    regionFacts?: RegionFacts;
    /** The theme that uses a region, whether it is in use, and how many of its cards are hidden; null for any other item. */
    region: { themeName: string; inUse: boolean; hidden: number } | null;
    onGoToWriting: (check: WritingCheck['id']) => void;
    /** Goes to Search and social under the text; undefined for a theme's region, which has none. */
    onGoToSearch?: () => void;
    /** The plugins' checks, after core's (docs/guides/developers/plugins/seo.md). */
    pluginChecks?: PluginCheckGroup[];
    onGoToPlugin?: (code: string, result: PluginCheckResult) => void;
    chosenTerms: ChosenTerm[];
    onTermsChange: (next: ChosenTerm[]) => void;
    /** The primary category's choice, drawn under the first hierarchical taxonomy (I-881). */
    primaryCategory?: ReactNode;
    /** The plugins' own fields placed in the side panel, each its own section (docs/guides/developers/plugins/seo.md). */
    pluginSections?: ReactNode;
    onOpenHistory: () => void;
    /** The chosen template, '' for the default; null when the type has no template field. */
    template: string | null;
    onChangeTemplate: (value: string) => void;
    /** The Discussion row (I-687); null while comments are off or for a type that takes none. */
    discussion: { value: Discussion; closeAfterDays: number } | null;
    onChangeDiscussion: (value: Discussion) => Promise<string | null>;
    /** Who may read the item, and the password for whoever may set it (I-1700). */
    visibility: Visibility;
    readerPassword: string | null;
    passwordUnreadable: boolean;
    onChangeVisibility: (
        next: Visibility,
        password: string | null,
    ) => Promise<VisibilityRefusal | null>;
    /** A theme region, whose Publish panel keeps only its status, schedule and revisions. */
    themeRegion?: boolean;
    /** The row for the item it sits under; undefined for a type that doesn't nest. */
    under?: ReactNode;
    /** The item's author: the session's, or the one just chosen. */
    author: EditorPerson | null;
    /** The people the Author select offers; null for someone who may not change who wrote it. */
    authors: EditorAuthorChoice[] | null;
    /** Saves the author at once; answers the refusal's reason, or null. */
    onChangeAuthor: (id: number) => Promise<string | null>;
    /** The type's singular in lower case. */
    noun: string;
    /** The address pattern: it follows a change of author. */
    addressPattern: string;
    /** Whether the item sticks to the top of the blog; null for a type that has no pinning. */
    sticky: boolean | null;
    onChangeSticky: (on: boolean) => void;
}) {
    const [returning, setReturning] = useState(false);
    const [note, setNote] = useState('');
    const { pane, leavePane } = useRail();
    const [when, setWhen] = useState<WhenChoice>(() => ({
        later: false,
        at: defaultAt(siteTimezone),
        error: null,
    }));

    // A decision that lands puts the choice back to Immediately; a cancelled
    // confirmation leaves it as it was.
    useEffect(() => {
        setWhen((current) => ({ ...current, later: false, error: null }));
    }, [status, schedule?.runAt]);

    useCardPane(editor, cards);

    // When and where it goes live, who reads it and who wrote it, at the top; what is rarely changed, folded at the end (issue 1377).
    const publishPart = (part: 'when' | 'more') => (
        <PublishPanel
            part={part}
            status={status}
            review={review}
            publishedAt={publishedAt}
            slug={slug}
            savedSlug={savedSlug}
            title={title}
            addressPattern={addressPattern}
            siteUrl={siteUrl}
            templates={session.templates}
            template={template}
            onChangeTemplate={onChangeTemplate}
            themeRegion={themeRegion}
            under={under}
            author={author}
            authors={authors}
            onChangeAuthor={onChangeAuthor}
            noun={noun}
            revisionCount={session.revisionCount}
            canEdit={session.can.edit}
            onChangeSlug={onChangeSlug}
            slugProblem={slugProblem}
            onOpenHistory={onOpenHistory}
            schedule={schedule}
            siteTimezone={siteTimezone}
            discussion={discussion}
            canSetDiscussion={session.can.publish}
            onChangeDiscussion={onChangeDiscussion}
            visibility={visibility}
            readerPassword={readerPassword}
            passwordUnreadable={passwordUnreadable}
            canSetVisibility={session.can.publish}
            onChangeVisibility={onChangeVisibility}
            canPublish={session.can.publish}
            when={when}
            onWhenChange={setWhen}
            onCancelSchedule={actions.cancelSchedule}
            busy={busy}
            sticky={sticky}
            onChangeSticky={onChangeSticky}
        />
    );

    const trash = session.can.delete && typeSegment !== null && (
        <div className="mt-auto px-4 pt-4 pb-6">
            <Form
                {...ContentActionController.action.form({
                    type: typeSegment,
                    content: session.id,
                    action: 'trash',
                })}
            >
                {({ errors }) => (
                    <>
                        <Button type="submit" variant="danger-quiet" size="sm">
                            <Trash2 />
                            {__('Move to trash')}
                        </Button>
                        <InputError message={errors.action} />
                    </>
                )}
            </Form>
        </div>
    );

    if (pane !== null) {
        return (
            <PaneView
                key={pane.id}
                pane={pane}
                noun={noun}
                onBack={leavePane}
            />
        );
    }

    return (
        <div className="flex min-h-full flex-col">
            <ActionBar
                returning={returning}
                setReturning={setReturning}
                note={note}
                setNote={setNote}
                session={session}
                status={status}
                schedule={schedule}
                review={review}
                siteTimezone={siteTimezone}
                saveDisabled={saveDisabled}
                onSave={onSave}
                onPreview={onPreview}
                actions={actions}
                busy={busy}
                notice={notice}
                when={when}
                onWhenChange={setWhen}
                region={themeRegion}
                noun={noun}
                unpublished={unpublished}
                liveAddress={liveAddress}
                onShowLive={onShowLive}
            />
            {region !== null && regionFacts !== undefined ? (
                <RegionFactsSection
                    themeName={region.themeName}
                    inUse={region.inUse}
                    hidden={region.hidden}
                    facts={regionFacts}
                />
            ) : (
                publishPart('when')
            )}
            <div className="grid gap-0.5">
                <TranslationsSection
                    session={session}
                    typeSegment={typeSegment}
                />
                <TaxonomyPanel
                    taxonomies={session.taxonomies}
                    chosen={chosenTerms}
                    onChange={onTermsChange}
                    canAdd={session.can.manageTerms}
                    primaryCategory={primaryCategory}
                />
                {regionFacts ? (
                    <RegionChecksPanel facts={regionFacts} />
                ) : (
                    <ChecksPanel
                        checks={writing}
                        onGoTo={onGoToWriting}
                        searchCount={searchCount}
                        onGoToSearch={onGoToSearch}
                        pluginChecks={pluginChecks}
                        onGoToPlugin={onGoToPlugin}
                    />
                )}
                {editor !== null && regionFacts === undefined && (
                    <OutlineSection editor={editor} />
                )}
                {pluginSections}
                {regionFacts === undefined && (
                    <RailSection
                        title={__('More settings')}
                        testId="rail-section-more"
                        defaultOpen={false}
                    >
                        {publishPart('more')}
                        {status === 'published' && session.can.publish && (
                            <ConfirmAction
                                title={__('Take this :noun off the site?', {
                                    noun,
                                })}
                                description={__(
                                    'It becomes a draft again. Its address stops working until you publish it.',
                                )}
                                confirmLabel={__('Take it off')}
                                onConfirm={actions.unpublish}
                            >
                                <Button
                                    type="button"
                                    variant="neutral"
                                    size="sm"
                                    disabled={busy}
                                    data-test="editor-unpublish"
                                    className="justify-self-start"
                                >
                                    {__('Take it off the site')}
                                </Button>
                            </ConfirmAction>
                        )}
                        {trash}
                    </RailSection>
                )}
            </div>
            {regionFacts !== undefined && (
                <RegionHistory
                    revisionCount={session.revisionCount}
                    onOpenHistory={onOpenHistory}
                />
            )}
            {regionFacts !== undefined && trash}
        </div>
    );
}
