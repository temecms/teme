import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppPermissionController from '@/actions/App/Http/Mcp/AppPermissionController';
import ManagementApiController from '@/actions/App/Http/Admin/Settings/ManagementApiController';
import { AccessChooser } from '@/components/apps/access-chooser';
import type { AccessGroup, AccessSet } from '@/components/apps/access-chooser';
import { useAsk } from '@/components/extensions/use-ask';
import InputError from '@/components/input-error';
import { AuthPage } from '@/components/patterns/auth-page';
import { Button } from '@/components/ui/button';
import { useBrand } from '@/hooks/use-brand';
import { __ } from '@/lib/i18n';

type Asking = {
    state: 'ask';
    app: string;
    person: string;
    /** The site the browser goes to next; null for an app on this device. */
    goesTo: string | null;
    token: string;
    sets: AccessSet[];
    groups: AccessGroup[];
    may: string[];
};

type AllowAppProps = Asking | { state: 'off' | 'not-yours' | 'unknown' };

/**
 * What may this app do here? The page an app that connects by signing in
 * sends its person to (issue 1880), or why it can't connect now.
 */
export default function AllowApp(props: AllowAppProps) {
    const site = useBrand().name;

    if (props.state === 'ask') {
        return (
            <AuthPage
                width="mid"
                title={__('What may :app do here?', { app: props.app })}
                lead={__(
                    'It works as you, :person, and can’t do more than you can. You can change this or stop it at any time.',
                    { person: props.person },
                )}
            >
                <Ask {...props} />
            </AuthPage>
        );
    }

    if (props.state === 'off') {
        return (
            <AuthPage
                title={__(':site isn’t taking apps now', { site })}
                lead={__(
                    'Apps and AI assistants are switched off on this site. Switch them on, then connect again.',
                )}
            >
                <Button asChild variant="primary" className="w-full">
                    <Link href={ManagementApiController.show.url()}>
                        {__('Open Apps and AI assistants')}
                    </Link>
                </Button>
            </AuthPage>
        );
    }

    return (
        <AuthPage
            title={
                props.state === 'unknown'
                    ? __('This app must connect again')
                    : __('Ask an administrator')
            }
            lead={
                props.state === 'unknown'
                    ? __(
                          'The site doesn’t know this request. Go back to the app, remove this site from it, and add it again.',
                      )
                    : __(
                          'Only an administrator can connect an app or an AI assistant to this site.',
                      )
            }
        >
            {null}
        </AuthPage>
    );
}

/** What it may do, and the two answers. */
function Ask({ goesTo, token, sets, groups, may }: Asking) {
    const [chosen, setChosen] = useState(may);
    const { errors } = usePage().props;
    const { ask, busy, password } = useAsk(
        __('Connecting an app asks for your password.'),
    );

    return (
        <>
            <AccessChooser
                sets={sets}
                groups={groups}
                may={chosen}
                onChange={setChosen}
            />
            <InputError message={errors.app ?? errors.may} />
            {password}
            <div className="grid gap-3">
                <div className="flex justify-end gap-2 max-sm:*:flex-1">
                    <Button
                        type="button"
                        variant="neutral"
                        disabled={busy}
                        data-test="app-refuse"
                        onClick={() =>
                            ask({
                                url: AppPermissionController.refuse.url(),
                                data: { auth_token: token },
                            })
                        }
                    >
                        {__('Don’t allow')}
                    </Button>
                    <Button
                        type="button"
                        variant="primary"
                        loading={busy}
                        disabled={chosen.length === 0}
                        data-test="app-allow"
                        onClick={() =>
                            ask({
                                url: AppPermissionController.allow.url(),
                                data: { auth_token: token, may: chosen },
                            })
                        }
                    >
                        {__('Allow')}
                    </Button>
                </div>
                <p className="text-small text-ink-2 text-end">
                    {goesTo === null
                        ? __(
                              'You go back to the app on this device after this.',
                          )
                        : __('You go back to :address after this.', {
                              address: goesTo,
                          })}
                </p>
            </div>
        </>
    );
}
