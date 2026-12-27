import type { FormComponentRef } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { Form } from '@/components/form';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import ImportRunController from '@/actions/App/Http/Admin/Tools/Import/ImportRunController';
import {
    CategoryInputs,
    stillThere,
} from '@/components/import/category-choice';
import { KindList } from '@/components/import/kind-list';
import { OtherStatusesLine } from '@/components/import/other-statuses-line';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldInline } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { Panel, PanelBody, PanelHeader } from '@/components/ui/panel';
import { RadioGroup, RadioGroupChoice } from '@/components/ui/radio-group';
import { SelectField } from '@/components/ui/select-field';
import { StatusPill } from '@/components/ui/status-pill';
import { __, __n } from '@/lib/i18n';
import type {
    FileChoicesForm,
    ImportCategory,
    ImportPlan,
    ImportSite,
} from '@/types/import';

const LEGEND = 'text-body text-ink font-semibold';
const GROUP = 'grid gap-4';

/** A panel of the file's plan, with its heading. */
function Section({
    id,
    title,
    action,
    children,
}: {
    id: string;
    title: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <Panel aria-labelledby={id}>
            <PanelHeader>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id={id} className="text-lead font-semibold">
                        {title}
                    </h2>
                    {action}
                </div>
            </PanelHeader>
            <PanelBody className="text-body justify-items-start">
                {children}
            </PanelBody>
        </Panel>
    );
}

/** One thing an export file can't hold, and what that means here. */
function Missing({ title, children }: { title: string; children: ReactNode }) {
    return (
        <li>
            <span className="font-medium">{title}</span>
            <span className="text-ink-2 block">{children}</span>
        </li>
    );
}

/**
 * The plan of a site read from an export file (option A of the approved
 * Import pages): what comes across, what an export file can't hold, the
 * choices, and Start.
 */
export function FilePlan({
    site,
    plan,
    onAnotherFile,
}: {
    site: ImportSite;
    plan: ImportPlan;
    onAnotherFile: () => void;
}) {
    const { analysis, problem } = plan;
    const form = plan.fileForm;
    const [checking, setChecking] = useState(false);
    const [draftsLeft, setDraftsLeft] = useState(false);

    if (problem !== null || analysis === null || form === null) {
        return (
            <Section id="import-comes" title={__('What comes across')}>
                <p>{problem ?? __('Upload the export file again.')}</p>
            </Section>
        );
    }

    const missingTypes = form.types.filter((type) => type.type === null);

    return (
        <div data-test="import-file-plan" className="grid gap-4">
            <Section
                id="import-comes"
                title={__('What comes across')}
                action={
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onAnotherFile}
                        data-test="import-another-file"
                    >
                        {__('Use another file')}
                    </Button>
                }
            >
                <p>
                    {__(
                        'Tick what to bring under Your choices. Every item keeps its address from the file: each one answers at the same address on Teme.',
                    )}
                    {analysis.seo !== null &&
                        ' ' +
                            __(
                                'Search titles and descriptions come across from :plugin’s fields in the file.',
                                { plugin: analysis.seo },
                            )}
                </p>
                <OtherStatusesLine
                    statuses={analysis.otherStatuses}
                    hidden={draftsLeft}
                />
            </Section>

            {(form.notes.length > 0 || analysis.leftovers.length > 0) && (
                <Section
                    id="import-file-notes"
                    title={__('Not brought from this file')}
                >
                    <ul className="grid gap-3" data-test="import-file-notes">
                        {form.notes.map((note) => (
                            <Missing
                                key={note.kind}
                                title={`${note.group} (${note.count.toLocaleString()})`}
                            >
                                {note.sentence}
                                {note.examples.length > 0 &&
                                    ' ' +
                                        __('For example: :ids.', {
                                            ids: note.examples.join(', '),
                                        })}
                            </Missing>
                        ))}
                        {/* The plugins' post settings the file holds and no plugin here takes (issue 968). */}
                        {analysis.leftovers.map((row) => (
                            <Missing key={row.key} title={row.title}>
                                {row.line}
                            </Missing>
                        ))}
                    </ul>
                </Section>
            )}

            <Section
                id="import-file-missing"
                title={__('Not in an export file')}
            >
                <ul className="grid gap-3">
                    {form?.polylang === true && (
                        <Missing title={__('Languages')}>
                            {__(
                                'This site uses Polylang. An export file doesn’t say which posts are translations of each other, so every post comes across in the site’s default language, and its old address with a language prefix (such as /fr/) redirects to its new one. To keep the languages, connect the live site with Teme Companion instead.',
                            )}
                        </Missing>
                    )}
                    <Missing title={__('Passwords and roles')}>
                        {__(
                            'An export file has neither. People you add get the role you choose below and set a password with “Forgotten your password?” the first time they sign in.',
                        )}
                    </Missing>
                    <Missing title={__('Where menus sit')}>
                        {__(
                            'The menus come across; place them under Structure › Navigation after the import.',
                        )}
                    </Missing>
                    <Missing title={__('Redirects made by plugins')}>
                        {__(
                            'Each item’s own address comes across. Redirects kept by a plugin such as Redirection don’t.',
                        )}
                    </Missing>
                    {missingTypes.length > 0 && (
                        <Missing title={__('Custom types Teme doesn’t have')}>
                            {missingTypes.map((type) => (
                                <span key={type.key} className="block">
                                    {__n(
                                        ':type, :n item: this site has no :type type yet. Add one with a plugin or a types file, then import again.|:type, :n items: this site has no :type type yet. Add one with a plugin or a types file, then import again.',
                                        type.count,
                                        {
                                            type: type.label,
                                            n: type.count.toLocaleString(),
                                        },
                                    )}
                                </span>
                            ))}
                        </Missing>
                    )}
                    <Missing title={__('Widgets and theme settings')}>
                        {__('Set up in Teme’s theme.')}
                    </Missing>
                    <Missing title={__('Spam comments')}>
                        {__('WordPress leaves them out of the export.')}
                    </Missing>
                </ul>
                <p className="text-ink-2">
                    {__(
                        'To bring these too, connect the live site with Teme Companion instead.',
                    )}
                </p>
            </Section>

            <Section id="import-choices" title={__('Your choices')}>
                <p className="text-ink-2">
                    {__(
                        'Teme uses these for this import, and again if you import a newer file of the same site.',
                    )}
                </p>
                <FileChoices
                    onDraftsLeft={setDraftsLeft}
                    site={site}
                    form={form}
                    categories={plan.categoryList}
                    chosenBefore={
                        plan.remembered === null
                            ? plan.chosenCategories
                            : (plan.remembered.categories ?? null)
                    }
                    answers={plan.oldSiteAnswers ?? false}
                    copyReady={plan.copyReady}
                    resume={plan.resumeStart}
                    onCheckAgain={() =>
                        router.reload({
                            only: ['plan'],
                            onStart: () => setChecking(true),
                            onFinish: () => setChecking(false),
                        })
                    }
                    checking={checking}
                />
            </Section>
        </div>
    );
}

/** The options of one author's select: the person matched, added in a role, or credited to someone here. */
function authorOptions(
    form: FileChoicesForm,
    author: FileChoicesForm['authors'][number],
): { value: string; label: string }[] {
    const matched =
        author.matched === null
            ? []
            : [
                  {
                      value: `match:${author.matched}`,
                      label: __(':person (this site)', {
                          person:
                              form.people.find(
                                  (person) => person.value === author.matched,
                              )?.label ?? author.name,
                      }),
                  },
              ];
    const added = form.fileRoles.map((role) => ({
        value: `new:${role}`,
        label:
            role === 'author'
                ? __('Add :name as an author', { name: author.name })
                : role === 'contributor'
                  ? __('… as a contributor')
                  : __('… as an editor'),
    }));
    const credited = form.people
        .filter((person) => person.value !== author.matched)
        .map((person) => ({
            value: `to:${person.value}`,
            label: __('Credit to :person', { person: person.label }),
        }));

    return [...matched, ...added, ...credited];
}

/** The file's choices, with their defaults, and Start. */
function FileChoices({
    site,
    form,
    categories,
    chosenBefore,
    answers: siteAnswers,
    copyReady,
    resume,
    onCheckAgain,
    checking,
    onDraftsLeft,
}: {
    site: ImportSite;
    form: FileChoicesForm;
    /** The old site's categories, to bring only some posts. */
    categories: ImportCategory[];
    /** The categories to start with, or null for every one. */
    chosenBefore: string[] | null;
    answers: boolean;
    /** Whether a ready uploads copy is attached: the pictures can come from it. */
    copyReady: boolean;
    /** Send the form once at once: a start the password's confirmation interrupted. */
    resume: boolean;
    onCheckAgain: () => void;
    checking: boolean;
    /** Told whether drafts, or posts and pages, are left behind. */
    onDraftsLeft: (left: boolean) => void;
}) {
    const formRef = useRef<FormComponentRef>(null);

    // Carries the start on once the person is back from confirming their password.
    useEffect(() => {
        if (resume) {
            formRef.current?.submit();
        }
    }, [resume]);

    // The media choices are open when the site answers, or when a copy of its uploads can supply the pictures.
    const answers = siteAnswers || copyReady;

    const [media, setMedia] = useState<string>(answers ? form.media : 'links');

    useEffect(() => {
        if (answers) {
            setMedia(form.media);
        }
    }, [answers, form.media]);

    const [attachmentPages, setAttachmentPages] = useState<string>(
        form.attachmentPages,
    );
    const [drafts, setDrafts] = useState(form.drafts);
    const [left, setLeft] = useState<string[]>(form.left ?? []);
    const [ticked, setTicked] = useState<string[] | null>(
        stillThere(categories, chosenBefore),
    );
    // The posts themselves left behind leave nothing to choose from.
    const chosen = left.includes('posts') ? null : ticked;
    const mediaLeft = left.includes('media');
    const peopleLeft = left.includes('people');

    // Tells the plan above whether drafts, or posts and pages, are left behind, so its line about other statuses stays quiet (issue 967).
    const draftsLeft =
        !drafts || (left.includes('posts') && left.includes('pages'));
    useEffect(() => {
        onDraftsLeft?.(draftsLeft);
    }, [draftsLeft, onDraftsLeft]);
    const [types, setTypes] = useState<string[]>(
        form.types
            .filter((type) => type.type !== null && type.value !== '')
            .map((type) => type.key),
    );
    const host = site.host;

    return (
        <Form
            ref={formRef}
            {...ImportRunController.start.form({ source: site.id })}
            className="grid w-full max-w-(--form-max) gap-6"
            data-test="import-file-choices"
        >
            {({ processing, errors }) => (
                <>
                    <fieldset
                        className={GROUP}
                        aria-describedby="import-left-error"
                    >
                        <legend className={LEGEND}>
                            {__('What comes across')}
                        </legend>
                        <KindList
                            kinds={form.kinds}
                            left={left}
                            selectable
                            categories={categories}
                            chosen={ticked}
                            onChosenChange={setTicked}
                            onLeftChange={(next) => {
                                setLeft(next);
                                if (next.includes('media')) {
                                    setMedia('links');
                                } else if (media === 'links' && answers) {
                                    setMedia(form.media);
                                }
                            }}
                        />
                        <p className="text-small text-ink-2">
                            {__(
                                'An address of something you leave behind answers “not found” after the switch.',
                            )}
                        </p>
                        <InputError
                            id="import-left-error"
                            message={errors.left ?? errors.categories}
                        />
                    </fieldset>

                    <CategoryInputs chosen={chosen} />

                    {form.authors.length > 0 && !peopleLeft && (
                        <fieldset className={GROUP}>
                            <legend className={LEGEND}>{__('Authors')}</legend>
                            <p className="text-small text-ink-2">
                                {__(
                                    'Each author in the file, matched by email to a person on this site, or added. People added set their password with “Forgotten your password?” the first time they sign in; the import emails no one.',
                                )}
                            </p>
                            {form.authors.map((author, index) => (
                                <Field
                                    key={author.login}
                                    htmlFor={`import-author-${index}`}
                                    label={author.name}
                                    help={
                                        <>
                                            {__n(
                                                ':login · :email · :n item|:login · :email · :n items',
                                                author.items,
                                                {
                                                    login: author.login,
                                                    email: author.email,
                                                    n: author.items.toLocaleString(),
                                                },
                                            )}
                                            {author.matched !== null && (
                                                <span className="text-ok-ink block">
                                                    {__(
                                                        'Same email as a person on this site',
                                                    )}
                                                </span>
                                            )}
                                        </>
                                    }
                                    error={errors[`authors.${author.login}`]}
                                >
                                    <SelectField
                                        id={`import-author-${index}`}
                                        name={`authors[${author.login}]`}
                                        options={authorOptions(form, author)}
                                        defaultValue={author.value}
                                    />
                                </Field>
                            ))}
                        </fieldset>
                    )}

                    <fieldset className={GROUP}>
                        <legend className={LEGEND}>
                            {__('What to bring')}
                        </legend>
                        <FieldInline
                            htmlFor="import-bring-posts"
                            label={posts(form)}
                        >
                            <Checkbox
                                id="import-bring-posts"
                                checked
                                disabled
                            />
                        </FieldInline>
                        {form.types
                            .filter((type) => type.type !== null)
                            .map((type) => (
                                <FieldInline
                                    key={type.key}
                                    htmlFor={`import-type-${type.key}`}
                                    label={__(':type (:n)', {
                                        type: type.typeLabel ?? type.label,
                                        n: type.count.toLocaleString(),
                                    })}
                                >
                                    <Checkbox
                                        id={`import-type-${type.key}`}
                                        checked={types.includes(type.key)}
                                        onCheckedChange={(checked) =>
                                            setTypes((kept) =>
                                                checked === true
                                                    ? [...kept, type.key]
                                                    : kept.filter(
                                                          (key) =>
                                                              key !== type.key,
                                                      ),
                                            )
                                        }
                                    />
                                </FieldInline>
                            ))}
                        {form.types.map((type) => (
                            <input
                                key={type.key}
                                type="hidden"
                                name={`types[${type.key}]`}
                                value={
                                    type.type !== null &&
                                    types.includes(type.key)
                                        ? type.type
                                        : ''
                                }
                            />
                        ))}
                        <FieldInline
                            htmlFor="import-drafts"
                            label={__(
                                'Drafts, scheduled and private items too',
                            )}
                        >
                            <Checkbox
                                id="import-drafts"
                                checked={drafts}
                                onCheckedChange={(checked) =>
                                    setDrafts(checked === true)
                                }
                            />
                        </FieldInline>
                        <input
                            type="hidden"
                            name="drafts"
                            value={drafts ? '1' : '0'}
                        />
                        <input
                            type="hidden"
                            name="comments"
                            value={left.includes('comments') ? '0' : '1'}
                        />
                    </fieldset>

                    {!mediaLeft && (
                        <fieldset
                            className={GROUP}
                            aria-describedby="import-media-error"
                        >
                            <legend className={LEGEND}>
                                {__('Media files')}
                            </legend>
                            <p className="text-small text-ink-2">
                                {__(
                                    'The file lists :n media files; the files themselves are on the old site.',
                                    {
                                        n: (
                                            form.mediaCount ?? 0
                                        ).toLocaleString(),
                                    },
                                )}
                            </p>
                            {!siteAnswers && copyReady && (
                                <Notice tone="ok" data-test="import-copy-ready">
                                    {__(
                                        ':host doesn’t answer, but the pictures come from the uploads copy.',
                                        { host },
                                    )}
                                </Notice>
                            )}
                            {!answers && (
                                <Notice
                                    tone="warn"
                                    data-test="import-old-site-silent"
                                    action={
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            disabled={checking}
                                            onClick={onCheckAgain}
                                            data-test="import-old-site-check-again"
                                        >
                                            {checking
                                                ? __('Checking…')
                                                : __('Check again')}
                                        </Button>
                                    }
                                >
                                    {__(
                                        ':host doesn’t answer. Teme can’t download the media files from it. Bring the site back for the import, or keep them as links and add them later.',
                                        { host },
                                    )}
                                </Notice>
                            )}
                            <RadioGroup
                                name="media"
                                // With chosen categories the pictures always follow the articles, so both ways are one.
                                value={
                                    chosen !== null && media === 'later'
                                        ? 'download'
                                        : media
                                }
                                onValueChange={setMedia}
                            >
                                <div className="flex flex-wrap items-center gap-2">
                                    <RadioGroupChoice
                                        id="import-media-download"
                                        value="download"
                                        disabled={!answers}
                                        label={__('Download them from :host', {
                                            host,
                                        })}
                                        description={
                                            chosen === null
                                                ? undefined
                                                : __(
                                                      'Only the pictures the chosen posts and your pages use, after the articles',
                                                  )
                                        }
                                    />
                                    {siteAnswers && (
                                        <StatusPill
                                            tone="ok"
                                            data-test="import-old-site-answers"
                                        >
                                            {__(':host answers', { host })}
                                        </StatusPill>
                                    )}
                                </div>
                                {chosen === null && (
                                    <RadioGroupChoice
                                        id="import-media-later"
                                        value="later"
                                        disabled={!answers}
                                        label={__(
                                            'Bring the articles first, then the pictures',
                                        )}
                                        description={__(
                                            'Posts show their pictures from :host until each is copied here',
                                            { host },
                                        )}
                                    />
                                )}
                                <RadioGroupChoice
                                    id="import-media-links"
                                    value="links"
                                    label={__('Keep them on :host as links', {
                                        host,
                                    })}
                                    description={__(
                                        'Pictures break when the old site closes',
                                    )}
                                />
                            </RadioGroup>
                            <InputError
                                id="import-media-error"
                                message={errors.media}
                            />
                        </fieldset>
                    )}

                    {!mediaLeft && (
                        <fieldset
                            className={GROUP}
                            aria-describedby="import-attachment-pages-error"
                        >
                            <legend className={LEGEND}>
                                {__('Old attachment pages')}
                            </legend>
                            <p className="text-small text-ink-2">
                                {__(
                                    'WordPress gave every uploaded file a page of its own. Teme has none, so readers and search engines who follow an old one are sent on.',
                                )}
                            </p>
                            <RadioGroup
                                name="attachment_pages"
                                value={attachmentPages}
                                onValueChange={setAttachmentPages}
                            >
                                <RadioGroupChoice
                                    id="import-attachment-pages-file"
                                    value="file"
                                    label={__('Send them to the file')}
                                    description={__(
                                        'What Yoast SEO does by default',
                                    )}
                                />
                                <RadioGroupChoice
                                    id="import-attachment-pages-post"
                                    value="post"
                                    label={__(
                                        'Send them to the post or page the file was uploaded for',
                                    )}
                                    description={__(
                                        'What Rank Math does by default. A file with no post goes to the file',
                                    )}
                                />
                                <RadioGroupChoice
                                    id="import-attachment-pages-none"
                                    value="none"
                                    label={__('Don’t keep them')}
                                    description={__(
                                        'Each old one answers “not found”',
                                    )}
                                />
                            </RadioGroup>
                            <InputError
                                id="import-attachment-pages-error"
                                message={errors.attachment_pages}
                            />
                        </fieldset>
                    )}

                    {mediaLeft && (
                        <input type="hidden" name="media" value="links" />
                    )}

                    {peopleLeft ? (
                        <Field
                            htmlFor="import-owner"
                            label={__('Items whose author is gone')}
                            help={__(
                                'Every item belongs to this person, because people were left behind.',
                            )}
                            error={errors.owner}
                        >
                            <SelectField
                                id="import-owner"
                                name="owner"
                                options={form.people}
                                defaultValue={form.owner}
                            />
                        </Field>
                    ) : (
                        <input type="hidden" name="owner" value={form.owner} />
                    )}
                    <input
                        type="hidden"
                        name="pause"
                        value={String(form.pause)}
                    />

                    <fieldset className={GROUP}>
                        <legend className={LEGEND}>
                            {__('Category and tag addresses')}
                        </legend>
                        <p className="text-small text-ink-2">
                            {__(
                                'The file has each post’s and page’s address, but not where the old site put its category and tag pages. These came from the file’s links; change them if the old site used others.',
                            )}
                        </p>
                        <Base
                            id="import-category-base"
                            name="category_base"
                            host={host}
                            value={form.categoryBase}
                            example={form.categoryExample}
                            error={errors.category_base}
                            label={__('Category addresses')}
                            none={__(
                                'No prefix: category pages sit straight after the site’s address, as Yoast’s “Remove category prefix” makes them.',
                            )}
                        />
                        <Base
                            id="import-tag-base"
                            name="tag_base"
                            host={host}
                            value={form.tagBase}
                            example={form.tagExample}
                            error={errors.tag_base}
                            label={__('Tag addresses')}
                            none={__(
                                'No prefix: tag pages sit straight after the site’s address, as a plugin can make them.',
                            )}
                        />
                    </fieldset>

                    <div className="grid justify-items-start gap-2">
                        <InputError
                            id="import-choices-error"
                            message={errors.choices ?? errors.file}
                        />
                        <Button
                            type="submit"
                            data-test="import-start"
                            aria-describedby="import-choices-error"
                            disabled={processing || chosen?.length === 0}
                        >
                            {__('Start the import')}
                        </Button>
                        <p className="text-small text-ink-2">
                            {__(
                                'Teme asks for your password first, unless you confirmed it recently. The import runs in the background: you can leave this page, and the result reaches your inbox.',
                            )}
                        </p>
                    </div>
                </>
            )}
        </Form>
    );
}

/** The posts' and pages' line of What to bring, with their counts. */
function posts(form: FileChoicesForm): string {
    return __('Posts (:posts) and Pages (:pages)', {
        posts: form.postCount.toLocaleString(),
        pages: form.pageCount.toLocaleString(),
    });
}

/** One base of the old site's term addresses, shown inside its address: {host}/[category]/news/. */
function Base({
    id,
    name,
    host,
    value,
    example,
    error,
    label,
    none,
}: {
    id: string;
    name: string;
    host: string;
    value: string;
    example: string;
    error?: string;
    label: string;
    none: string;
}) {
    // An empty base is no prefix: the pages sit straight after the site's address.
    const [bare, setBare] = useState(value === '');
    const [base, setBase] = useState(value === '' ? '' : value);
    const slug = example === '' ? '…' : example;

    return (
        <div className="grid gap-2">
            <Field htmlFor={id} label={label} error={error}>
                <div className="text-small flex flex-wrap items-center gap-1 font-mono">
                    <span className="text-ink-2">{host}/</span>
                    {!bare && (
                        <Input
                            id={id}
                            value={base}
                            onChange={(event) => setBase(event.target.value)}
                            className="w-40 font-mono"
                            autoComplete="off"
                            spellCheck={false}
                        />
                    )}
                    <span className="text-ink-2">
                        {bare ? `${slug}/` : `/${slug}/`}
                    </span>
                </div>
            </Field>
            <input type="hidden" name={name} value={bare ? '' : base} />
            <FieldInline htmlFor={`${id}-none`} label={none}>
                <Checkbox
                    id={`${id}-none`}
                    checked={bare}
                    onCheckedChange={(checked) => setBare(checked === true)}
                />
            </FieldInline>
        </div>
    );
}
