import InputError from '@/components/input-error';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';

/** What an author page shows of its person beside their name and biography. */
export type PublicProfile = {
    role: string;
    coverage: string;
    links: { label: string; url: string }[];
};

/**
 * The title, what they cover and up to six links on a person's author page:
 * on your own profile, and on someone else's from People (issue 1903),
 * where they are named for them.
 */
export function AuthorPageFields({
    profile,
    errors,
    own = true,
}: {
    profile: PublicProfile;
    errors: Partial<Record<string, string>>;
    /** Whether the fields speak to the person themself. */
    own?: boolean;
}) {
    return (
        <>
            <Field
                htmlFor="public-role"
                label={own ? __('Your title') : __('Title')}
                help={__('For example “Senior editor”.')}
                error={errors['public_profile.role']}
            >
                <Input
                    id="public-role"
                    name="public_profile[role]"
                    defaultValue={profile.role}
                    maxLength={120}
                />
            </Field>
            <Field
                htmlFor="public-coverage"
                label={own ? __('What you cover') : __('What they cover')}
                error={errors['public_profile.coverage']}
            >
                <Input
                    id="public-coverage"
                    name="public_profile[coverage]"
                    defaultValue={profile.coverage}
                    maxLength={255}
                />
            </Field>
            <div className="grid gap-3">
                <p className="text-small text-ink-2 font-medium">
                    {__('Links, up to six')}
                </p>
                {Array.from({ length: 6 }, (_, index) => (
                    <div key={index} className="grid gap-2 sm:grid-cols-2">
                        <Input
                            name={`public_profile[links][${index}][label]`}
                            defaultValue={profile.links[index]?.label ?? ''}
                            maxLength={60}
                            aria-label={__('Link :number label', {
                                number: index + 1,
                            })}
                            placeholder={__('Label')}
                        />
                        <Input
                            type="url"
                            name={`public_profile[links][${index}][url]`}
                            defaultValue={profile.links[index]?.url ?? ''}
                            maxLength={500}
                            aria-label={__('Link :number address', {
                                number: index + 1,
                            })}
                            placeholder={__('https://example.org')}
                        />
                        <InputError
                            message={
                                errors[`public_profile.links.${index}.label`] ??
                                errors[`public_profile.links.${index}.url`]
                            }
                        />
                    </div>
                ))}
            </div>
        </>
    );
}
