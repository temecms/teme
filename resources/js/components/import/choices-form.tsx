import type { FormComponentRef } from '@inertiajs/core';
import { Form } from '@/components/form';
import { useEffect, useRef, useState } from 'react';
import ImportRunController from '@/actions/App/Http/Admin/Tools/Import/ImportRunController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { CategoryInputs } from '@/components/import/category-choice';
import { Field, FieldInline } from '@/components/ui/field';
import { RadioGroup, RadioGroupChoice } from '@/components/ui/radio-group';
import { SelectField } from '@/components/ui/select-field';
import { __, __n } from '@/lib/i18n';
import type {
    ChoicesForm as ChoicesFormView,
    RememberedChoices,
} from '@/types/import';

/** A group of choices: its legend, a line on what it is for, and its error. */
const LEGEND = 'text-body text-ink font-semibold';
const GROUP = 'grid gap-4';

/**
 * The choices an import needs, with their defaults, and Start (I-227). The
 * choices kept across the password's confirmation start the form, so nothing
 * is chosen twice.
 */
export function ChoicesForm({
    siteId,
    form,
    remembered,
    left,
    chosen = null,
    resume = false,
    onDraftsLeft,
}: {
    siteId: string;
    form: ChoicesFormView;
    remembered: RememberedChoices | null;
    /** The kinds left behind, ticked under What comes across (issue 656). */
    left: string[];
    /** The only categories whose posts come, or null for every one. */
    chosen?: string[] | null;
    /** Send the form once at once: a start the password's confirmation interrupted. */
    resume?: boolean;
    /** Told whether drafts, or posts and pages, are left behind. */
    onDraftsLeft?: (left: boolean) => void;
}) {
    // What starts each choice: the choices kept across the password's
    // confirmation, else the screen's defaults.
    const role = (key: string, fallback: string): string =>
        remembered?.roles[key] ?? fallback;
    const [ticked, setTicked] = useState<string[]>(
        remembered?.outside_images ?? [],
    );

    const [media, setMedia] = useState<string>(remembered?.media ?? form.media);
    const [attachmentPages, setAttachmentPages] = useState<string>(
        remembered?.attachment_pages ?? form.attachmentPages,
    );
    const [drafts, setDrafts] = useState(
        remembered?.drafts ?? form.drafts ?? true,
    );
    const mediaLeft = left.includes('media');
    const peopleLeft = left.includes('people');

    // Tells the plan above whether drafts, or posts and pages, are left behind, so its line about other statuses stays quiet (issue 967).
    const draftsLeft =
        !drafts || (left.includes('posts') && left.includes('pages'));
    useEffect(() => {
        onDraftsLeft?.(draftsLeft);
    }, [draftsLeft, onDraftsLeft]);

    const formRef = useRef<FormComponentRef>(null);

    // Media left behind stay on the old site as links; ticked again, the default comes back.
    useEffect(() => {
        if (mediaLeft) {
            setMedia('links');
        } else {
            setMedia((current) => (current === 'links' ? form.media : current));
        }
    }, [mediaLeft, form.media]);

    // Carries the start on once the person is back from confirming their password.
    useEffect(() => {
        if (resume) {
            formRef.current?.submit();
        }
    }, [resume]);

    return (
        <Form
            ref={formRef}
            {...ImportRunController.start.form({ source: siteId })}
            className="grid gap-6"
            aria-describedby="import-left-error"
        >
            {({ processing, errors }) => (
                <>
                    {left.map((kind) => (
                        <input
                            key={kind}
                            type="hidden"
                            name="left[]"
                            value={kind}
                        />
                    ))}
                    <CategoryInputs chosen={chosen} />
                    <InputError
                        id="import-left-error"
                        message={errors.left ?? errors.categories}
                    />

                    <FieldInline
                        htmlFor="import-drafts"
                        label={__('Include drafts and scheduled items')}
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

                    {form.roles.length > 0 && !peopleLeft && (
                        <fieldset
                            className={GROUP}
                            aria-describedby="import-roles-error"
                        >
                            <legend className={LEGEND}>
                                {__('Custom roles')}
                            </legend>
                            <p className="text-small text-ink-2">
                                {__(
                                    'WordPress roles Teme doesn’t have. People with them get the role you choose, or stay behind.',
                                )}
                            </p>
                            {form.roles.map((row) => (
                                <Field
                                    key={row.key}
                                    htmlFor={`import-role-${row.key}`}
                                    label={row.key}
                                    error={errors[`roles.${row.key}`]}
                                >
                                    <SelectField
                                        id={`import-role-${row.key}`}
                                        name={`roles[${row.key}]`}
                                        options={form.roleOptions}
                                        defaultValue={role(row.key, row.value)}
                                    />
                                </Field>
                            ))}
                            <InputError
                                id="import-roles-error"
                                message={errors.roles}
                            />
                        </fieldset>
                    )}

                    <Field
                        htmlFor="import-owner"
                        label={__('Items whose author is gone')}
                        help={
                            peopleLeft
                                ? __(
                                      'Every item belongs to this person, because people were left behind.',
                                  )
                                : __(
                                      'Posts and pages whose WordPress author was deleted belong to this person.',
                                  )
                        }
                        error={errors.owner}
                    >
                        <SelectField
                            id="import-owner"
                            name="owner"
                            options={form.people}
                            defaultValue={remembered?.owner ?? form.owner}
                        />
                    </Field>

                    {form.outsideHosts.length > 0 && (
                        <fieldset
                            className={GROUP}
                            aria-describedby="import-outside-images-error"
                        >
                            <legend className={LEGEND}>
                                {__('Images from other sites')}
                            </legend>
                            <p className="text-small text-ink-2">
                                {__(
                                    'Posts show images kept on these sites, and go on showing them from there. An image disappears if its site removes it. Tick a site to copy its images into the media library.',
                                )}
                            </p>
                            {form.outsideHosts.map((row, index) => (
                                <FieldInline
                                    key={row.host}
                                    htmlFor={`import-host-${index}`}
                                    label={__(':host (:images)', {
                                        host: row.host,
                                        images: __n(
                                            ':count image|:count images',
                                            row.count,
                                            {
                                                count: row.count.toLocaleString(),
                                            },
                                        ),
                                    })}
                                >
                                    <Checkbox
                                        id={`import-host-${index}`}
                                        checked={ticked.includes(row.host)}
                                        onCheckedChange={(checked) =>
                                            setTicked((hosts) =>
                                                checked === true
                                                    ? [...hosts, row.host]
                                                    : hosts.filter(
                                                          (host) =>
                                                              host !== row.host,
                                                      ),
                                            )
                                        }
                                    />
                                </FieldInline>
                            ))}
                            {ticked.map((host) => (
                                <input
                                    key={host}
                                    type="hidden"
                                    name="outside_images[]"
                                    value={host}
                                />
                            ))}
                            <InputError
                                id="import-outside-images-error"
                                message={errors.outside_images}
                            />
                        </fieldset>
                    )}

                    {!mediaLeft && chosen !== null && (
                        <>
                            <input type="hidden" name="media" value="later" />
                            <p
                                className="text-body text-ink-2"
                                data-test="import-media-used"
                            >
                                {__(
                                    'Media files: only the pictures the chosen posts and your pages use are copied, after the articles. Posts show them from the old site until then.',
                                )}
                            </p>
                        </>
                    )}
                    {!mediaLeft && chosen === null && (
                        <fieldset
                            className={GROUP}
                            aria-describedby="import-media-error"
                        >
                            <legend className={LEGEND}>
                                {__('Media files')}
                            </legend>
                            <RadioGroup
                                name="media"
                                value={media}
                                onValueChange={setMedia}
                            >
                                <RadioGroupChoice
                                    id="import-media-download"
                                    value="download"
                                    label={__(
                                        'Download them with the articles',
                                    )}
                                />
                                <RadioGroupChoice
                                    id="import-media-later"
                                    value="later"
                                    label={__(
                                        'Bring the articles first, then the pictures',
                                    )}
                                    description={__(
                                        'Posts show their pictures from the old site until each is copied here',
                                    )}
                                />
                            </RadioGroup>
                            <InputError
                                id="import-media-error"
                                message={errors.media}
                            />
                        </fieldset>
                    )}
                    {mediaLeft && (
                        <input type="hidden" name="media" value="links" />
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

                    <Field
                        htmlFor="import-pause"
                        label={__('Pause between requests')}
                        help={__(
                            'The old site stays live while Teme reads it. A pause keeps it quick for its readers.',
                        )}
                        error={errors.pause}
                    >
                        <SelectField
                            id="import-pause"
                            name="pause"
                            options={form.pauses}
                            defaultValue={String(
                                remembered?.pause ?? form.pause,
                            )}
                        />
                    </Field>

                    <div className="grid justify-items-start gap-2">
                        <InputError
                            id="import-choices-error"
                            message={errors.choices}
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
