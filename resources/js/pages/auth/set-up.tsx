import { Form } from '@/components/form';
import { useState } from 'react';
import FirstRunController from '@/actions/App/Http/Admin/Auth/FirstRunController';
import PasswordInput from '@/components/password-input';
import { AuthPage } from '@/components/patterns/auth-page';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import { RadioGroup, RadioGroupCard } from '@/components/ui/radio-group';
import { SelectField } from '@/components/ui/select-field';
import { __ } from '@/lib/i18n';
import { passwordMinimum } from '@/lib/password';

type Props = {
    timezones: string[];
    passwordRules: string;
    hiddenAddresses: string | null;
};

/** The browser's own zone when the list has it, as Drupal's installer fills it; else UTC. */
function browserZone(timezones: string[]): string {
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;

    return timezones.includes(zone) ? zone : 'UTC';
}

/** The command, wherever the line has it, is drawn as code. */
const COMMAND = 'php artisan teme:setup-code';

function WithCommand({ line }: { line: string }) {
    const at = line.indexOf(COMMAND);

    if (at === -1) {
        return line;
    }

    return (
        <>
            {line.slice(0, at)}
            <code className="bg-surface-3 text-ink rounded-sm px-1 font-mono">
                {COMMAND}
            </code>
            {line.slice(at + COMMAND.length)}
        </>
    );
}

export default function SetUp({
    timezones,
    passwordRules,
    hiddenAddresses,
}: Props) {
    const [choice, setChoice] = useState('new');
    const bringing = choice === 'bring';
    const minimum = passwordMinimum(passwordRules);
    const [tickMissing, setTickMissing] = useState(false);

    return (
        <AuthPage
            brand="teme"
            title={__('Set up your site')}
            lead={__('Start a new site, or bring one you already have.')}
        >
            {hiddenAddresses ? (
                <Notice tone="warn" className="mb-5">
                    {hiddenAddresses}
                </Notice>
            ) : null}

            <Form
                {...FirstRunController.store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                resetOnError={['password', 'password_confirmation']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <Field
                            htmlFor="code"
                            label={__('Setup code')}
                            help={
                                <WithCommand
                                    line={__(
                                        'It’s at the end of the deploy log. Or run php artisan teme:setup-code on the server.',
                                    )}
                                />
                            }
                            error={errors.code}
                        >
                            <Input
                                id="code"
                                name="code"
                                autoComplete="off"
                                spellCheck={false}
                                autoCapitalize="characters"
                                autoFocus
                                required
                                className="font-mono"
                                placeholder={__('XXXX-XXXX-XXXX-XXXX')}
                            />
                        </Field>

                        <fieldset className="grid gap-2">
                            <legend className="text-small text-ink mb-2 font-medium">
                                {__('What do you want to do?')}
                            </legend>
                            <RadioGroup
                                name="setup_choice"
                                value={choice}
                                onValueChange={setChoice}
                                className="gap-2"
                            >
                                <RadioGroupCard
                                    id="setup-new"
                                    value="new"
                                    label={__('Start a new site')}
                                    description={__(
                                        'Name it and make its first account.',
                                    )}
                                />
                                <RadioGroupCard
                                    id="setup-bring"
                                    value="bring"
                                    label={__('Bring a site I already have')}
                                    description={__(
                                        'Move a Teme site here, with its posts, pictures, people, theme and plugins.',
                                    )}
                                />
                            </RadioGroup>
                        </fieldset>

                        {!bringing && (
                            <>
                                <Field
                                    htmlFor="site_title"
                                    label={__('Site title')}
                                    help={__(
                                        'You can change it later in Settings › General.',
                                    )}
                                    error={errors.site_title}
                                >
                                    <Input
                                        id="site_title"
                                        name="site_title"
                                        required
                                    />
                                </Field>

                                <Field
                                    htmlFor="timezone"
                                    label={__('Time zone')}
                                    help={__(
                                        'Used to show and schedule dates.',
                                    )}
                                    error={errors.timezone}
                                >
                                    <SelectField
                                        id="timezone"
                                        name="timezone"
                                        defaultValue={browserZone(timezones)}
                                        className="w-full"
                                        options={timezones.map((zone) => ({
                                            value: zone,
                                            label: zone,
                                        }))}
                                    />
                                </Field>

                                <hr className="border-line" />

                                <Field
                                    htmlFor="name"
                                    label={__('Your name')}
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        autoComplete="name"
                                        required
                                    />
                                </Field>

                                <Field
                                    htmlFor="email"
                                    label={__('Email address')}
                                    help={__(
                                        'Teme sends notices about the site here.',
                                    )}
                                    error={errors.email}
                                >
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        autoComplete="email"
                                        required
                                    />
                                </Field>

                                <Field
                                    htmlFor="password"
                                    label={__('Password')}
                                    help={
                                        minimum === null
                                            ? undefined
                                            : __(
                                                  'At least :count characters.',
                                                  {
                                                      count: minimum,
                                                  },
                                              )
                                    }
                                    error={errors.password}
                                >
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        autoComplete="new-password"
                                        required
                                        passwordrules={passwordRules}
                                        minimum={minimum}
                                        onShort={setTickMissing}
                                    />
                                </Field>

                                <Field
                                    htmlFor="password_confirmation"
                                    label={__('Type the password again')}
                                    error={errors.password_confirmation}
                                >
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        autoComplete="new-password"
                                        required
                                        passwordrules={passwordRules}
                                    />
                                </Field>
                            </>
                        )}

                        <Button
                            type="submit"
                            variant="primary"
                            className="w-full"
                            loading={processing}
                            disabled={tickMissing}
                            data-test="set-up-button"
                        >
                            {bringing ? __('Continue') : __('Set up the site')}
                        </Button>
                    </>
                )}
            </Form>
        </AuthPage>
    );
}
