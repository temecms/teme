import {
    Head,
    Link,
    router,
    setLayoutProps,
    useHttp,
    usePage,
} from '@inertiajs/react';
import { Form } from '@/components/form';
import { ChevronDown, ImagePlus, Plus, X } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type {
    ComponentProps,
    FormEvent,
    KeyboardEvent,
    ReactNode,
} from 'react';
import BulkContentController from '@/actions/App/Http/Admin/Contents/BulkContentController';
import BulkMatchingController from '@/actions/App/Http/Admin/Contents/BulkMatchingController';
import ContentActionController from '@/actions/App/Http/Admin/Contents/ContentActionController';
import ContentListController from '@/actions/App/Http/Admin/Contents/ContentListController';
import ReviewController from '@/actions/App/Http/Admin/Contents/ReviewController';
import PluginListActionController from '@/actions/App/Http/Admin/PluginListActionController';
import { CommentsCell } from '@/components/comments/comments-cell';
import { ConfirmAction } from '@/components/confirm-action';
import { ParentPicker } from '@/components/content/parent-picker';
import type { ParentPage } from '@/components/content/parent-picker';
import {
    changedValues,
    PluginQuickFields,
} from '@/components/content/plugin-quick-fields';
import InputError from '@/components/input-error';
import { BulkBar } from '@/components/list/bulk-bar';
import {
    BulkEditDialog,
    useBulkBatches,
} from '@/components/list/bulk-edit-dialog';
import type {
    BulkChanges,
    BulkEditReport,
} from '@/components/list/bulk-edit-dialog';
import { BulkResult } from '@/components/list/bulk-result';
import { ColumnChooser } from '@/components/list/column-chooser';
import { pluginHolds } from '@/components/list/holds';
import { LongText } from '@/components/list/long-text';
import { ConfirmItems } from '@/components/list/confirm-items';
import { DataTable } from '@/components/list/data-table';
import type { Column, SortDirection } from '@/components/list/data-table';
import { DateFilter } from '@/components/list/date-filter';
import { EmptyState } from '@/components/list/empty-state';
import { ListPanel } from '@/components/list/filter-button';
import {
    ChoiceFilter,
    FilterRow,
    TermSearchFilter,
} from '@/components/list/filter-row';
import { LanguageMarks } from '@/components/list/language-marks';
import { ListTreeSwitch } from '@/components/list/list-tree-switch';
import { NumberedPager } from '@/components/list/numbered-pager';
import { PluginCell } from '@/components/list/plugin-cell';
import type { RowAction } from '@/components/list/row-actions';
import { RowLine } from '@/components/list/row-line';
import { RowMenu } from '@/components/list/row-menu';
import { SavedViews } from '@/components/list/saved-views';
import { SearchField } from '@/components/list/search-field';
import {
    matchingCount,
    ConfirmMatching,
    SelectAllMatching,
} from '@/components/list/select-all-matching';
import type { MatchingAction } from '@/components/list/select-all-matching';
import { TitleCell } from '@/components/list/title-cell';
import { MediaModal } from '@/components/media/media-modal';
import { InPageNav } from '@/components/patterns/in-page-nav';
import { ListPage } from '@/components/patterns/list-page';
import { PluginSpots } from '@/components/plugins/plugin-spots';
import type { ListPartProps } from '@/components/plugins/spot-props';
import { TermPicker } from '@/components/term-picker';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { Notice } from '@/components/ui/notice';
import { stageWords } from '@/components/editor/stage-chip';
import { PluginMark } from '@/components/ui/plugin-mark';
import { SelectField } from '@/components/ui/select-field';
import {
    Sheet,
    SheetBody,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { StatusPill } from '@/components/ui/status-pill';
import { TermChips } from '@/components/ui/term-chips';
import { TermLinks } from '@/components/list/term-links';
import { useCards } from '@/components/list/use-cards';
import { TextButton } from '@/components/ui/text-button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { choiceOf, DISCUSSION_CHOICES } from '@/lib/discussion';
import type { Discussion } from '@/lib/discussion';
import { __, __n } from '@/lib/i18n';
import { inTreeOrder } from '@/lib/term-tree';
import { shownTitle } from '@/lib/titles';
import { formatInZone, zonedInput, zonedToIso } from '@/lib/zoned-time';
import {
    edit as contentEdit,
    index as contentIndex,
    preview as contentPreview,
    tree as contentTree,
} from '@/routes/content';
import { show as showMedia } from '@/routes/media';
import type {
    BulkReport,
    ContentIndexPage,
    ContentListAction,
    ContentRow,
    ContentTab,
    FeaturedImage,
    MediaDetailsData,
    TermChip,
} from '@/types';
import type { CardLayout } from '@/types/list-pages';
import type { PluginCellValue } from '@/types/plugin-columns';
import { showToast } from '@/components/flash-toast';
import { useSectionCrumb } from '@/lib/crumbs';
import { formatDate, formatRecent, formatTime } from '@/lib/dates';

/** A title box saves on Enter, as a one-line field does: a title never holds a line break (issue 1216). */
function saveOnEnter(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key === 'Enter' && !event.nativeEvent.isComposing) {
        event.preventDefault();
        event.currentTarget.form?.requestSubmit();
    }
}

/** Line breaks pasted into a title become spaces. */
function oneLine(event: FormEvent<HTMLTextAreaElement>) {
    const box = event.currentTarget;

    if (/[\r\n]/.test(box.value)) {
        box.value = box.value.replace(/\s*[\r\n]+\s*/g, ' ');
    }
}

/** One of Quick edit's short groups, under its heading (issue 1234). */
function QuickEditGroup({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="grid gap-4 pt-2">
            <h3
                id={id}
                className="text-caption text-ink-3 font-semibold uppercase"
            >
                {title}
            </h3>
            {children}
        </section>
    );
}

function QuickEdit({
    row,
    page,
    onClose,
}: {
    row: ContentRow;
    page: ContentIndexPage;
    onClose: () => void;
}) {
    const { submit } = useHttp();
    const [terms, setTerms] = useState<Record<string, TermChip[]>>(() =>
        Object.fromEntries(
            page.typeTaxonomies.map((taxonomy) => [
                taxonomy.key,
                row.terms[taxonomy.key] ?? [],
            ]),
        ),
    );
    const [image, setImage] = useState<FeaturedImage | null>(row.featuredImage);
    const [discussion, setDiscussion] = useState<Discussion>(
        row.discussion?.value ?? 'open',
    );
    const termCount = Object.values(terms).reduce(
        (total, chosen) => total + chosen.length,
        0,
    );
    const [picking, setPicking] = useState(false);
    const [parent, setParent] = useState<ParentPage | null>(row.parent ?? null);
    const shownDate =
        row.publishedAt === null || row.publishedAt === undefined
            ? ''
            : zonedInput(row.publishedAt, page.siteTimezone);
    const [publishedAt, setPublishedAt] = useState(shownDate);
    const own = row.pluginValues ?? {};
    const [pluginValues, setPluginValues] = useState(own);
    const [day = '', time = ''] = publishedAt.split('T');
    const publishedIso =
        time === '' ? '' : zonedToIso(day, time, page.siteTimezone);

    return (
        <Form
            {...ContentActionController.details.form({
                type: page.type,
                content: row.id,
            })}
            // Only the plugins' values that changed, so a save never writes one over.
            transform={(data) => {
                const changed = changedValues(
                    page.quickEditFields,
                    own,
                    pluginValues,
                );

                return Object.keys(changed).length === 0
                    ? data
                    : { ...data, plugin_values: changed };
            }}
            onSuccess={onClose}
            className="flex min-h-0 flex-1 flex-col"
        >
            {({ processing, errors }) => (
                <>
                    {/* The fields scroll under the heading; the footer stays in view below them (issue 1216). */}
                    <SheetBody data-test="quick-edit-fields">
                        <input
                            type="hidden"
                            name="expected_revision_id"
                            value={row.workingRevisionId ?? ''}
                        />
                        <div className="flex items-start gap-3">
                            {page.takesFeaturedImage && (
                                <>
                                    <input
                                        type="hidden"
                                        name="featured_image_id"
                                        value={image?.id ?? ''}
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        data-test="quick-edit-image"
                                        aria-label={
                                            image
                                                ? __(
                                                      'Change the featured image',
                                                  )
                                                : __('Choose a featured image')
                                        }
                                        aria-describedby={`image-${row.id}-error`}
                                        onClick={() => setPicking(true)}
                                        className="text-ink-3 h-16 w-20 shrink-0 overflow-hidden p-0"
                                    >
                                        {image?.thumbUrl ? (
                                            <img
                                                src={image.thumbUrl}
                                                alt=""
                                                className="size-full object-cover"
                                            />
                                        ) : (
                                            <ImagePlus
                                                aria-hidden="true"
                                                className="size-5"
                                            />
                                        )}
                                    </Button>
                                </>
                            )}
                            <div className="grid min-w-0 flex-1 gap-2">
                                <Label htmlFor={`title-${row.id}`}>
                                    {__('Title')}
                                </Label>
                                <Textarea
                                    id={`title-${row.id}`}
                                    aria-describedby={`title-${row.id}-error`}
                                    name="title"
                                    rows={1}
                                    defaultValue={row.title}
                                    required
                                    onKeyDown={saveOnEnter}
                                    onInput={oneLine}
                                    className="field-sizing-content resize-none"
                                />
                                <InputError
                                    id={`title-${row.id}-error`}
                                    message={errors.title}
                                />
                            </div>
                        </div>
                        {page.takesFeaturedImage && image && (
                            <div className="grid gap-2">
                                <Label htmlFor={`alt-${row.id}`}>
                                    {__('Alt text for this :singular', {
                                        singular:
                                            page.labels.singular.toLowerCase(),
                                    })}
                                </Label>
                                <div className="flex items-center gap-2">
                                    {/* Fresh for each picture: the old one's words don't describe the new one (issue 1520). */}
                                    <Input
                                        key={image.id}
                                        id={`alt-${row.id}`}
                                        name="featured_image_alt"
                                        defaultValue={image.alt ?? ''}
                                        placeholder={__(
                                            "Leave empty to use the image's own",
                                        )}
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => setImage(null)}
                                    >
                                        {__('Remove picture')}
                                    </Button>
                                </div>
                            </div>
                        )}
                        {page.takesFeaturedImage && (
                            <>
                                <InputError
                                    id={`image-${row.id}-error`}
                                    message={
                                        errors[
                                            `fields.01K5Z0F1ED00000000000000F6`
                                        ]
                                    }
                                />
                                <MediaModal
                                    open={picking}
                                    onOpenChange={setPicking}
                                    kinds={['image']}
                                    action={__('Set featured image')}
                                    onChoose={([id]) => {
                                        if (!id) {
                                            return;
                                        }

                                        void submit(
                                            showMedia({ media: id }),
                                        ).then((details) => {
                                            const item =
                                                details as MediaDetailsData;
                                            setImage({
                                                id: item.id,
                                                title: item.title,
                                                thumbUrl: item.thumbUrl,
                                                alt: null,
                                                decorative: false,
                                            });
                                        });
                                    }}
                                />
                            </>
                        )}
                        <QuickEditGroup
                            title={__('The :singular', {
                                singular: page.labels.singular.toLowerCase(),
                            })}
                        >
                            <div className="grid gap-2">
                                <Label htmlFor={`slug-${row.id}`}>
                                    {__('Address')}
                                </Label>
                                <Input
                                    id={`slug-${row.id}`}
                                    aria-describedby={`slug-${row.id}-error`}
                                    name="slug"
                                    defaultValue={row.slug}
                                />
                                {row.status === 'published' && (
                                    <p className="text-ink-2 text-caption">
                                        {__(
                                            'Changing a published address takes effect at once. The old one sends readers to the new one.',
                                        )}
                                    </p>
                                )}
                                <InputError
                                    id={`slug-${row.id}-error`}
                                    message={errors.slug}
                                />
                            </div>
                            {/* As the author is: whoever may edit everyone's (issue 57). Sent only when changed. */}
                            {page.hasParent && page.can.changeAuthor && (
                                <div className="grid gap-2">
                                    <Label htmlFor={`parent-${row.id}`}>
                                        {__('Under')}
                                    </Label>
                                    <ParentPicker
                                        id={`parent-${row.id}`}
                                        content={row.id}
                                        value={parent}
                                        onChange={setParent}
                                        describedBy={`parent-${row.id}-error`}
                                        invalid={errors.parent !== undefined}
                                    />
                                    {parent?.id !== row.parent?.id && (
                                        <input
                                            type="hidden"
                                            name="parent_id"
                                            value={parent?.id ?? ''}
                                        />
                                    )}
                                    <InputError
                                        id={`parent-${row.id}-error`}
                                        message={errors.parent}
                                    />
                                </div>
                            )}
                            <div className="grid items-start gap-4 sm:grid-cols-2">
                                {page.can.changeAuthor && (
                                    <div className="grid gap-2">
                                        <Label htmlFor={`author-${row.id}`}>
                                            {__('Author')}
                                        </Label>
                                        <SelectField
                                            id={`author-${row.id}`}
                                            name="author_id"
                                            className="w-full"
                                            // With no author, the first one, as the native select picked.
                                            defaultValue={String(
                                                row.authorId ??
                                                    page.authors[0]?.value ??
                                                    '',
                                            )}
                                            options={
                                                // An author who can no longer write is not in the list; add the row's own, so the name shows and is kept (issue 67).
                                                row.authorId === null ||
                                                page.authors.some(
                                                    (author) =>
                                                        author.value ===
                                                        row.authorId,
                                                )
                                                    ? page.authors
                                                    : [
                                                          {
                                                              value: row.authorId,
                                                              label:
                                                                  row.authorName ??
                                                                  '—',
                                                          },
                                                          ...page.authors,
                                                      ]
                                            }
                                        />
                                    </div>
                                )}
                                {row.discussion !== null && (
                                    <div className="grid gap-2">
                                        <Label htmlFor={`discussion-${row.id}`}>
                                            {__('Discussion')}
                                        </Label>
                                        <SelectField
                                            id={`discussion-${row.id}`}
                                            aria-describedby={`discussion-${row.id}-meaning discussion-${row.id}-error`}
                                            // Sent only when changed, so a form opened
                                            // before someone else's change can't undo it.
                                            name={
                                                row.discussion.canSet &&
                                                discussion !==
                                                    row.discussion.value
                                                    ? 'discussion'
                                                    : undefined
                                            }
                                            className="w-full"
                                            value={discussion}
                                            onValueChange={(next) =>
                                                setDiscussion(
                                                    next as Discussion,
                                                )
                                            }
                                            disabled={!row.discussion.canSet}
                                            options={DISCUSSION_CHOICES.map(
                                                (choice) => ({
                                                    value: choice.value,
                                                    label: choice.label,
                                                }),
                                            )}
                                        />
                                        <p
                                            id={`discussion-${row.id}-meaning`}
                                            className="text-ink-2 text-caption"
                                        >
                                            {choiceOf(discussion).meaning}
                                            {!row.discussion.canSet &&
                                                ` ${__('Whoever publishes it sets this.')}`}
                                        </p>
                                        <InputError
                                            id={`discussion-${row.id}-error`}
                                            message={errors.discussion}
                                        />
                                    </div>
                                )}
                            </div>
                            {row.status === 'published' && (
                                <div className="grid gap-2">
                                    <Label htmlFor={`date-${row.id}`}>
                                        {__('Published')}
                                    </Label>
                                    <Input
                                        id={`date-${row.id}`}
                                        aria-describedby={`date-${row.id}-error`}
                                        type="datetime-local"
                                        value={publishedAt}
                                        onChange={(event) =>
                                            setPublishedAt(event.target.value)
                                        }
                                    />
                                    {/* Sent only when it was changed, on the site's clock as it is shown (issue 1465). */}
                                    {publishedAt !== shownDate && (
                                        <input
                                            type="hidden"
                                            name="published_at"
                                            value={publishedIso}
                                        />
                                    )}
                                    <InputError
                                        id={`date-${row.id}-error`}
                                        message={errors.published_at}
                                    />
                                </div>
                            )}
                        </QuickEditGroup>
                        {page.typeTaxonomies.length > 0 && (
                            <QuickEditGroup title={__('Sorting')}>
                                {page.typeTaxonomies.map((taxonomy) => (
                                    <TermPicker
                                        key={taxonomy.key}
                                        taxonomy={taxonomy.key}
                                        singular={taxonomy.singular}
                                        label={taxonomy.plural}
                                        canCreate={taxonomy.canCreate}
                                        segment={taxonomy.segment}
                                        value={terms[taxonomy.key] ?? []}
                                        onChange={(value) =>
                                            setTerms((current) => ({
                                                ...current,
                                                [taxonomy.key]: value,
                                            }))
                                        }
                                    />
                                ))}
                            </QuickEditGroup>
                        )}
                        {/* Sent when every term is removed, so clearing them
                        saves. A type with no taxonomies sends no terms at all,
                        so its kept terms stay as they are (I-417). */}
                        {page.typeTaxonomies.length > 0 && termCount === 0 && (
                            <input type="hidden" name="terms" value="" />
                        )}
                        {page.quickEditFields.map((group) => (
                            <PluginQuickFields
                                key={group.key}
                                group={group}
                                item={row.id}
                                values={pluginValues[group.key] ?? {}}
                                errors={errors}
                                onChange={(values) =>
                                    setPluginValues((current) => ({
                                        ...current,
                                        [group.key]: values,
                                    }))
                                }
                            />
                        ))}
                    </SheetBody>
                    <SheetFooter data-test="quick-edit-actions">
                        <TextButton
                            asChild
                            className="text-ink-2 me-auto shrink-0 font-normal"
                        >
                            <Link href={contentEdit(row.id)}>
                                {__('Open in the editor')}
                            </Link>
                        </TextButton>
                        <InputError
                            id={`quick-edit-${row.id}-error`}
                            message={errors.expected_revision_id}
                        />
                        <SheetClose asChild>
                            <Button type="button" variant="ghost">
                                {__('Cancel')}
                            </Button>
                        </SheetClose>
                        <Button
                            disabled={processing}
                            aria-describedby={`quick-edit-${row.id}-error`}
                        >
                            {__('Save')}
                        </Button>
                    </SheetFooter>
                </>
            )}
        </Form>
    );
}

/** The tabs a list shows, in v10's order: Mine and Private are reached by their address, and show only while open. */
const LIST_TABS = [
    'all',
    'published',
    'drafts',
    'scheduled',
    'review',
    'trash',
];

/** The list's tabs in LIST_TABS' order, with the open one added at the end when it is another. */
function listTabs(tabs: ContentTab[], current: string): ContentTab[] {
    const shown = LIST_TABS.map((key) =>
        tabs.find((tab) => tab.key === key),
    ).filter((tab) => tab !== undefined);
    const open = tabs.find(
        (tab) => tab.key === current && !LIST_TABS.includes(tab.key),
    );

    return open === undefined ? shown : [...shown, open];
}

/** The line under a list's name: Posts' and Pages' own, by the core type's key, and a plain one for a type made here. */
const DESCRIPTIONS: Record<string, () => string> = {
    post: () => __('Articles for the site.'),
    page: () =>
        __(
            'The site’s fixed pages: About, Contact, the policies. They sit outside the news feed.',
        ),
};

const describe = (typeKey: string): string =>
    DESCRIPTIONS[typeKey]?.() ?? __('Everything of this kind on the site.');

/** A row's title for a sentence: "Untitled" when it has none. */
const titleOf = (row: ContentRow): string => row.title.trim() || __('Untitled');

/** The state's tone and word: in the trash, a schedule that cannot run, a review, or its status, and Private for a live item only some may read. */
function stateOf(
    row: ContentRow,
    inTrash = false,
): { tone: ComponentProps<typeof StatusPill>['tone']; word: string } {
    // Later (I-1451): Sticky, Home page and Posts page, as WordPress lists them.
    if (inTrash || row.trashed) {
        return { tone: 'neutral', word: __('In Trash') };
    }

    if (row.status === 'published') {
        // A live item's update waiting for review says so first; then who may read it (I-1700).
        if (row.review !== null) {
            return { tone: 'warn', word: __('Update in review') };
        }

        if (row.visibility === 'private') {
            return { tone: 'neutral', word: __('Private') };
        }

        if (row.visibility === 'protected') {
            return { tone: 'neutral', word: __('Password protected') };
        }

        return { tone: 'ok', word: __('Published') };
    }

    if (row.status === 'scheduled') {
        return row.scheduleIssue === null
            ? { tone: 'info', word: __('Scheduled') }
            : { tone: 'warn', word: __('Schedule held') };
    }

    // Amber, with its triangle: someone has to act on it.
    if (row.status === 'review') {
        return { tone: 'warn', word: __('In review') };
    }

    // A stage is a kind of draft: the pill says it; a stage whose plugin is off stays, grey (issue 972).
    if (row.stage !== null) {
        return {
            tone: row.stage.on ? row.stage.tone : 'neutral',
            word: stageWords(row.stage),
        };
    }

    return { tone: 'neutral', word: __('Draft') };
}

/** Quick edit's line under its heading: "Draft · last changed today" (issue 1234). */
const lastChanged = (row: ContentRow, zone: string): string =>
    __(':state · last changed :when', {
        state: stateOf(row).word,
        when: formatRecent(
            row.updatedAt,
            { today: () => __('today'), yesterday: () => __('yesterday') },
            Date.now(),
            zone,
        ),
    });

/**
 * A row's state as a word on its pill, in the Status column
 * (docs/proposals/content-lists.md), with why a held schedule cannot run and
 * the mark of the plugin a stage comes from.
 */
function StatusCell({ row, inTrash }: { row: ContentRow; inTrash: boolean }) {
    const { tone, word } = stateOf(row, inTrash);

    if (!inTrash && !row.trashed) {
        if (row.status === 'scheduled' && row.scheduleIssue !== null) {
            return (
                <Tooltip>
                    <TooltipTrigger asChild>
                        <StatusPill tone={tone} tabIndex={0}>
                            {word}
                        </StatusPill>
                    </TooltipTrigger>
                    <TooltipContent>{scheduleReason(row)}</TooltipContent>
                </Tooltip>
            );
        }

        if (row.status === 'draft' && row.stage !== null) {
            return (
                <span className="inline-flex items-center gap-1">
                    <StatusPill tone={tone} data-test="stage-pill">
                        {word}
                    </StatusPill>
                    {row.stage.on && (
                        <PluginMark name={row.stage.plugin} iconOnly />
                    )}
                </span>
            );
        }
    }

    return <StatusPill tone={tone}>{word}</StatusPill>;
}

/** Why a scheduled item cannot publish as things stand, in today's words. */
const scheduleReason = (row: ContentRow): string =>
    row.scheduleIssue === 'failed' ? __('Failed') : __('Held');

/**
 * What goes on a row's line (I-3398): Edit, Quick edit, and View for a live
 * item or Preview for anything else; in the trash, Restore. Each in a new
 * tab when it leaves the admin.
 */
function lineActions(
    row: ContentRow,
    page: ContentIndexPage,
    quickEdit: () => void,
): RowAction[] {
    if (row.trashed) {
        return [
            {
                id: 'restore',
                owner: 'core',
                label: __('Restore'),
                form: ContentActionController.action.form({
                    type: page.type,
                    content: row.id,
                    action: 'restore',
                }),
            },
        ];
    }

    const look: RowAction =
        row.viewUrl !== null
            ? {
                  id: 'view',
                  owner: 'core',
                  label: __('View'),
                  href: row.viewUrl,
                  newTab: true,
              }
            : {
                  id: 'preview',
                  owner: 'core',
                  label: __('Preview'),
                  href: contentPreview(row.id).url,
                  newTab: true,
              };

    // Other people's unpublished work is listed, and only looked at (I-409).
    if (!row.canEdit) {
        return [look];
    }

    return [
        {
            id: 'edit',
            owner: 'core',
            label: __('Edit'),
            href: contentEdit(row.id).url,
        },
        {
            id: 'quick-edit',
            owner: 'core',
            label: __('Quick edit'),
            onSelect: quickEdit,
        },
        look,
    ];
}

/**
 * What goes in a row's "…" menu (I-3398): at most one state action, then
 * plugins' actions (none yet: I-200), then Trash; in the trash, Delete
 * permanently, which asks first. A row the person may not edit has none.
 */
function menuActions(row: ContentRow, page: ContentIndexPage): RowAction[] {
    if (!row.canEdit) {
        return [];
    }

    const action = (
        name: 'trash' | 'publish' | 'unpublish',
        label: string,
        destructive = false,
    ): RowAction => ({
        id: name,
        owner: 'core',
        label,
        destructive,
        form: ContentActionController.action.form({
            type: page.type,
            content: row.id,
            action: name,
        }),
    });

    if (row.trashed) {
        return [
            {
                id: 'delete',
                owner: 'core',
                label: __('Delete permanently'),
                destructive: true,
                form: ContentActionController.destroy.form({
                    type: page.type,
                    content: row.id,
                }),
                wrap: (button) => (
                    <ConfirmAction
                        title={__('Delete “:title” permanently?', {
                            title: titleOf(row),
                        })}
                        description={__(
                            '“:title” and all its revisions are deleted. This can’t be undone.',
                            { title: titleOf(row) },
                        )}
                        confirmLabel={__('Delete permanently')}
                    >
                        {button}
                    </ConfirmAction>
                ),
            },
        ];
    }

    // Publishing around a pending review would skip the review the writer
    // asked for: whoever may decide is offered Approve in its place, and
    // anyone else neither.
    const state: RowAction[] = row.review?.canDecide
        ? [
              {
                  id: 'approve',
                  owner: 'core',
                  label: __('Approve'),
                  form: ReviewController.approve.form(row.id),
                  fields: { review_id: row.review.id },
              },
          ]
        : page.can.publish && row.status !== 'published' && row.review === null
          ? [action('publish', __('Publish'))]
          : page.can.publish && row.status === 'published'
            ? [action('unpublish', __('Revert to draft'))]
            : [];

    // A plugin's row actions come after the state change and before Trash, at most two (contributes.listActions).
    const plugins: RowAction[] = (page.listActions ?? [])
        .filter((plugin) => plugin.row)
        .map((plugin) => pluginAction(plugin, row));

    return [...state, ...plugins, action('trash', __('Trash'), true)];
}

/** One of a plugin's list actions on one row: its form posts the row's ID, and a confirm sentence asks first. */
function pluginAction(plugin: ContentListAction, row: ContentRow): RowAction {
    return {
        id: `${plugin.code}:${plugin.id}`,
        owner: plugin.code,
        label: plugin.label,
        form: PluginListActionController.run.form({
            code: plugin.code,
            action: plugin.id,
        }),
        fields: { item: row.id },
        wrap:
            plugin.confirm === null
                ? undefined
                : (button) => (
                      <ConfirmAction
                          title={plugin.label}
                          description={plugin.confirm ?? ''}
                          confirmLabel={plugin.label}
                          confirmVariant="default"
                      >
                          {button}
                      </ConfirmAction>
                  ),
    };
}

/**
 * When the row happened, or will, on the site's clock. The second line
 * shows its time and state; the title also names the zone.
 */
function DateCell({ row, page }: { row: ContentRow; page: ContentIndexPage }) {
    if (row.status === 'scheduled' && row.scheduledFor !== null) {
        const when = `${formatInZone(row.scheduledFor, page.siteTimezone)} (${page.siteTimezone})`;

        return (
            <span className="grid" title={when}>
                <span>{formatDate(row.scheduledFor, page.siteTimezone)}</span>
                <span
                    className={
                        row.scheduleIssue === 'failed'
                            ? 'text-small text-danger-ink'
                            : row.scheduleIssue === 'held'
                              ? 'text-small text-warn-ink'
                              : 'text-small text-ink-3'
                    }
                >
                    {formatTime(row.scheduledFor, page.siteTimezone)} ·{' '}
                    {row.scheduleIssue === null
                        ? __('Scheduled')
                        : scheduleReason(row)}
                </span>
            </span>
        );
    }

    if (row.review !== null) {
        const when = `${formatInZone(row.review.submittedAt, page.siteTimezone)} (${page.siteTimezone})`;
        const by = row.review.submittedBy ?? __('a removed account');

        return (
            <span
                className="grid"
                title={__('Submitted :when by :name', { when, name: by })}
            >
                <span>
                    {formatDate(row.review.submittedAt, page.siteTimezone)}
                </span>
                <span className="text-small text-ink-3">
                    {formatTime(row.review.submittedAt, page.siteTimezone)} ·{' '}
                    {__('In review')}
                </span>
            </span>
        );
    }

    // Live is published and not in the trash: a reverted draft keeps its
    // published date, and an item in the trash keeps its status.
    const live = row.status === 'published' && !row.trashed;

    const at = live ? (row.publishedAt ?? row.updatedAt) : row.updatedAt;

    return (
        <span
            className="grid"
            title={`${formatInZone(at, page.siteTimezone)} (${page.siteTimezone})`}
        >
            <span>{formatDate(at, page.siteTimezone)}</span>
            <span className="text-small text-ink-3">
                {formatTime(at, page.siteTimezone)} ·{' '}
                {live ? __('Published') : __('Last edited')}
            </span>
        </span>
    );
}

/** The Date column on one line, for a card on a phone: "Edited 23 Dec 2026, 20:46". */
function dateLine(row: ContentRow, page: ContentIndexPage): string {
    const at = (moment: string) =>
        __(':date, :time', {
            date: formatDate(moment, page.siteTimezone),
            time: formatTime(moment, page.siteTimezone),
        });

    if (row.status === 'scheduled' && row.scheduledFor !== null) {
        const date = at(row.scheduledFor);

        return row.scheduleIssue === null
            ? __('Goes live :date', { date })
            : __(':reason: :date', { reason: scheduleReason(row), date });
    }

    if (row.review !== null) {
        return __('Sent :date', { date: at(row.review.submittedAt) });
    }

    return row.status === 'published' && !row.trashed
        ? at(row.publishedAt ?? row.updatedAt)
        : __('Edited :date', { date: at(row.updatedAt) });
}

/** The Date column in a few words, for under the title when the column has no room. */
function dateWords(row: ContentRow, page: ContentIndexPage): string {
    if (row.status === 'scheduled' && row.scheduledFor !== null) {
        return __('goes live :date', {
            date: formatDate(row.scheduledFor, page.siteTimezone),
        });
    }

    if (row.status === 'published' && !row.trashed) {
        return formatDate(row.publishedAt ?? row.updatedAt, page.siteTimezone);
    }

    return __('changed :date', {
        date: formatDate(row.updatedAt, page.siteTimezone),
    });
}

/** A plugin's cell in words, with its column's name before it; null when it is empty. */
function pluginWords(
    label: string,
    value: PluginCellValue | undefined,
): string | null {
    if (value === undefined || value.kind === 'group') {
        return null;
    }

    return __(':label: :value', {
        label,
        value:
            value.kind === 'number'
                ? value.value.toLocaleString()
                : value.value,
    });
}

/** Each optional column's declared width (docs/architecture/design-system.md, section 4.26). */
const WIDTHS: Record<string, number> = {
    author: 128,
    comments: 116,
    date: 172,
    views: 116,
};

/** The type whose cards show its columns on a phone (issue 1796). */
const CARDS_WITH_COLUMNS = 'post';

export default function ContentIndex(page: ContentIndexPage) {
    const { preferences, contentTypes } = usePage().props;
    // The type's key names its columns preference; the URL carries its segment.
    const typeKey =
        contentTypes.find((type) => type.segment === page.type)?.key ??
        page.type;
    const shownColumns = preferences[`lists.${typeKey}.columns`];
    const [selected, setSelected] = useState<string[]>([]);
    const [moreFiltersOpen, setMoreFiltersOpen] = useState(false);
    // The row ticked last, for Shift+click to tick the rows between.
    const lastTicked = useRef<string | null>(null);
    const shiftHeld = useRef(false);
    // Every match of the list, not only the page's rows (I-143).
    const [allMatching, setAllMatching] = useState(false);
    const [confirming, setConfirming] = useState<MatchingAction | null>(null);
    // Titles by default; the text is the published revision's (SearchText).
    const [searchIn, setSearchIn] = useState(
        page.filters.in === 'body' ? 'body' : 'title',
    );
    const [editing, setEditing] = useState<string | null>(null);
    // What opened Quick edit, to take the focus back to when it closes.
    const opener = useRef<HTMLElement | null>(null);
    const [bulkEditing, setBulkEditing] = useState(false);
    // Bulk Edit sets no flash: its report is the dialog's own, added up
    // from its batches.
    const [editReport, setEditReport] = useState<
        (BulkEditReport & { undone?: boolean }) | null
    >(null);
    const sendBatches = useBulkBatches(page.type);
    // The report the person closed, by itself: the next one shows again.
    const [bulkClosed, setBulkClosed] = useState<BulkReport | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [bulkBusy, setBulkBusy] = useState(false);
    const [bulkError, setBulkError] = useState<string | null>(null);
    const [undoClosed, setUndoClosed] = useState(() =>
        sessionStorage.getItem('teme:undo-closed'),
    );
    const [dateOpen, setDateOpen] = useState(false);
    const searchRef = useRef<HTMLInputElement>(null);

    // Any new rows (a visit, a reload) go back to the page's own selection.
    useEffect(() => setAllMatching(false), [page.rows]);

    // One of this person's jobs ended, perhaps one moving these rows: catch up (I-143).
    useEffect(() => {
        const reload = () => router.reload();

        window.addEventListener('teme:jobs-ended', reload);

        return () => window.removeEventListener('teme:jobs-ended', reload);
    }, []);
    const title = page.labels.plural;
    const contentCrumb = useSectionCrumb('content');

    setLayoutProps({
        breadcrumbs: [
            contentCrumb,
            { title, href: contentIndex({ type: page.type }) },
        ],
    });
    const activeTab = page.filters.tab ?? 'all';
    const inTrash = activeTab === 'trash';
    const singular = page.labels.singular.toLowerCase();
    const plural = page.labels.plural.toLowerCase();
    // The headers sort the list. Trash keeps its own order, so nothing sorts
    // there; the author sort needs an index Mine and the Author filter can't
    // use (ContentList::sortFor). Date sorts by what the column shows.
    const sortable = activeTab !== 'trash';
    const dateSort =
        {
            published: 'published',
            private: 'published',
            drafts: 'updated',
            review: 'updated',
            scheduled: 'scheduled',
        }[activeTab] ?? 'date';
    const sortBy = (key: string) =>
        sortable
            ? { key, direction: page.sort === key ? page.direction : null }
            : undefined;
    const authorSortable =
        activeTab !== 'mine' && page.filters.author === undefined;
    const titles = Object.fromEntries(
        page.rows.map((row) => [row.id, row.title]),
    );
    const chosenTitles = page.rows
        .filter((row) => selected.includes(row.id))
        .map(titleOf);

    // A plugin's bulk action sends the selection to its own route, which queues the job for the items the person can edit.
    const bulkPlugin = (plugin: ContentListAction) =>
        router.post(
            PluginListActionController.run.url({
                code: plugin.code,
                action: plugin.id,
            }),
            { items: selected, bulk: true },
            { preserveScroll: true },
        );

    // Each button sends the selection at once; the server runs one
    // Operation per item and reports what it skipped (I-143).
    const bulk = (action: 'trash' | 'restore' | 'delete') =>
        router.post(
            BulkContentController.url({ type: page.type }),
            {
                action,
                ids: selected,
                titles: Object.fromEntries(
                    selected.map((id) => [id, titles[id] ?? '']),
                ),
            },
            {
                preserveScroll: true,
                // Closed as the request starts: the page keeps its state
                // across the visit, so a dialog still fading out after the
                // selection empties would read "Delete 0 posts permanently?".
                onStart: () => {
                    setDeleting(false);
                    setBulkBusy(true);
                    setBulkError(null);
                },
                onFinish: () => setBulkBusy(false),
                onSuccess: () => setSelected([]),
                onError: (errors) =>
                    setBulkError(
                        errors.ids ??
                            errors.action ??
                            Object.values(errors)[0] ??
                            null,
                    ),
            },
        );
    // Select all matching sends the list's filters, never its rows; the
    // server pages through the matches as a job (I-143).
    const startMatching = (
        action: MatchingAction | 'edit',
        changes?: BulkChanges,
    ) =>
        router.post(
            BulkMatchingController.url({ type: page.type }),
            changes === undefined
                ? { action, filters: page.filters }
                : { action, filters: page.filters, changes },
            {
                preserveScroll: true,
                onStart: () => {
                    setBulkBusy(true);
                    setBulkError(null);
                },
                onFinish: () => {
                    setBulkBusy(false);
                    setConfirming(null);
                },
                onSuccess: () => {
                    setSelected([]);
                    setAllMatching(false);
                    setBulkEditing(false);
                },
                onError: (errors) =>
                    setBulkError(
                        errors.action ?? Object.values(errors)[0] ?? null,
                    ),
            },
        );
    const nounFor = (count: number) => (count === 1 ? singular : plural);
    const changedWords = (count: number) =>
        count === 0
            ? __('Nothing changed.')
            : __(':count :noun changed.', {
                  count: count.toLocaleString(),
                  noun: nounFor(count),
              });
    // An edit of a selection, put back as each item was (issue 2046).
    const undoEdit = async (report: BulkEditReport) => {
        setBulkBusy(true);
        const back = report.changed.filter(({ id }) => id in report.was);
        const undone = await sendBatches(back, {
            action: 'undo',
            was: report.was,
        });
        setBulkBusy(false);
        setEditReport({ ...undone, undone: true });
        router.reload();
    };
    // The run that changed every match, undone as another (issues 1376 and 2046).
    const undoRun = (undoes: string) =>
        router.post(
            BulkMatchingController.url({ type: page.type }),
            { action: 'restore', undoes },
            {
                preserveScroll: true,
                onStart: () => setBulkBusy(true),
                onFinish: () => setBulkBusy(false),
                onError: (errors) =>
                    showToast({
                        type: 'error',
                        message: errors.action ?? __('Something went wrong.'),
                    }),
            },
        );
    const closeUndo = (run: string) => {
        sessionStorage.setItem('teme:undo-closed', run);
        setUndoClosed(run);
    };
    const scopeCount =
        page.tabs.find((tab) => tab.key === activeTab)?.count ??
        page.tabs[0]?.count ??
        0;
    const keep = Object.fromEntries(
        Object.entries(page.filters).filter(
            ([, value]) => value !== undefined && value !== '',
        ),
    ) as Record<string, string>;
    // Each nesting taxonomy's filter lists its tree; a flat one, such as
    // tags, can number in thousands, so its filter asks the server (I-1452).
    const nesting = useMemo(
        () => page.typeTaxonomies.filter((taxonomy) => taxonomy.hierarchical),
        [page.typeTaxonomies],
    );
    const flat = useMemo(
        () => page.typeTaxonomies.filter((taxonomy) => !taxonomy.hierarchical),
        [page.typeTaxonomies],
    );
    const treeOptions = useMemo(
        () =>
            Object.fromEntries(
                nesting.map((taxonomy) => {
                    const terms = page.termTrees[taxonomy.key] ?? [];
                    const names = new Map(
                        terms.map((term) => [term.id, term.name]),
                    );
                    const parents = new Map(
                        terms.map((term) => [term.id, term.parentId]),
                    );
                    // The names above a term, the top first.
                    const pathOf = (id: string): string[] => {
                        const path: string[] = [];
                        let at = parents.get(id) ?? null;

                        while (at !== null && path.length < 32) {
                            path.unshift(names.get(at) ?? '');
                            at = parents.get(at) ?? null;
                        }

                        return path;
                    };

                    return [
                        taxonomy.key,
                        inTreeOrder(terms).map(({ term }) => {
                            const above = pathOf(term.id);

                            return {
                                value: term.id,
                                label: term.name,
                                description:
                                    above.length > 0
                                        ? [...above, term.name].join(' › ')
                                        : undefined,
                                keywords: above,
                            };
                        }),
                    ];
                }),
            ),
        [nesting, page.termTrees],
    );
    // Every filter is a visit to the list with the others kept: the page
    // dropped, order kept, and the tab always written (I-3129).
    const hrefFor = (patch: Record<string, string | null>) => {
        const query: Record<string, string> = { ...keep, tab: activeTab };

        for (const [key, value] of Object.entries(patch)) {
            if (value === null || value === '') {
                delete query[key];
            } else {
                query[key] = value;
            }
        }

        return contentIndex({ type: page.type }, { query }).url;
    };
    const filterTo = (patch: Record<string, string | null>) =>
        router.visit(hrefFor(patch), { preserveScroll: true });
    const searchTo = (inValue: string) => {
        const words = searchRef.current?.value.trim() ?? '';

        router.visit(
            hrefFor({
                search: words === '' ? null : words,
                in: inValue === 'body' ? 'body' : null,
            }),
        );
    };
    // What narrows the list besides the Date: the months' counts are the tab's, so they say nothing true of it (I-140).
    const narrowedBesideDate = [
        'search',
        'author',
        'review',
        'stage',
        ...page.typeTaxonomies.map((taxonomy) => taxonomy.key),
    ].some((key) => page.filters[key] !== undefined);
    const narrowed =
        narrowedBesideDate ||
        ['month', 'from', 'to'].some((key) => page.filters[key] !== undefined);
    // How many filters are on, for Filters (n) on a phone: the search is beside them.
    const activeFilters =
        [
            'author',
            'stage',
            'language',
            ...page.typeTaxonomies.map((taxonomy) => taxonomy.key),
            ...page.listFilters.map((listFilter) => listFilter.key),
        ]
            .map((key) => page.filters[key])
            .filter((value) => value !== undefined).length +
        (['month', 'from', 'to'].some((key) => page.filters[key] !== undefined)
            ? 1
            : 0);
    // The name offered when these filters are saved: what they are, in their own words.
    const viewName = [
        ...page.typeTaxonomies.map(
            (taxonomy) =>
                page.chosenTerms[taxonomy.key] ??
                treeOptions[taxonomy.key]?.find(
                    (option) => option.value === page.filters[taxonomy.key],
                )?.label,
        ),
        page.authors.find(
            (author) => String(author.value) === page.filters.author,
        )?.label,
        ...page.listFilters.map(
            (filter) =>
                filter.options.find(
                    (option) => option.value === page.filters[filter.key],
                )?.label,
        ),
        page.filters.search,
    ]
        .filter((word) => word !== undefined && word !== '')
        .join(', ');
    const clearHref = contentIndex(
        { type: page.type },
        {
            query: {
                tab: activeTab,
                ...(page.filters.sort !== undefined
                    ? { sort: page.filters.sort }
                    : {}),
                ...(page.filters.direction !== undefined
                    ? { direction: page.filters.direction }
                    : {}),
            },
        },
    ).url;
    // A new order starts from page one; no direction means the sort's own.
    const sort = (key: string, direction: SortDirection | null) => {
        const { sort: _sort, direction: _direction, ...rest } = keep;

        router.visit(
            contentIndex(
                { type: page.type },
                {
                    query: {
                        ...rest,
                        sort: key,
                        ...(direction ? { direction } : {}),
                    },
                },
            ).url,
        );
    };
    const editingRow = page.rows.find((row) => row.id === editing);
    // The dashboard's See all on its review panels opens the list with this
    // filter, which the In review tab cannot answer: it leaves out a live
    // article whose update waits.
    const reviewFilter =
        page.filters.review === 'pending'
            ? __('Has a pending review')
            : page.filters.review === 'submitted'
              ? __('Submitted by you')
              : undefined;
    const emptyKind = page.filtered ? 'nothing-matches' : 'nothing-yet';

    // Other people's unpublished work is listed by title and never acted on
    // (I-409): only the rows this person may edit can be selected.
    const editable = page.rows.filter((row) => row.canEdit);
    const tick = (row: ContentRow, checked: boolean) => {
        setAllMatching(false);
        const from = page.rows.findIndex(
            (each) => each.id === lastTicked.current,
        );
        const to = page.rows.findIndex((each) => each.id === row.id);
        // Shift+click ticks or unticks every row the person may edit between this one and the last.
        const range =
            shiftHeld.current && from !== -1
                ? page.rows
                      .slice(Math.min(from, to), Math.max(from, to) + 1)
                      .filter((each) => each.canEdit)
                      .map((each) => each.id)
                : [row.id];

        setSelected((current) =>
            checked
                ? [...new Set([...current, ...range])]
                : current.filter((id) => !range.includes(id)),
        );
        lastTicked.current = row.id;
        shiftHeld.current = false;
    };
    const thumbnails =
        Array.isArray(shownColumns) && shownColumns.includes('featured');
    // A type made here always shows a thumbnail (or its empty mark) beside
    // the title; Posts and Pages keep the Columns preference.
    const coreList = typeKey in DESCRIPTIONS;
    const showThumbs = thumbnails || !coreList;

    const select: Column<ContentRow> = {
        id: 'select',
        owner: 'core',
        width: 48,
        className: 'pe-0',
        header: (
            <Checkbox
                aria-label={__('Select all on this page')}
                disabled={editable.length === 0}
                checked={
                    editable.length > 0 &&
                    editable.every((row) => selected.includes(row.id))
                }
                onCheckedChange={(checked) => {
                    setAllMatching(false);
                    setSelected(checked ? editable.map((row) => row.id) : []);
                }}
            />
        ),
        cell: (row) =>
            row.canEdit && (
                <Checkbox
                    aria-label={__('Select :title', {
                        title: shownTitle(row.title),
                    })}
                    checked={selected.includes(row.id)}
                    onClick={(event) => {
                        shiftHeld.current = event.shiftKey;
                    }}
                    onCheckedChange={(checked) => tick(row, checked === true)}
                />
            ),
    };
    const siteLanguages = page.languages ?? [];
    // A Posts card on a phone has its actions in a row of their own (issue 1796).
    const stacked = useCards() && typeKey === CARDS_WITH_COLUMNS;
    const rowLine = (row: ContentRow) => (
        <RowLine
            title={shownTitle(row.title)}
            items={lineActions(row, page, () => {
                opener.current = document.activeElement as HTMLElement | null;
                setEditing(row.id);
            })}
        />
    );
    const titleColumn: Column<ContentRow> = {
        id: 'title',
        owner: 'core',
        header: __('Title'),
        sort: sortBy('title'),
        minWidth: 320,
        className: 'max-sm:min-w-60',
        // A trashed item has no editor (it answers 404), and someone else's
        // the person may not edit answers 403, so either title stays plain.
        cell: (row) => (
            <TitleCell
                title={shownTitle(row.title)}
                href={
                    row.trashed || !row.canEdit ? null : contentEdit(row.id).url
                }
                thumbnail={
                    showThumbs
                        ? (row.featuredImage?.thumbUrl ?? null)
                        : undefined
                }
                line={
                    <>
                        {siteLanguages.length > 0 && (
                            <LanguageMarks
                                languages={siteLanguages}
                                states={row.versions ?? {}}
                            />
                        )}
                        {!stacked && rowLine(row)}
                    </>
                }
            />
        ),
    };
    const status: Column<ContentRow> = {
        id: 'status',
        owner: 'core',
        header: __('Status'),
        width: 120,
        holds: 'state',
        cell: (row) => <StatusCell row={row} inTrash={inTrash} />,
    };
    const optional: (Column<ContentRow> & { label: string })[] = [
        ...(page.hasParent
            ? [
                  {
                      id: 'parent',
                      owner: 'core',
                      header: __('Parent'),
                      label: __('Parent'),
                      width: 146,
                      fold: {
                          order: 3,
                          say: (row: ContentRow) =>
                              row.parent
                                  ? __('under :title', {
                                        title: shownTitle(row.parent.title),
                                    })
                                  : null,
                      },
                      cell: (row: ContentRow) =>
                          row.parent ? (
                              shownTitle(row.parent.title)
                          ) : (
                              <span className="text-ink-3">
                                  <span aria-hidden="true">—</span>
                                  <span className="sr-only">
                                      {__('No parent')}
                                  </span>
                              </span>
                          ),
                  },
              ]
            : []),
        {
            id: 'author',
            owner: 'core',
            header: __('Author'),
            label: __('Author'),
            width: WIDTHS.author,
            fold: { order: 1, say: (row) => row.authorName ?? null },
            sort: authorSortable ? sortBy('author') : undefined,
            cell: (row) => row.authorName ?? '—',
        },
        ...page.typeTaxonomies.map(
            (taxonomy): Column<ContentRow> & { label: string } => ({
                id: `taxonomy-${taxonomy.key}`,
                owner: 'core',
                header: taxonomy.plural,
                label: taxonomy.plural,
                width: taxonomy.hierarchical ? 146 : 168,
                holds: 'state',
                fold: {
                    order: taxonomy.hierarchical ? 9 : 8,
                    say: (row) =>
                        (row.terms[taxonomy.key] ?? [])
                            .map((term) => term.name)
                            .join(', '),
                },
                cell: (row) => (
                    <TermChips
                        terms={row.terms[taxonomy.key] ?? []}
                        noun={{
                            one: taxonomy.singular.toLowerCase(),
                            many: taxonomy.plural.toLowerCase(),
                        }}
                        emptyLabel={__('No :plural', {
                            plural: taxonomy.plural.toLowerCase(),
                        })}
                    />
                ),
            }),
        ),
        ...page.listFields.map(
            (field): Column<ContentRow> & { label: string } => ({
                id: `field-${field.key}`,
                owner: 'core',
                header: field.label,
                label: field.label,
                width: field.kind === 'number' ? 110 : 146,
                fold: {
                    order: 6,
                    say: (row) => {
                        const value = row.fields?.[field.key];

                        return value === undefined
                            ? null
                            : __(':label: :value', {
                                  label: field.label,
                                  value:
                                      field.kind === 'datetime'
                                          ? formatDate(value)
                                          : value,
                              });
                    },
                },
                className:
                    field.kind === 'number'
                        ? 'text-end tabular-nums'
                        : undefined,
                cell: (row) => {
                    const value = row.fields?.[field.key];

                    return value === undefined ? (
                        <span className="text-ink-3">—</span>
                    ) : (
                        <LongText>
                            {field.kind === 'datetime'
                                ? formatDate(value)
                                : field.kind === 'url'
                                  ? value.replace(/^https?:\/\//, '')
                                  : value}
                        </LongText>
                    );
                },
            }),
        ),
        ...(page.hasTemplate
            ? [
                  {
                      id: 'template',
                      owner: 'core',
                      header: __('Template'),
                      label: __('Template'),
                      width: 116,
                      fold: {
                          order: 4,
                          say: (row: ContentRow) => row.template ?? null,
                      },
                      cell: (row: ContentRow) => row.template ?? __('Default'),
                  },
              ]
            : []),
        ...(page.takesComments
            ? [
                  {
                      id: 'comments',
                      owner: 'core',
                      header: __('Comments'),
                      label: __('Comments'),
                      width: WIDTHS.comments,
                      holds: 'number' as const,
                      fold: {
                          order: 6,
                          say: (row: ContentRow) =>
                              row.comments === null
                                  ? null
                                  : __n(
                                        ':count comment|:count comments',
                                        row.comments.approved,
                                        {
                                            count: row.comments.approved.toLocaleString(),
                                        },
                                    ),
                      },
                      className: 'text-end tabular-nums',
                      cell: (row: ContentRow) => (
                          <CommentsCell itemId={row.id} counts={row.comments} />
                      ),
                  },
              ]
            : []),
        ...(siteLanguages.length > 0
            ? [
                  {
                      id: 'languages',
                      owner: 'core',
                      header: __('Languages'),
                      label: __('Languages'),
                      width: 168,
                      holds: 'state' as const,
                      // The marks are under the title already.
                      fold: { order: 3, say: () => null },
                      cell: (row: ContentRow) => (
                          <LanguageMarks
                              languages={siteLanguages}
                              states={row.versions ?? {}}
                              className="flex-nowrap"
                          />
                      ),
                  },
              ]
            : []),
        // Views from the figures source's cache, 7 or 30 days as the person ticks one (issue 609); absent while no source is chosen.
        ...(page.figures.collecting
            ? (['week', 'month'] as const).map(
                  (span): Column<ContentRow> & { label: string } => ({
                      id: span === 'week' ? 'views' : 'views-30',
                      owner: 'core',
                      header:
                          span === 'week'
                              ? __('Views, 7 days')
                              : __('Views, 30 days'),
                      label:
                          span === 'week'
                              ? __('Views, 7 days')
                              : __('Views, 30 days'),
                      width: WIDTHS.views,
                      holds: 'number',
                      fold: {
                          order: 7,
                          say: (row) =>
                              page.figures[span][row.id] === undefined
                                  ? null
                                  : __n(
                                        ':count view|:count views',
                                        page.figures[span][row.id],
                                        {
                                            count: page.figures[span][
                                                row.id
                                            ].toLocaleString(),
                                        },
                                    ),
                      },
                      className: 'text-end tabular-nums',
                      sort: sortBy(span === 'week' ? 'views' : 'views-30'),
                      cell: (row) =>
                          page.figures[span][row.id] === undefined
                              ? '—'
                              : page.figures[span][row.id].toLocaleString(),
                  }),
              )
            : []),
        {
            id: 'date',
            owner: 'core',
            header: __('Date'),
            label: __('Date'),
            width: WIDTHS.date,
            holds: 'date',
            fold: { order: 2, say: (row) => dateWords(row, page) },
            sort: sortBy(dateSort),
            cell: (row) => <DateCell row={row} page={page} />,
        },
        ...page.pluginColumns.map(
            (
                column,
            ): Column<ContentRow> & { label: string; plugin: string } => ({
                id: column.key,
                owner: column.plugin,
                header: (
                    <span className="inline-flex items-center gap-1 whitespace-nowrap">
                        {column.label}
                        <PluginMark name={column.plugin} iconOnly />
                    </span>
                ),
                label: column.label,
                plugin: column.plugin,
                width: column.width,
                holds: pluginHolds(column.kind),
                fold: {
                    order: 5,
                    say: (row) =>
                        pluginWords(
                            column.label,
                            page.pluginCells[column.key]?.[row.id],
                        ),
                },
                className:
                    column.kind === 'number'
                        ? 'text-end tabular-nums'
                        : undefined,
                cell: (row) => (
                    <PluginCell
                        value={page.pluginCells[column.key]?.[row.id]}
                    />
                ),
            }),
        ),
    ];
    const menu: Column<ContentRow> = {
        id: 'menu',
        owner: 'core',
        width: 56,
        holds: 'actions',
        className: 'px-2',
        header: <span className="sr-only">{__('Actions')}</span>,
        cell: (row) => {
            const items = menuActions(row, page);

            return (
                items.length > 0 && (
                    <RowMenu title={shownTitle(row.title)} items={items} />
                )
            );
        },
    };
    // The person's order, then any column the preference does not name, in
    // the table's own. `fields` stands for every one of the type's own fields
    // until the person chooses among them.
    const named = Array.isArray(shownColumns) ? shownColumns : null;
    const fieldIds = page.listFields.map((field) => `field-${field.key}`);
    const namedIds = (named ?? []).flatMap((id) =>
        id === 'fields'
            ? fieldIds.filter((fieldId) => !(named ?? []).includes(fieldId))
            : [id],
    );
    const ordered = [
        ...namedIds
            .map((id) => optional.find((column) => column.id === id))
            .filter((column) => column !== undefined),
        ...optional.filter((column) => !namedIds.includes(column.id)),
    ];
    // Without a preference, the columns that fit beside the title at 1440
    // wide: a flat taxonomy, Comments and Languages are offered, not shown;
    // the language marks under the title already say what Languages would.
    const offeredOnly = new Set([
        'comments',
        'languages',
        ...flat.map((taxonomy) => `taxonomy-${taxonomy.key}`),
    ]);
    const isShown = (id: string) =>
        named === null
            ? !offeredOnly.has(id)
            : named.includes(id) ||
              (id.startsWith('field-') && named.includes('fields'));
    // Status is always shown, just before the Date, as v10 draws the list;
    // at the end of the shown columns when the Date is hidden.
    const shownOptional = ordered.filter((column) => isShown(column.id));
    const dateAt = shownOptional.findIndex((column) => column.id === 'date');
    const statusAt = dateAt === -1 ? shownOptional.length : dateAt;
    const columns: Column<ContentRow>[] = [
        select,
        titleColumn,
        ...shownOptional.slice(0, statusAt),
        status,
        ...shownOptional.slice(statusAt),
        menu,
    ];
    const pluginFactIds = ordered
        .filter(
            (column) => isShown(column.id) && column.id.startsWith('plugin:'),
        )
        .map((column) => column.id)
        .slice(0, 2);
    const chooser = page.rows.length > 0 && (
        <ColumnChooser
            list={typeKey}
            columns={ordered.map((column) => ({
                id: column.id,
                label: column.label,
                width: column.width,
                plugin:
                    'plugin' in column && typeof column.plugin === 'string'
                        ? column.plugin
                        : undefined,
            }))}
            shown={ordered
                .filter((column) => isShown(column.id))
                .map((column) => column.id)}
            thumbnails={thumbnails}
            hint={
                page.figures.collecting
                    ? undefined
                    : __(
                          'Views aren’t offered because no figures source is chosen. An administrator can choose one in Plugins › Provider choices.',
                      )
            }
        />
    );
    const cards: CardLayout<ContentRow> = {
        titleColumn: 'title',
        select: 'select',
        menu: 'menu',
        facts: stacked
            ? ['status']
            : ['status', 'date', 'author', ...pluginFactIds],
        stacked: stacked
            ? {
                  date: isShown('date') ? (row) => dateLine(row, page) : null,
                  who: isShown('author')
                      ? (row) => row.authorName ?? null
                      : null,
                  actions: rowLine,
                  name: (row) => shownTitle(row.title),
                  details: shownOptional
                      .filter(
                          (column) =>
                              column.id !== 'date' && column.id !== 'author',
                      )
                      .map((column) => ({
                          id: column.id,
                          label: column.header,
                          value: (row) => {
                              const taxonomy = page.typeTaxonomies.find(
                                  (one) => `taxonomy-${one.key}` === column.id,
                              );

                              return taxonomy === undefined ? (
                                  column.cell(row)
                              ) : (
                                  <TermLinks
                                      terms={row.terms[taxonomy.key] ?? []}
                                      emptyLabel={__('No :plural', {
                                          plural: taxonomy.plural.toLowerCase(),
                                      })}
                                      hrefOf={(id) =>
                                          hrefFor({ [taxonomy.key]: id })
                                      }
                                  />
                              );
                          },
                      })),
              }
            : undefined,
        selectLabel: __('Select all :count :plural shown', {
            count: editable.length,
            plural,
        }),
        sort: sortable
            ? {
                  options: [
                      { key: 'updated', label: __('Last modified') },
                      ...(dateSort !== 'updated'
                          ? [{ key: dateSort, label: __('Date') }]
                          : []),
                      { key: 'title', label: __('Title') },
                      ...(authorSortable
                          ? [{ key: 'author', label: __('Author') }]
                          : []),
                      ...(page.figures.collecting && !inTrash
                          ? [
                                { key: 'views', label: __('Views, 7 days') },
                                {
                                    key: 'views-30',
                                    label: __('Views, 30 days'),
                                },
                            ]
                          : []),
                  ],
                  current: page.sort,
                  direction: page.direction,
              }
            : undefined,
    };
    const selectedKeys = new Set<string | number>(selected);

    return (
        <ListPage
            title={title}
            description={describe(typeKey)}
            actions={
                page.canAdd && (
                    <Form
                        {...ContentListController.store.form({
                            type: page.type,
                        })}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="primary"
                                data-test="add-new"
                                disabled={processing}
                            >
                                <Plus aria-hidden="true" />
                                {__('New :singular', { singular })}
                            </Button>
                        )}
                    </Form>
                )
            }
        >
            <Head title={title} />

            {/* Its own grid cell may be narrower than its views, which then scroll sideways inside it (I-3422). */}
            <div className="min-w-0">
                <InPageNav
                    label={__('Status')}
                    shown={LIST_TABS.length}
                    items={listTabs(page.tabs, activeTab).map((tab) => ({
                        label: tab.label,
                        count: tab.count,
                        current: tab.key === activeTab,
                        href: contentIndex(
                            { type: page.type },
                            { query: { tab: tab.key } },
                        ).url,
                    }))}
                />
            </div>

            {page.scheduleWarning.length > 0 && (
                <Notice tone="warn" role="status">
                    {page.scheduleWarning.map((line) => (
                        <p key={line}>{line}</p>
                    ))}
                </Notice>
            )}

            <SavedViews
                list={typeKey}
                views={preferences[`lists.${typeKey}.saved_views`] ?? []}
                filters={page.filters}
                narrowed={page.filtered}
                suggestion={viewName}
                href={(filters) =>
                    contentIndex(
                        { type: page.type },
                        { query: { tab: 'all', ...filters } },
                    ).url
                }
            />

            <FilterRow
                active={activeFilters}
                search={
                    <form
                        noValidate
                        role="search"
                        onSubmit={(event) => {
                            event.preventDefault();
                            searchTo(searchIn);
                        }}
                        className="flex w-full min-w-0 items-center gap-2 min-[1100px]:min-w-45 min-[1100px]:flex-1 sm:w-auto"
                    >
                        <SearchField
                            ref={searchRef}
                            data-test="list-search"
                            name="search"
                            defaultValue={page.filters.search ?? ''}
                            placeholder={
                                searchIn === 'body'
                                    ? __('Search text')
                                    : __('Search titles')
                            }
                            aria-label={
                                searchIn === 'body'
                                    ? __('Search text')
                                    : __('Search titles')
                            }
                            className="min-w-0 flex-1 min-[1100px]:w-auto min-[1100px]:flex-1 sm:w-70"
                        />
                        <SelectField
                            name="in"
                            value={searchIn}
                            onValueChange={(next) => {
                                setSearchIn(next);

                                // Typed words search at once in the place chosen; else it goes with the next search.
                                if ((searchRef.current?.value ?? '') !== '') {
                                    searchTo(next);
                                }
                            }}
                            aria-label={__('Search in')}
                            aria-describedby="search-in-hint"
                            options={[
                                { value: 'title', label: __('In titles') },
                                { value: 'body', label: __('In text') },
                            ]}
                            className="w-32 shrink-0"
                        />
                        {searchIn === 'body' && (
                            <span
                                id="search-in-hint"
                                className="text-ink-3 text-small"
                            >
                                {__('Published text only')}
                            </span>
                        )}
                    </form>
                }
                filters={(() => {
                    // Author, categories (nesting) and Date stay on the row
                    // (4.26). Tags, language and the rest sit under More
                    // filters, and an applied one is promoted onto the row.
                    const author = (
                        <ChoiceFilter
                            key="author"
                            testId="filter-author"
                            label={__('Author')}
                            allLabel={__('All authors')}
                            options={page.authors.map((author) => ({
                                value: String(author.value),
                                label: author.label,
                            }))}
                            value={page.filters.author}
                            onChange={(value) => filterTo({ author: value })}
                        />
                    );
                    // The Drafts tab's stages, each with its count, beside the author (issue 972).
                    const stage =
                        activeTab === 'drafts' && page.stages.length > 0 ? (
                            <ChoiceFilter
                                key="stage"
                                testId="filter-stage"
                                label={__('Stage')}
                                allLabel={__('All stages (:count)', {
                                    count: String(
                                        page.stages.reduce(
                                            (sum, choice) => sum + choice.count,
                                            0,
                                        ),
                                    ),
                                })}
                                options={page.stages.map((choice) => ({
                                    value: choice.value,
                                    label: `${stageWords(choice)} (${choice.count})`,
                                }))}
                                value={page.filters.stage}
                                onChange={(value) => filterTo({ stage: value })}
                            />
                        ) : null;
                    const categories = nesting.map((taxonomy) => (
                        <ChoiceFilter
                            key={taxonomy.key}
                            testId={`filter-${taxonomy.key}`}
                            label={taxonomy.singular}
                            allLabel={__('All :plural', {
                                plural: taxonomy.plural.toLowerCase(),
                            })}
                            options={treeOptions[taxonomy.key] ?? []}
                            value={page.filters[taxonomy.key]}
                            onChange={(value) =>
                                filterTo({ [taxonomy.key]: value })
                            }
                        />
                    ));
                    const date = (
                        <DateFilter
                            key="date"
                            dates={page.dates}
                            filters={page.filters}
                            tabCount={
                                narrowed || page.dates.months[0]?.count === null
                                    ? null
                                    : scopeCount
                            }
                            hrefFor={hrefFor}
                            open={dateOpen}
                            onOpenChange={setDateOpen}
                        />
                    );
                    const overflow: {
                        key: string;
                        applied: boolean;
                        node: ReactNode;
                    }[] = [
                        ...flat.map((taxonomy) => ({
                            key: taxonomy.key,
                            applied: page.filters[taxonomy.key] !== undefined,
                            node: (
                                <TermSearchFilter
                                    key={taxonomy.key}
                                    testId={`filter-${taxonomy.key}`}
                                    taxonomy={taxonomy.key}
                                    label={taxonomy.singular}
                                    allLabel={__('All :plural', {
                                        plural: taxonomy.plural.toLowerCase(),
                                    })}
                                    value={page.filters[taxonomy.key]}
                                    valueName={page.chosenTerms[taxonomy.key]}
                                    onChange={(value) =>
                                        filterTo({
                                            [taxonomy.key]: value,
                                        })
                                    }
                                />
                            ),
                        })),
                        ...page.listFilters.map((listFilter) => ({
                            key: listFilter.key,
                            applied: page.filters[listFilter.key] !== undefined,
                            node: (
                                <ChoiceFilter
                                    key={listFilter.key}
                                    testId={`filter-${listFilter.key.replace(/:/g, '-')}`}
                                    label={listFilter.label}
                                    allLabel={__('All :label', {
                                        label: listFilter.label,
                                    })}
                                    options={listFilter.options}
                                    value={page.filters[listFilter.key]}
                                    onChange={(value) =>
                                        filterTo({ [listFilter.key]: value })
                                    }
                                />
                            ),
                        })),
                        ...(siteLanguages.length > 0
                            ? [
                                  {
                                      key: 'language',
                                      applied:
                                          page.filters.language !== undefined,
                                      node: (
                                          <ChoiceFilter
                                              key="language"
                                              testId="filter-language"
                                              label={__('Language')}
                                              allLabel={__('All languages')}
                                              options={[
                                                  ...siteLanguages.map(
                                                      (language) => ({
                                                          value: language.tag,
                                                          label: language.name,
                                                      }),
                                                  ),
                                                  ...siteLanguages.map(
                                                      (language) => ({
                                                          value: `missing:${language.tag}`,
                                                          label: __(
                                                              'Missing a version in :language',
                                                              {
                                                                  language:
                                                                      language.name,
                                                              },
                                                          ),
                                                      }),
                                                  ),
                                              ]}
                                              value={page.filters.language}
                                              onChange={(value) =>
                                                  filterTo({
                                                      language: value,
                                                  })
                                              }
                                          />
                                      ),
                                  },
                              ]
                            : []),
                    ];
                    const promoted = overflow
                        .filter((entry) => entry.applied)
                        .map((entry) => entry.node);
                    const more = overflow
                        .filter((entry) => !entry.applied)
                        .map((entry) => entry.node);

                    return (
                        <>
                            {author}
                            {stage}
                            {categories}
                            {date}
                            {promoted}
                            {more.length > 0 && (
                                <ListPanel
                                    label={__('More filters')}
                                    testId="more-filters"
                                    open={moreFiltersOpen}
                                    onOpenChange={setMoreFiltersOpen}
                                    trigger={
                                        <Button
                                            type="button"
                                            variant="neutral"
                                            data-test="more-filters"
                                        >
                                            {__('More filters')}
                                            <ChevronDown aria-hidden="true" />
                                        </Button>
                                    }
                                >
                                    <div className="grid gap-3 p-1">{more}</div>
                                </ListPanel>
                            )}
                        </>
                    );
                })()}
                clear={
                    <Button asChild variant="ghost" className="shrink-0">
                        <Link href={clearHref} data-test="clear-filters">
                            {__('Clear filters')}
                        </Link>
                    </Button>
                }
                phoneEnd={stacked ? chooser : undefined}
                end={
                    // Columns change the table, so an empty list has none to offer.
                    page.hasParent || page.rows.length > 0 ? (
                        <>
                            {page.hasParent && (
                                <ListTreeSwitch
                                    listHref={
                                        contentIndex({ type: page.type }).url
                                    }
                                    treeHref={
                                        contentTree({ type: page.type }).url
                                    }
                                    current="list"
                                />
                            )}
                            {chooser}
                        </>
                    ) : undefined
                }
            />

            <PluginSpots<ListPartProps>
                at="list"
                position="top"
                given={{ list: typeKey }}
            />

            {page.pluginColumnProblems.length > 0 && (
                <p role="status" className="text-small text-ink-2">
                    {__(
                        'Some plugin columns could not be shown this time: :plugins. The rest of the list is unaffected.',
                        { plugins: page.pluginColumnProblems.join(', ') },
                    )}
                </p>
            )}

            {reviewFilter !== undefined && (
                <div className="flex flex-wrap items-center gap-1">
                    <StatusPill tone="neutral" flat>
                        {reviewFilter}
                    </StatusPill>
                    {/* Its own 24-pixel button: the pill's built-in remove is smaller than a target may be (I-3398). */}
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-xs"
                        aria-label={__('Remove the filter: :filter', {
                            filter: reviewFilter,
                        })}
                        onClick={() => filterTo({ review: null })}
                    >
                        <X aria-hidden="true" />
                    </Button>
                </div>
            )}

            {page.undoable !== null && page.undoable.id !== undoClosed && (
                <BulkResult
                    testId="undo-run"
                    title={
                        page.undoable.action === 'edit'
                            ? changedWords(page.undoable.count)
                            : __(':count :noun moved to the trash.', {
                                  count: page.undoable.count.toLocaleString(),
                                  noun: nounFor(page.undoable.count),
                              })
                    }
                    left={
                        page.undoable.skipped === 0
                            ? undefined
                            : page.undoable.refusal === null
                              ? __(':count skipped.', {
                                    count: page.undoable.skipped.toLocaleString(),
                                })
                              : __(':count skipped: :reason', {
                                    count: page.undoable.skipped.toLocaleString(),
                                    reason: page.undoable.refusal,
                                })
                    }
                    busy={bulkBusy}
                    onUndo={() => undoRun(page.undoable?.id ?? '')}
                    onClose={() => closeUndo(page.undoable?.id ?? '')}
                />
            )}

            {editReport && (
                <BulkResult
                    title={
                        editReport.undone && editReport.done > 0
                            ? __(':count :noun put back as before.', {
                                  count: editReport.done.toLocaleString(),
                                  noun: nounFor(editReport.done),
                              })
                            : changedWords(editReport.done)
                    }
                    skipped={editReport.skipped}
                    failed={editReport.notSent}
                    busy={bulkBusy}
                    onUndo={
                        Object.keys(editReport.was).length === 0
                            ? undefined
                            : () => void undoEdit(editReport)
                    }
                    onClose={() => setEditReport(null)}
                />
            )}

            {page.bulk &&
                page.bulk.skipped.length > 0 &&
                page.bulk !== bulkClosed && (
                    <BulkResult
                        title={changedWords(page.bulk.done)}
                        skipped={page.bulk.skipped}
                        onClose={() => setBulkClosed(page.bulk)}
                    />
                )}

            {selected.length > 0 && (
                <BulkBar
                    count={
                        allMatching
                            ? (matchingCount(page) ?? selected.length)
                            : selected.length
                    }
                    noun={{ one: singular, many: plural }}
                    selectedLabel={
                        allMatching && matchingCount(page) === null
                            ? __('All matching :plural selected', { plural })
                            : undefined
                    }
                    onClear={() => {
                        setAllMatching(false);
                        setSelected([]);
                    }}
                >
                    {inTrash ? (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="neutral"
                                className="bg-surface"
                                disabled={bulkBusy}
                                aria-describedby="bulk-error"
                                onClick={() =>
                                    allMatching
                                        ? setConfirming('restore')
                                        : bulk('restore')
                                }
                            >
                                {__('Restore')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="danger"
                                disabled={bulkBusy}
                                aria-describedby="bulk-error"
                                onClick={() =>
                                    allMatching
                                        ? setConfirming('delete')
                                        : setDeleting(true)
                                }
                            >
                                {__('Delete permanently')}
                            </Button>
                        </>
                    ) : (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="neutral"
                                className="bg-surface"
                                disabled={bulkBusy}
                                onClick={() => {
                                    setBulkError(null);
                                    setBulkEditing(true);
                                }}
                            >
                                {allMatching && matchingCount(page) !== null
                                    ? __('Edit all :count…', {
                                          count: (
                                              matchingCount(page) ?? 0
                                          ).toLocaleString(),
                                      })
                                    : __('Edit…')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="neutral"
                                className="bg-surface text-danger-ink"
                                disabled={bulkBusy}
                                aria-describedby="bulk-error"
                                onClick={() =>
                                    allMatching
                                        ? setConfirming('trash')
                                        : bulk('trash')
                                }
                            >
                                {__('Move to trash')}
                            </Button>
                        </>
                    )}
                    {/* Bulk actions are for the selected items only: not while every match is chosen, nor in the trash. */}
                    {!allMatching &&
                        !inTrash &&
                        (page.listActions ?? [])
                            .filter((plugin) => plugin.bulk)
                            .map((plugin) => {
                                const button = (
                                    <Button
                                        key={`${plugin.code}:${plugin.id}`}
                                        type="button"
                                        variant="neutral"
                                        size="sm"
                                        className="bg-surface"
                                        disabled={bulkBusy}
                                        aria-describedby="bulk-error"
                                        onClick={() => bulkPlugin(plugin)}
                                    >
                                        {plugin.label}
                                    </Button>
                                );

                                return plugin.confirm === null ? (
                                    button
                                ) : (
                                    <ConfirmAction
                                        key={`${plugin.code}:${plugin.id}`}
                                        title={plugin.label}
                                        description={plugin.confirm}
                                        confirmLabel={plugin.label}
                                        confirmVariant="default"
                                        onConfirm={() => bulkPlugin(plugin)}
                                    >
                                        {button}
                                    </ConfirmAction>
                                );
                            })}
                    {!allMatching && (
                        <SelectAllMatching
                            page={page}
                            editableCount={editable.length}
                            selectedCount={selected.length}
                            onChoose={() => setAllMatching(true)}
                        />
                    )}
                    <InputError
                        id="bulk-error"
                        message={bulkError ?? undefined}
                    />
                </BulkBar>
            )}

            <ConfirmItems
                open={deleting}
                onOpenChange={setDeleting}
                title={
                    chosenTitles.length === 1
                        ? __('Delete “:title” permanently?', {
                              title: chosenTitles[0],
                          })
                        : __('Delete :count :plural permanently?', {
                              count: chosenTitles.length.toLocaleString(),
                              plural,
                          })
                }
                description={
                    chosenTitles.length === 1
                        ? __(
                              '“:title” and all its revisions are deleted. This can’t be undone.',
                              { title: chosenTitles[0] },
                          )
                        : __(
                              'All their revisions go with them. This can’t be undone.',
                          )
                }
                items={chosenTitles}
                listLabel={__(':plural to delete', {
                    plural: page.labels.plural,
                })}
                confirmLabel={__('Delete permanently')}
                processing={bulkBusy}
                onConfirm={() => bulk('delete')}
            />

            <ConfirmMatching
                action={confirming}
                page={page}
                processing={bulkBusy}
                onOpenChange={(open) => !open && setConfirming(null)}
                onConfirm={() =>
                    confirming !== null && startMatching(confirming)
                }
            />

            {bulkEditing && (
                <BulkEditDialog
                    page={page}
                    rows={page.rows.filter((row) => selected.includes(row.id))}
                    onClose={() => setBulkEditing(false)}
                    matching={
                        allMatching
                            ? {
                                  count: matchingCount(page),
                                  processing: bulkBusy,
                                  error: bulkError,
                                  onApply: (changes) =>
                                      startMatching('edit', changes),
                              }
                            : undefined
                    }
                    onFinished={(report) => {
                        setBulkEditing(false);
                        setSelected([]);
                        setEditReport(report);
                        router.reload();
                    }}
                />
            )}

            <DataTable
                columns={columns}
                rows={page.rows}
                rowKey={(row) => row.id}
                caption={title}
                onSort={sort}
                selectedKeys={selectedKeys}
                pinned={{ start: ['select', 'title'], end: ['menu'] }}
                cards={cards}
                wideNote={__('More columns: scroll sideways')}
                footer={
                    <NumberedPager
                        pages={page.paging}
                        href={(query) =>
                            contentIndex(
                                { type: page.type },
                                {
                                    query: {
                                        ...keep,
                                        tab: activeTab,
                                        ...query,
                                    },
                                },
                            ).url
                        }
                    />
                }
                empty={
                    <EmptyState
                        kind={emptyKind}
                        title={
                            page.filtered
                                ? __('No :plural match these filters', {
                                      plural: title.toLowerCase(),
                                  })
                                : activeTab === 'trash'
                                  ? __('The trash is empty')
                                  : __('No :plural here yet', {
                                        plural: title.toLowerCase(),
                                    })
                        }
                        clearHref={
                            contentIndex(
                                { type: page.type },
                                { query: { tab: activeTab } },
                            ).url
                        }
                        action={
                            activeTab !== 'trash' &&
                            page.canAdd && (
                                <Form
                                    {...ContentListController.store.form({
                                        type: page.type,
                                    })}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="neutral"
                                            data-test="add-new-empty"
                                            disabled={processing}
                                        >
                                            {__('New :singular', {
                                                singular,
                                            })}
                                        </Button>
                                    )}
                                </Form>
                            )
                        }
                    />
                }
            />

            <PluginSpots<ListPartProps>
                at="list"
                position="bottom"
                given={{ list: typeKey }}
            />

            <Sheet
                guard
                open={editingRow !== undefined}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <SheetContent
                    onCloseAutoFocus={(event) => {
                        if (opener.current?.isConnected) {
                            event.preventDefault();
                            opener.current.focus();
                        }
                    }}
                >
                    <SheetHeader>
                        <SheetTitle>{__('Quick edit')}</SheetTitle>
                        <SheetDescription>
                            {editingRow &&
                                lastChanged(editingRow, page.siteTimezone)}
                        </SheetDescription>
                    </SheetHeader>
                    {editingRow && (
                        <QuickEdit
                            row={editingRow}
                            page={page}
                            onClose={() => setEditing(null)}
                        />
                    )}
                </SheetContent>
            </Sheet>
        </ListPage>
    );
}
