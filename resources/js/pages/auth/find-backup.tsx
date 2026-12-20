import { Form, Link } from '@inertiajs/react';
import { AuthLink, AuthPage } from '@/components/patterns/auth-page';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import BringSiteController from '@/actions/App/Http/Admin/Auth/BringSiteController';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { StepBar } from '@/components/ui/step-bar';
import { __ } from '@/lib/i18n';
import { show } from '@/routes/first-run';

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
            title={__('Find your backup')}
            lead={__(
                'Copy these from the old site: Tools › Backups, then the place’s settings.',
            )}
        >
            <StepBar
                steps={[__('Find it'), __('Check it'), __('Bring it')]}
                current={0}
                aria-label={__('Bring a site steps')}
                className="grid grid-cols-3"
            />
            <Form
                {...BringSiteController.find.form()}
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
                        <Field
                            htmlFor="endpoint"
                            label={__('Storage address')}
                            error={errors.endpoint}
                        >
                            <Input
                                id="endpoint"
                                name="endpoint"
                                defaultValue={location.endpoint}
                                type="url"
                                spellCheck={false}
                                autoComplete="off"
                                required
                            />
                        </Field>
                        <Field
                            htmlFor="bucket"
                            label={__('Bucket')}
                            error={errors.bucket}
                        >
                            <Input
                                id="bucket"
                                name="bucket"
                                defaultValue={location.bucket}
                                autoComplete="off"
                                required
                            />
                        </Field>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <Field
                                htmlFor="folder"
                                label={__('Folder (optional)')}
                                error={errors.path}
                            >
                                <Input
                                    id="folder"
                                    name="folder"
                                    defaultValue={location.folder}
                                    autoComplete="off"
                                />
                            </Field>
                            <Field
                                htmlFor="region"
                                label={__('Region (optional)')}
                                error={errors.region}
                            >
                                <Input
                                    id="region"
                                    name="region"
                                    defaultValue={location.region}
                                    autoComplete="off"
                                />
                            </Field>
                        </div>
                        <Field
                            htmlFor="access_key_id"
                            label={__('Access key ID')}
                            error={errors.access_key_id}
                        >
                            <PasswordInput
                                id="access_key_id"
                                name="access_key_id"
                                autoComplete="off"
                                required
                            />
                        </Field>
                        <Field
                            htmlFor="secret_access_key"
                            label={__('Secret access key')}
                            error={errors.secret_access_key}
                        >
                            <PasswordInput
                                id="secret_access_key"
                                name="secret_access_key"
                                autoComplete="off"
                                required
                            />
                        </Field>
                        <hr className="border-line" />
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
                                required
                            />
                        </Field>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <AuthLink asChild>
                                <Link href={show()}>{__('Back')}</Link>
                            </AuthLink>
                            <Button
                                type="submit"
                                variant="primary"
                                loading={processing}
                            >
                                {retry
                                    ? __('Try again')
                                    : __('Find my backups')}
                            </Button>
                        </div>
                        <p className="text-small text-ink-3">
                            {__(
                                'These are used for this move only, and aren’t kept.',
                            )}
                        </p>
                    </>
                )}
            </Form>
        </AuthPage>
    );
}
