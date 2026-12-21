import { Link } from '@inertiajs/react';
import { Form } from '@/components/form';
import PromoteSiteController from '@/actions/App/Http/Admin/Tools/Backups/PromoteSiteController';
import PasswordInput from '@/components/password-input';
import { AuthLink, AuthPage } from '@/components/patterns/auth-page';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';
import { dashboard } from '@/routes';

export default function MakeReal() {
    return (
        <AuthPage brand="teme" title={__('Bring the newest backup')}>
            <Notice tone="warn" title={__('What this does')}>
                {__(
                    'It brings your old site’s newest backup here and makes this the real site. Everything on this copy is replaced, including anything you wrote or changed on it since it was brought here.',
                )}
            </Notice>
            <div className="text-body text-ink-2 grid gap-2">
                <h2 className="text-ink font-medium">
                    {__('Before you start')}
                </h2>
                <ol className="grid list-decimal gap-2 ps-5">
                    <li>{__('Stop writing on the old site.')}</li>
                    <li>
                        {__(
                            'Take a backup there now: Tools › Backups › Back up now. Anything written after that backup won’t come across.',
                        )}
                    </li>
                    <li>
                        {__(
                            'Have the storage details and recovery key ready. Teme didn’t keep them, so you type them again.',
                        )}
                    </li>
                </ol>
                <p>
                    {__(
                        'Afterwards this site sends email, publishes on schedule, backs up, and search engines can find it. Point your domain here, and keep the old site for a week before switching it off.',
                    )}
                </p>
            </div>
            <Form
                {...PromoteSiteController.start.form()}
                noValidate
                className="grid gap-5"
                resetOnError={['current_password']}
            >
                {({ processing, errors }) => (
                    <>
                        <Field
                            htmlFor="current_password"
                            label={__('Your password')}
                            error={errors.current_password}
                        >
                            <PasswordInput
                                id="current_password"
                                name="current_password"
                                autoComplete="current-password"
                            />
                        </Field>
                        <Button
                            type="submit"
                            variant="primary"
                            loading={processing}
                        >
                            {__('Continue')}
                        </Button>
                    </>
                )}
            </Form>
            <AuthLink asChild>
                <Link href={dashboard()}>{__('Back to the dashboard')}</Link>
            </AuthLink>
        </AuthPage>
    );
}
