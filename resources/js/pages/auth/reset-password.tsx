import { Form } from '@/components/form';
import { useState } from 'react';
import { update } from '@/routes/password';
import PasswordInput from '@/components/password-input';
import { AuthPage } from '@/components/patterns/auth-page';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';
import { passwordMinimum } from '@/lib/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const minimum = passwordMinimum(passwordRules);
    const [tickMissing, setTickMissing] = useState(false);

    return (
        <AuthPage
            title={__('Choose a new password')}
            tabTitle={__('Reset your password')}
            lead={__('Pick one you have not used here before.')}
        >
            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <Field
                            htmlFor="email"
                            label={__('Email address')}
                            error={errors.email}
                        >
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                value={email}
                                readOnly
                            />
                        </Field>

                        <Field
                            htmlFor="password"
                            label={__('New password')}
                            help={
                                minimum === null
                                    ? undefined
                                    : __('At least :count characters.', {
                                          count: minimum,
                                      })
                            }
                            error={errors.password}
                        >
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                autoFocus
                                passwordrules={passwordRules}
                                minimum={minimum}
                                onShort={setTickMissing}
                            />
                        </Field>

                        <Field
                            htmlFor="password_confirmation"
                            label={__('Type it again')}
                            error={errors.password_confirmation}
                        >
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                            />
                        </Field>

                        <Button
                            type="submit"
                            variant="primary"
                            className="w-full"
                            loading={processing}
                            disabled={tickMissing}
                            data-test="reset-password-button"
                        >
                            {__('Choose this password')}
                        </Button>
                    </>
                )}
            </Form>
        </AuthPage>
    );
}
