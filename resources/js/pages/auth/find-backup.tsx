import { Link } from '@inertiajs/react';
import BringSiteController from '@/actions/App/Http/Admin/Auth/BringSiteController';
import { Form } from '@/components/form';
import { AuthLink, AuthPage } from '@/components/patterns/auth-page';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { StepBar } from '@/components/ui/step-bar';
import { __ } from '@/lib/i18n';
import { show } from '@/routes/first-run';

/** The guide's section on where each value is, on the old site and at the provider (issue 1248). */
const GUIDE =
    'https://github.com/temecms/teme/blob/main/docs/guides/operators/bring-a-site-from-a-backup.md#where-to-find-each-value';

/**
 * Find your backup (issues 1247, 1248, 1249; drawn and approved for 2.0.2):
 * where the backups are on the left, the keys on the right, so the card fits
 * a laptop's screen; a line under each field saying where to find it; the
 * address taken as providers show it; and a note while Teme searches, which
 * can take a minute. Teme's own errors, never the browser's.
 */
export default function FindBackup({
    location,
    retry,
}: {
    location: {
        endpoint?: string;
        bucket?: string;
        folder?: string;
        region?: string;
    };
    retry: boolean;
}) {
    return (
        <AuthPage
            brand="teme"
            width="wide"
            title={__('Find your backup')}
            lead={
                <>
                    {__(
                        'Copy these from the old site: Tools › Backups, then the place’s settings.',
                    )}{' '}
                    <a
                        href={GUIDE}
                        target="_blank"
                        rel="noreferrer"
                        className="text-accent underline"
                    >
                        {__('How to find each one')}
                    </a>
                </>
            }
        >
            <StepBar
                steps={[__('Find it'), __('Check it'), __('Bring it')]}
                current={0}
                aria-label={__('Bring a site steps')}
                className="grid grid-cols-3"
            />
            <Form
                {...BringSiteController.find.form()}
                noValidate
                transform={(data) => ({ ...data, retry })}
                resetOnError={[
                    'access_key_id',
                    'secret_access_key',
                    'recovery_key',
                ]}
                resetOnSuccess={[
                    'access_key_id',
                    'secret_access_key',
                    'recovery_key',
                ]}
                className="grid gap-5"
            >
                {({ errors, processing }) => (
                    <>
                        {errors.place && (
                            <Notice tone="warn">{errors.place}</Notice>
                        )}
                        <div className="grid gap-x-8 gap-y-5 md:grid-cols-2">
                            <fieldset className="grid content-start gap-4">
                                <legend className="text-caption text-ink-3 mb-1 font-semibold uppercase">
                                    {__('Where the backups are')}
                                </legend>
                                <Field
                                    htmlFor="endpoint"
                                    label={__('Storage address')}
                                    help={__(
                                        'Your provider’s S3 address, such as s3.us-west-004.backblazeb2.com. https:// is added for you.',
                                    )}
                                    error={errors.endpoint}
                                >
                                    <Input
                                        id="endpoint"
                                        name="endpoint"
                                        defaultValue={location.endpoint}
                                        inputMode="url"
                                        spellCheck={false}
                                        autoComplete="off"
                                        autoCapitalize="none"
                                    />
                                </Field>
                                <Field
                                    htmlFor="bucket"
                                    label={__('Bucket')}
                                    help={__(
                                        'The bucket’s name, as the old site shows it.',
                                    )}
                                    error={errors.bucket}
                                >
                                    <Input
                                        id="bucket"
                                        name="bucket"
                                        defaultValue={location.bucket}
                                        spellCheck={false}
                                        autoComplete="off"
                                        autoCapitalize="none"
                                    />
                                </Field>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        htmlFor="folder"
                                        label={__('Folder (optional)')}
                                        help={__(
                                            'Only if the old site used one.',
                                        )}
                                        error={errors.path ?? errors.folder}
                                    >
                                        <Input
                                            id="folder"
                                            name="folder"
                                            defaultValue={location.folder}
                                            spellCheck={false}
                                            autoComplete="off"
                                        />
                                    </Field>
                                    <Field
                                        htmlFor="region"
                                        label={__('Region (optional)')}
                                        help={__('Such as us-west-004.')}
                                        error={errors.region}
                                    >
                                        <Input
                                            id="region"
                                            name="region"
                                            defaultValue={location.region}
                                            spellCheck={false}
                                            autoComplete="off"
                                        />
                                    </Field>
                                </div>
                            </fieldset>
                            <fieldset className="grid content-start gap-4">
                                <legend className="text-caption text-ink-3 mb-1 font-semibold uppercase">
                                    {__('Keys')}
                                </legend>
                                <Field
                                    htmlFor="access_key_id"
                                    label={__('Access key ID')}
                                    help={__(
                                        'From your provider’s keys page (Backblaze: App Keys). It needs to read the bucket.',
                                    )}
                                    error={errors.access_key_id}
                                >
                                    <PasswordInput
                                        id="access_key_id"
                                        name="access_key_id"
                                        autoComplete="off"
                                    />
                                </Field>
                                <Field
                                    htmlFor="secret_access_key"
                                    label={__('Secret access key')}
                                    help={__(
                                        'Shown with the key ID when the key was made.',
                                    )}
                                    error={errors.secret_access_key}
                                >
                                    <PasswordInput
                                        id="secret_access_key"
                                        name="secret_access_key"
                                        autoComplete="off"
                                    />
                                </Field>
                                <Field
                                    htmlFor="recovery_key"
                                    label={__('Recovery key')}
                                    help={__(
                                        'The key you were shown once, when you set backups up. It opens the backup.',
                                    )}
                                    error={errors.recovery_key}
                                >
                                    <PasswordInput
                                        id="recovery_key"
                                        name="recovery_key"
                                        autoComplete="off"
                                    />
                                </Field>
                            </fieldset>
                        </div>
                        {processing && (
                            <Notice tone="info" data-test="finding-backups">
                                <span className="font-semibold">
                                    {__('Looking for your backups…')}
                                </span>{' '}
                                {__(
                                    'Teme is opening the storage and reading the list of backups. This can take a minute.',
                                )}
                            </Notice>
                        )}
                        <div className="border-line flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                            <AuthLink asChild>
                                <Link href={show()}>{__('Back')}</Link>
                            </AuthLink>
                            <p className="text-small text-ink-3">
                                {__(
                                    'These are used for this move only, and aren’t kept.',
                                )}
                            </p>
                            <Button
                                type="submit"
                                variant="primary"
                                loading={processing}
                                data-test="find-my-backups"
                            >
                                {processing
                                    ? __('Looking…')
                                    : retry
                                      ? __('Try again')
                                      : __('Find my backups')}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </AuthPage>
    );
}
