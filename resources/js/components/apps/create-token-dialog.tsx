import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ManagementApiController from '@/actions/App/Http/Admin/Settings/ManagementApiController';
import { AccessChooser } from '@/components/apps/access-chooser';
import type { AccessGroup, AccessSet } from '@/components/apps/access-chooser';
import { CopyField } from '@/components/apps/copy-field';
import { post } from '@/components/editor/editor-http';
import InputError from '@/components/input-error';
import { FreshPasswordInline } from '@/components/patterns/fresh-password';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { SelectField } from '@/components/ui/select-field';
import { __ } from '@/lib/i18n';

/** The first message of a refused field in a 422 answer. */
function firstError(
    body: Record<string, unknown>,
    key: string,
): string | undefined {
    const errors = body.errors as Record<string, string[]> | undefined;

    return errors?.[key]?.[0];
}

/**
 * Create a token: name, person, what it may do and an optional end, then the
 * secret shown once beside the address it goes with. The secret comes back as
 * JSON and is never kept in the page's props or the session; a lapsed password
 * is asked for in the dialog, so what was typed stays.
 */
export function CreateTokenDialog({
    open,
    onOpenChange,
    address,
    people,
    sets,
    groups,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    address: string;
    people: { value: string; label: string }[];
    sets: AccessSet[];
    groups: AccessGroup[];
}) {
    // Drafts first: a person publishes, until someone says otherwise.
    const usual =
        sets.find((set) => set.value === 'drafts')?.may ?? sets[0]?.may ?? [];
    const [name, setName] = useState('');
    const [person, setPerson] = useState('');
    const [may, setMay] = useState<string[]>(usual);
    const [ends, setEnds] = useState('');
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const [errors, setErrors] = useState<Record<string, string | undefined>>(
        {},
    );
    const [secret, setSecret] = useState<string | null>(null);

    const close = (next: boolean) => {
        if (!next) {
            if (secret !== null) {
                router.reload({ only: ['connections'] });
            }

            setName('');
            setPerson('');
            setMay(usual);
            setEnds('');
            setErrors({});
            setAsking(false);
            setSecret(null);
        }

        onOpenChange(next);
    };

    const send = async () => {
        setBusy(true);
        setErrors({});

        try {
            const reply = await post(ManagementApiController.store.url(), {
                name,
                user_id: person,
                may,
                expires_at: ends,
            });

            if (reply.status === 423) {
                setAsking(true);
            } else if (reply.status === 422) {
                setErrors({
                    name: firstError(reply.body, 'name'),
                    user: firstError(reply.body, 'user'),
                    may: firstError(reply.body, 'abilities'),
                    ends: firstError(reply.body, 'expires_at'),
                });
            } else if (
                reply.status === 201 &&
                typeof reply.body.secret === 'string'
            ) {
                setAsking(false);
                setSecret(reply.body.secret);
            } else {
                setErrors({
                    name: __('The token could not be made. Try again.'),
                });
            }
        } catch {
            setErrors({ name: __('The token could not be made. Try again.') });
        } finally {
            setBusy(false);
        }
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        void send();
    };

    return (
        <Dialog open={open} onOpenChange={close}>
            <ResponsiveDialogContent data-test="api-key-dialog">
                <DialogHeader>
                    <DialogTitle>
                        {secret === null
                            ? __('Create a token')
                            : __('Your new token')}
                    </DialogTitle>
                    <DialogDescription>
                        {secret === null
                            ? __(
                                  'For apps that ask for a token, and for scripts.',
                              )
                            : __(
                                  'Paste both into your app. Copy the token now: you won’t see it again.',
                              )}
                    </DialogDescription>
                </DialogHeader>

                {secret !== null ? (
                    <div className="grid gap-4">
                        <CopyField
                            id="api-key-secret"
                            label={__('Token')}
                            value={secret}
                            test="api-key-secret"
                        />
                        <CopyField
                            id="api-key-address"
                            label={__('MCP server address')}
                            value={address}
                            test="api-key-address"
                        />
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" data-test="api-key-done">
                                    {__('Done')}
                                </Button>
                            </DialogClose>
                        </DialogFooter>
                    </div>
                ) : (
                    <form noValidate className="grid gap-4" onSubmit={submit}>
                        <Field
                            htmlFor="api-key-name"
                            label={__('Name')}
                            help={__(
                                'Say which app or script uses it, such as “Newsroom importer”.',
                            )}
                            error={errors.name}
                        >
                            <Input
                                id="api-key-name"
                                value={name}
                                onChange={(event) =>
                                    setName(event.target.value)
                                }
                                autoComplete="off"
                                data-test="api-key-name"
                            />
                        </Field>
                        <Field
                            htmlFor="api-key-person"
                            label={__('Works as')}
                            help={__('It can’t do more than this person may.')}
                            error={errors.user}
                        >
                            <SelectField
                                id="api-key-person"
                                value={person}
                                onValueChange={setPerson}
                                emptyLabel={__('Choose a person')}
                                options={people}
                            />
                        </Field>
                        <div className="grid gap-2">
                            <p className="text-small text-ink-2 font-medium">
                                {__('What it may do')}
                            </p>
                            <AccessChooser
                                sets={sets}
                                groups={groups}
                                may={may}
                                onChange={setMay}
                            />
                            <InputError message={errors.may} />
                        </div>
                        <Field
                            htmlFor="api-key-expires"
                            label={__('Ends on')}
                            help={__(
                                'Leave empty for a token that never ends.',
                            )}
                            error={errors.ends}
                        >
                            <Input
                                id="api-key-expires"
                                type="date"
                                value={ends}
                                onChange={(event) =>
                                    setEnds(event.target.value)
                                }
                            />
                        </Field>
                        <FreshPasswordInline
                            open={asking}
                            onOpenChange={setAsking}
                            title={__('Confirm your password')}
                            text={__(
                                'Type your password to carry on. What you typed stays here.',
                            )}
                            onConfirmed={() => void send()}
                        />
                        {!asking && (
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {__('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    loading={busy}
                                    disabled={may.length === 0}
                                    data-test="api-key-create"
                                >
                                    {__('Create token')}
                                </Button>
                            </DialogFooter>
                        )}
                    </form>
                )}
            </ResponsiveDialogContent>
        </Dialog>
    );
}
