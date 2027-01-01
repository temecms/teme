import { Head, setLayoutProps } from '@inertiajs/react';
import EmailSettingsController from '@/actions/App/Http/Admin/Settings/EmailSettingsController';
import { EmailFields, ServerFields } from '@/components/email/email-fields';
import { SettingsForm } from '@/components/fields/settings-form';
import InputError from '@/components/input-error';
import { SettingsPage } from '@/components/patterns/settings-page';
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';
import {
    email as emailSettings,
    index as settingsIndex,
} from '@/routes/settings';
import type { EmailSettingsPage } from '@/types';

/** How the site sends email now, and how its last test went. */
function State({ page }: { page: EmailSettingsPage }) {
    if (!page.sends) {
        return (
            <Notice
                tone="danger"
                data-test="email-state"
                title={__('This site can’t send email yet')}
            >
                {__(
                    'Password resets, invitations, comment notices and backup warnings reach nobody. You need an account with an email service; some are free for a small number of emails.',
                )}
            </Notice>
        );
    }

    if (page.lastTest !== null && !page.lastTest.worked) {
        return (
            <Notice
                tone="danger"
                data-test="email-state"
                title={__('The last test failed')}
            >
                {__(
                    'Emails may not arrive until this is put right. Send a test below to see why.',
                )}
            </Notice>
        );
    }

    return (
        <Notice
            tone="ok"
            data-test="email-state"
            title={
                page.server === null
                    ? __('This site sends email through :service', {
                          service: page.through,
                      })
                    : __('This site sends email as your server says')
            }
        >
            {page.lastTest === null
                ? __('Send a test below to be sure it arrives.')
                : __('The last test worked, on :date, to :address.', {
                      date: page.lastTest.at,
                      address: page.lastTest.to,
                  })}
        </Notice>
    );
}

/**
 * Settings › Email (issue 646): how the site sends email, who it comes from,
 * and a test. What the server's own settings say comes first, and is shown to
 * read alone.
 */
export default function EmailSettings(page: EmailSettingsPage) {
    setLayoutProps({
        breadcrumbs: [
            { title: __('Settings'), href: settingsIndex() },
            { title: __('Email'), href: emailSettings() },
        ],
    });

    return (
        <>
            <Head title={__('Email settings')} />

            <SettingsPage title={__('Email')} description={page.description}>
                <State page={page} />
                {page.server !== null ? (
                    <ServerFields page={page} server={page.server} />
                ) : (
                    <SettingsForm
                        action={EmailSettingsController.update.form()}
                        what={__(':page settings', { page: __('Email') })}
                        askInPlace
                    >
                        {({ errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="expected_version"
                                    value={page.version}
                                />
                                <InputError message={errors.expected_version} />
                                <EmailFields
                                    // Drawn afresh once saved, so the password typed is no longer in the page.
                                    key={page.version}
                                    page={page}
                                    errors={errors}
                                />
                            </>
                        )}
                    </SettingsForm>
                )}
            </SettingsPage>
        </>
    );
}
