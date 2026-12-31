import { Head, setLayoutProps, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import PersonProfileController from '@/actions/App/Http/Admin/Users/PersonProfileController';
import { AuthorPageFields } from '@/components/account/author-page-fields';
import type { PublicProfile } from '@/components/account/author-page-fields';
import { Form } from '@/components/form';
import { MediaModal } from '@/components/media/media-modal';
import { FormPage, FormPanel } from '@/components/patterns/form-page';
import { SaveBar } from '@/components/patterns/save-bar';
import { InviteDialog } from '@/components/people/invite-dialog';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { PersonPicture } from '@/components/ui/person-picture';
import { Textarea } from '@/components/ui/textarea';
import { useSectionCrumb } from '@/lib/crumbs';
import { __, __n } from '@/lib/i18n';
import { show as showMedia } from '@/routes/media';
import type { MediaDetailsData, RoleOption } from '@/types';

type Person = {
    /** `user:12`, or `person:` and an ID for someone with no account. */
    key: string;
    kind: 'user' | 'person';
    id: string;
    name: string;
    bio: string;
    publicProfile: PublicProfile;
    pictureId: string | null;
    picture: string | null;
    articles: number;
    authorPage: { url: string; path: string } | null;
    email: string | null;
    /** Their role's name, for an account that has one. */
    role: string | null;
};

/** One fact about their account, with who changes it. */
function Fact({
    term,
    children,
    note,
}: {
    term: string;
    children: ReactNode;
    note?: string;
}) {
    return (
        <div className="grid min-w-0 gap-0.5 sm:flex sm:gap-3">
            <dt className="text-small text-ink-2 sm:w-40 sm:shrink-0">
                {term}
            </dt>
            <dd className="text-body text-ink grid min-w-0 wrap-anywhere">
                {children}
                {note !== undefined && (
                    <span className="text-small text-ink-2">{note}</span>
                )}
            </dd>
        </div>
    );
}

/**
 * What readers see of someone else (issue 1903), opened from People: their
 * picture, name, biography, title, what they cover and links, for a person
 * with an account or none. The picture is saved with the rest.
 */
export default function PersonProfile({
    person,
    peopleHref,
    pictureDefault,
    roles,
    invitationDays,
}: {
    person: Person;
    peopleHref: string;
    /** What shows with no picture: initials or gravatar. */
    pictureDefault: string;
    roles: RoleOption[];
    invitationDays: number;
}) {
    const manageCrumb = useSectionCrumb('manage');
    const { submit } = useHttp();
    const saved = { id: person.pictureId, url: person.picture };
    const [picture, setPicture] = useState(saved);
    const [choosing, setChoosing] = useState(false);
    const [inviting, setInviting] = useState(false);
    const account = person.kind === 'user';

    setLayoutProps({
        breadcrumbs: [
            manageCrumb,
            { title: __('People'), href: peopleHref },
            {
                title: person.name,
                href: PersonProfileController.edit.url({ person: person.key }),
            },
        ],
    });

    return (
        <>
            <Head title={__('Person: :name', { name: person.name })} />

            <FormPage
                title={person.name}
                description={
                    account
                        ? __n(
                              ':count article. They can change all of this too, in Your account.|:count articles. They can change all of this too, in Your account.',
                              person.articles,
                          )
                        : __n(
                              'A writer credited on :count article.|A writer credited on :count articles.',
                              person.articles,
                          )
                }
            >
                <Form
                    {...PersonProfileController.update.form({
                        person: person.key,
                    })}
                    options={{ preserveScroll: true }}
                    setDefaultsOnSuccess
                >
                    {({ processing, errors, isDirty, reset }) => (
                        <>
                            <FormPanel
                                title={__('What readers see')}
                                description={__(
                                    'On their page, under their articles and in lists of writers.',
                                )}
                            >
                                <div data-slot="field" className="grid gap-1">
                                    <span
                                        id="picture-label"
                                        className="text-small text-ink-2 font-medium"
                                    >
                                        {__('Picture')}
                                    </span>
                                    <input
                                        type="hidden"
                                        name="picture"
                                        value={picture.id ?? ''}
                                    />
                                    <div
                                        role="group"
                                        aria-labelledby="picture-label"
                                        aria-describedby="picture-help"
                                        className="flex flex-wrap items-center gap-4"
                                    >
                                        <PersonPicture
                                            name={person.name}
                                            src={picture.url}
                                            size={96}
                                            nameBeside={false}
                                        />
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                variant="neutral"
                                                size="sm"
                                                data-test="picture-choose"
                                                onClick={() =>
                                                    setChoosing(true)
                                                }
                                            >
                                                {__('Choose from Media')}
                                            </Button>
                                            {picture.id !== null && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    data-test="picture-remove"
                                                    onClick={() =>
                                                        setPicture({
                                                            id: null,
                                                            url: null,
                                                        })
                                                    }
                                                >
                                                    {__('Remove')}
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                    <p
                                        id="picture-help"
                                        className="text-caption text-ink-3"
                                    >
                                        {account &&
                                        pictureDefault === 'gravatar'
                                            ? __(
                                                  'With none, their Gravatar shows.',
                                              )
                                            : __(
                                                  'With none, their initials show.',
                                              )}
                                    </p>
                                    <InputError
                                        role="alert"
                                        message={errors.picture}
                                    />
                                </div>

                                <Field
                                    htmlFor="name"
                                    label={__('Name')}
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={person.name}
                                        required
                                        maxLength={255}
                                        autoComplete="off"
                                    />
                                </Field>
                                <Field
                                    htmlFor="bio"
                                    label={__('Short biography')}
                                    help={__('Up to 1,000 characters.')}
                                    error={errors.bio}
                                >
                                    <Textarea
                                        id="bio"
                                        name="bio"
                                        defaultValue={person.bio}
                                        maxLength={1000}
                                        rows={4}
                                    />
                                </Field>
                                <AuthorPageFields
                                    profile={person.publicProfile}
                                    errors={errors}
                                    own={false}
                                />
                            </FormPanel>

                            <FormPanel
                                title={
                                    account
                                        ? __('Their account')
                                        : __('No account')
                                }
                                description={
                                    account
                                        ? __(
                                              'They are told in their inbox when you save, and can change it back.',
                                          )
                                        : __n(
                                              'They can’t sign in. To let them, invite them: the :count article they are credited on stays theirs.|They can’t sign in. To let them, invite them: the :count articles they are credited on stay theirs.',
                                              person.articles,
                                          )
                                }
                            >
                                <dl className="grid gap-4">
                                    {account && (
                                        <>
                                            <Fact
                                                term={__('Email address')}
                                                note={__(
                                                    'Only they can change it.',
                                                )}
                                            >
                                                <span>{person.email}</span>
                                            </Fact>
                                            <Fact
                                                term={__('Role')}
                                                note={__(
                                                    'Changed from the People list.',
                                                )}
                                            >
                                                <span>
                                                    {person.role ?? '—'}
                                                </span>
                                            </Fact>
                                        </>
                                    )}
                                    {person.authorPage !== null && (
                                        <Fact term={__('Author page')}>
                                            <a
                                                href={person.authorPage.url}
                                                data-test="author-page"
                                                className="text-accent-ink justify-self-start underline-offset-2 hover:underline"
                                            >
                                                {person.authorPage.path}
                                            </a>
                                        </Fact>
                                    )}
                                </dl>
                                {!account && (
                                    <Button
                                        type="button"
                                        variant="neutral"
                                        className="justify-self-start"
                                        data-test="invite-writer"
                                        onClick={() => setInviting(true)}
                                    >
                                        {__('Invite :name', {
                                            name: person.name,
                                        })}
                                    </Button>
                                )}
                            </FormPanel>

                            <SaveBar
                                dirty={isDirty || picture.id !== saved.id}
                                processing={processing}
                                onDiscard={() => {
                                    reset();
                                    setPicture(saved);
                                }}
                                what={__('this profile')}
                                testId="save-person-profile"
                            />
                        </>
                    )}
                </Form>

                <MediaModal
                    open={choosing}
                    onOpenChange={setChoosing}
                    kinds={['image']}
                    action={__('Use as picture')}
                    onChoose={([id]) => {
                        if (id === undefined) {
                            return;
                        }

                        void submit(showMedia({ media: id })).then((details) =>
                            setPicture({
                                id,
                                url: (details as MediaDetailsData).thumbUrl,
                            }),
                        );
                    }}
                />
                {!account && (
                    <InviteDialog
                        open={inviting}
                        onOpenChange={setInviting}
                        roles={roles}
                        days={invitationDays}
                        writer={{ id: person.id, name: person.name }}
                    />
                )}
            </FormPage>
        </>
    );
}
