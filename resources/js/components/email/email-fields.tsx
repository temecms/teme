import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { EmailTest } from '@/components/email/email-test';
import { SettingsPanel } from '@/components/fields/settings-panel';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Notice } from '@/components/ui/notice';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';
import type { EmailService, EmailSettingsPage } from '@/types';

/** What is typed on the page, saved or not. */
export type EmailDraft = {
    service: string;
    host: string;
    port: string;
    username: string;
    password: string;
    from_name: string;
    from_address: string;
};

/** Whether an address belongs to the site's own domain. */
function isOwn(address: string, domain: string): boolean {
    const of = address.split('@')[1]?.toLowerCase() ?? '';

    return !of.includes('.') || of === domain || of.endsWith(`.${domain}`);
}

/** How the site's emails look in someone's inbox. */
function Inbox({ name, address }: { name: string; address: string }) {
    return (
        <div
            role="img"
            aria-label={__('How it looks in an inbox')}
            data-test="email-inbox"
            className="bg-surface-2 text-body grid min-w-0 rounded-md px-4 py-3"
        >
            <span className="truncate font-semibold">{name}</span>
            <span className="truncate">{__('Reset your password')}</span>
            <span className="text-small text-ink-3 truncate">{address}</span>
        </div>
    );
}

/** The services under what they are for, the ones made for a site first. */
function ServiceChoice({
    services,
    value,
    onChoose,
    ...rest
}: {
    services: EmailService[];
    value: string;
    onChoose: (service: string) => void;
    id: string;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
}) {
    const kinds = [
        ['sending', __('Made for sending from a website')],
        ['mailbox', __('A mailbox you already have')],
        ['other', __('Any other')],
    ] as const;

    return (
        <Select value={value} onValueChange={onChoose}>
            <SelectTrigger {...rest}>
                <SelectValue placeholder={__('Choose one')} />
            </SelectTrigger>
            <SelectContent>
                {kinds.map(([kind, label]) => (
                    <SelectGroup key={kind}>
                        <SelectLabel>{label}</SelectLabel>
                        {services
                            .filter((service) => service.kind === kind)
                            .map((service) => (
                                <SelectItem
                                    key={service.key}
                                    value={service.key}
                                >
                                    {service.name}
                                </SelectItem>
                            ))}
                    </SelectGroup>
                ))}
            </SelectContent>
        </Select>
    );
}

/** The mail server and its port, filled in for a service Teme knows. */
function ServerAndPort({
    draft,
    errors,
    known,
    onChange,
}: {
    draft: EmailDraft;
    errors: Record<string, string>;
    known: boolean;
    onChange: (changes: Partial<EmailDraft>) => void;
}) {
    return (
        <>
            <Field
                htmlFor="email-host"
                label={__('Mail server')}
                help={
                    known
                        ? undefined
                        : __('Your service calls it the SMTP server or host.')
                }
                error={errors['values.host']}
            >
                <Input
                    id="email-host"
                    value={draft.host}
                    placeholder={__('smtp.example.com')}
                    autoComplete="off"
                    spellCheck={false}
                    onChange={(event) => onChange({ host: event.target.value })}
                />
            </Field>
            <Field
                htmlFor="email-port"
                label={__('Port')}
                help={
                    known
                        ? __(
                              'Filled in for you. Change them only if your service says so.',
                          )
                        : __(
                              'Usually 587 or 465. The connection is always encrypted.',
                          )
                }
                error={errors['values.port']}
            >
                <Input
                    id="email-port"
                    value={draft.port}
                    inputMode="numeric"
                    autoComplete="off"
                    className="w-28"
                    onChange={(event) => onChange({ port: event.target.value })}
                />
            </Field>
        </>
    );
}

/**
 * How the site sends email, who it comes from, and a test of both. Choosing
 * a service fills in its server and port, and asks for what it calls the two
 * things it gives. The password kept is never shown: a new one is typed over
 * it, and must be for another server.
 */
export function EmailFields({
    page,
    errors: refused,
}: {
    page: EmailSettingsPage;
    errors: Record<string, string>;
}) {
    const [draft, setDraft] = useState<EmailDraft>({
        ...page.values,
        port: String(page.values.port),
        password: '',
    });
    const [replacing, setReplacing] = useState(false);
    const [open, setOpen] = useState(false);
    // What a test found missing, until the field it names is changed.
    const [missing, setMissing] = useState<Record<string, string>>({});
    const errors = { ...refused, ...missing };
    const service = page.services.find(({ key }) => key === draft.service);
    const known = service !== undefined && service.kind !== 'other';
    const kept = page.held && !replacing && draft.host === page.values.host;
    const change = (changes: Partial<EmailDraft>) => {
        setDraft({ ...draft, ...changes });
        setMissing(
            Object.fromEntries(
                Object.entries(missing).filter(
                    ([field]) => !(field.replace(/^\w+\./, '') in changes),
                ),
            ),
        );
    };
    const choose = (key: string) => {
        const chosen = page.services.find((each) => each.key === key);

        setOpen(false);
        setReplacing(false);
        change({
            service: key,
            host: chosen?.host ?? '',
            port: String(chosen?.port ?? 587),
            username: chosen?.username ?? '',
            password: '',
        });
    };
    const domain = draft.from_address.split('@')[1] ?? '';
    const place = `hello@${page.domain}`;

    return (
        <>
            {/* Sent whatever the page shows of them: the server and port are folded away for a service Teme knows. */}
            <input type="hidden" name="values[service]" value={draft.service} />
            <input type="hidden" name="values[host]" value={draft.host} />
            <input type="hidden" name="values[port]" value={draft.port} />

            <SettingsPanel title={__('How it is sent')}>
                <Field
                    htmlFor="email-service"
                    label={__('Your email service')}
                    help={
                        service?.kind === 'mailbox'
                            ? __(
                                  'Fine for a small site. A mailbox limits how many emails it sends in an hour; for a busy site, use a service made for sending from a website.',
                              )
                            : __(
                                  'The company that delivers the email. Not in the list? Choose Another service.',
                              )
                    }
                    error={errors['values.service']}
                >
                    <ServiceChoice
                        id="email-service"
                        services={page.services}
                        value={draft.service}
                        onChoose={choose}
                    />
                </Field>
                {service !== undefined && (
                    <>
                        {!known && (
                            <ServerAndPort
                                draft={draft}
                                errors={errors}
                                known={false}
                                onChange={change}
                            />
                        )}
                        <Field
                            htmlFor="email-username"
                            label={service.usernameLabel}
                            help={
                                known
                                    ? __(
                                          'From your :service account, under SMTP.',
                                          { service: service.name },
                                      )
                                    : undefined
                            }
                            error={errors['values.username']}
                        >
                            <Input
                                id="email-username"
                                name="values[username]"
                                value={draft.username}
                                autoComplete="off"
                                spellCheck={false}
                                onChange={(event) =>
                                    change({ username: event.target.value })
                                }
                            />
                        </Field>
                        {kept ? (
                            <div className="grid gap-1">
                                <p className="text-small text-ink-2 font-medium">
                                    {service.passwordLabel}
                                </p>
                                <div className="flex flex-wrap items-center gap-2">
                                    <StatusPill tone="ok">
                                        {__('Saved')}
                                    </StatusPill>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        data-test="email-replace"
                                        onClick={() => setReplacing(true)}
                                    >
                                        {__('Replace')}
                                    </Button>
                                </div>
                                <p className="text-caption text-ink-3">
                                    {__(
                                        'Kept encrypted, and never shown again.',
                                    )}
                                </p>
                            </div>
                        ) : (
                            <Field
                                htmlFor="email-password"
                                label={service.passwordLabel}
                                help={__(
                                    'Kept encrypted, and never shown again.',
                                )}
                                error={errors['secrets.password']}
                            >
                                <Input
                                    id="email-password"
                                    name="secrets[password]"
                                    type="password"
                                    value={draft.password}
                                    autoFocus={replacing}
                                    autoComplete="new-password"
                                    onChange={(event) =>
                                        change({ password: event.target.value })
                                    }
                                />
                            </Field>
                        )}
                        {known && (
                            <Collapsible
                                open={
                                    open ||
                                    errors['values.host'] !== undefined ||
                                    errors['values.port'] !== undefined
                                }
                                onOpenChange={setOpen}
                            >
                                <CollapsibleTrigger
                                    data-test="email-server"
                                    className="text-small text-accent-ink group focus-visible:outline-ring flex cursor-pointer items-center gap-1 rounded-md font-medium outline-none hover:underline focus-visible:outline-2 focus-visible:outline-offset-2"
                                >
                                    {__('Server and port')}
                                    <ChevronDown
                                        aria-hidden="true"
                                        className="size-4 transition-transform group-data-[state=open]:rotate-180"
                                    />
                                </CollapsibleTrigger>
                                <CollapsibleContent className="grid gap-5 pt-4">
                                    <ServerAndPort
                                        draft={draft}
                                        errors={errors}
                                        known
                                        onChange={change}
                                    />
                                </CollapsibleContent>
                            </Collapsible>
                        )}
                    </>
                )}
            </SettingsPanel>

            <SettingsPanel
                title={__('Who it comes from')}
                description={__('What people see in their inbox.')}
            >
                <Field
                    htmlFor="email-from-name"
                    label={__('Name')}
                    help={__('Your site’s name, unless you change it.')}
                    error={errors['values.from_name']}
                >
                    <Input
                        id="email-from-name"
                        name="values[from_name]"
                        value={draft.from_name}
                        placeholder={page.siteName}
                        autoComplete="off"
                        onChange={(event) =>
                            change({ from_name: event.target.value })
                        }
                    />
                </Field>
                <Field
                    htmlFor="email-from-address"
                    label={__('Email address')}
                    help={
                        isOwn(draft.from_address, page.domain)
                            ? __(
                                  'An address of your own site, such as :address. Your email service asks you to confirm the domain once.',
                                  { address: place },
                              )
                            : __(
                                  'This isn’t an address of :site. Your service must have confirmed :domain as yours, or it refuses the email.',
                                  { site: page.domain, domain },
                              )
                    }
                    error={errors['values.from_address']}
                >
                    <Input
                        id="email-from-address"
                        name="values[from_address]"
                        type="email"
                        value={draft.from_address}
                        placeholder={place}
                        autoComplete="off"
                        spellCheck={false}
                        onChange={(event) =>
                            change({ from_address: event.target.value })
                        }
                    />
                </Field>
                <Inbox
                    name={
                        draft.from_name.trim() === ''
                            ? page.siteName
                            : draft.from_name
                    }
                    address={
                        draft.from_address.trim() === ''
                            ? place
                            : draft.from_address
                    }
                />
            </SettingsPanel>

            <EmailTest me={page.me} draft={draft} onMissing={setMissing} />
        </>
    );
}

/** One thing the server's own settings say. */
function ReadOnly({
    id,
    label,
    value,
}: {
    id: string;
    label: string;
    value: string;
}) {
    return (
        <Field htmlFor={id} label={label}>
            <Input id={id} value={value} readOnly />
        </Field>
    );
}

/** What the server's own settings say, to read alone; the test still works. */
export function ServerFields({
    page,
    server,
}: {
    page: EmailSettingsPage;
    server: NonNullable<EmailSettingsPage['server']>;
}) {
    return (
        <>
            <SettingsPanel as="section" title={__('How it is sent')}>
                <Notice tone="info" data-test="email-by-server">
                    {__(
                        'Your server’s own settings (MAIL_…) come first. To set the email here instead, take them out there.',
                    )}
                </Notice>
                {server.host === '' ? (
                    <ReadOnly
                        id="email-mailer"
                        label={__('Sent by')}
                        value={server.mailer}
                    />
                ) : (
                    <>
                        <ReadOnly
                            id="email-host"
                            label={__('Mail server')}
                            value={server.host}
                        />
                        <ReadOnly
                            id="email-port"
                            label={__('Port')}
                            value={server.port}
                        />
                        <ReadOnly
                            id="email-username"
                            label={__('Username')}
                            value={server.username}
                        />
                    </>
                )}
                <p className="text-small text-ink-2">
                    {__('The password is on the server, and never shown.')}
                </p>
            </SettingsPanel>
            <SettingsPanel
                as="section"
                title={__('Who it comes from')}
                description={__('What people see in their inbox.')}
            >
                <Inbox name={server.name} address={server.address} />
            </SettingsPanel>
            <EmailTest me={page.me} draft={null} />
        </>
    );
}
