import { Link } from '@inertiajs/react';
import { Form } from '@/components/form';
import { useState } from 'react';
import BringSiteController from '@/actions/App/Http/Admin/Auth/BringSiteController';
import { AuthLink, AuthPage } from '@/components/patterns/auth-page';
import { Notice } from '@/components/ui/notice';
import { Button } from '@/components/ui/button';
import { RadioGroup, RadioGroupCard } from '@/components/ui/radio-group';
import { StepBar } from '@/components/ui/step-bar';
import { __ } from '@/lib/i18n';
import { show } from '@/routes/first-run/bring';
import { formatDateTime } from '@/lib/dates';

type Backup = {
    id: string;
    made_at: string;
    problems: string[];
    content: number;
    files: number;
    bytes: number;
    people: number;
    theme: string | null;
    plugins: string[];
    missing: string[];
    saved_keys: boolean;
};

export default function CheckBackup({
    backups,
    promotion = false,
    chosen = 'copy',
}: {
    backups: Backup[];
    promotion?: boolean;
    chosen?: 'copy' | 'real';
}) {
    const [selected, setSelected] = useState(backups[0].id);
    const backup = backups.find(({ id }) => id === selected) ?? backups[0];
    const size = new Intl.NumberFormat(undefined, {
        maximumFractionDigits: 1,
    }).format(backup.bytes / 1024 / 1024);

    return (
        <AuthPage
            brand="teme"
            title={__('Is this the one?')}
            lead={__('Nothing has been brought here yet.')}
        >
            <StepBar
                steps={[__('Find it'), __('Check it'), __('Bring it')]}
                current={1}
                aria-label={__('Bring a site steps')}
                className="grid grid-cols-3"
            />
            <fieldset className="grid gap-2">
                <legend className="text-small text-ink mb-2 font-medium">
                    {__('Backup')}
                </legend>
                <RadioGroup
                    value={selected}
                    onValueChange={setSelected}
                    className="gap-2"
                >
                    {backups.map(({ id, made_at }) => (
                        <RadioGroupCard
                            key={id}
                            id={'backup-' + id}
                            value={id}
                            label={formatDateTime(made_at)}
                        />
                    ))}
                </RadioGroup>
            </fieldset>
            <div className="grid gap-2">
                <h2 className="text-body text-ink font-medium">
                    {__('What it holds')}
                </h2>
                <dl className="text-small text-ink-2 grid grid-cols-2 gap-2">
                    <dt>{__('Content')}</dt>
                    <dd>{backup.content}</dd>
                    <dt>{__('Pictures and files')}</dt>
                    <dd>
                        {__(':count (:size MB)', { count: backup.files, size })}
                    </dd>
                    <dt>{__('People')}</dt>
                    <dd>{backup.people}</dd>
                    <dt>{__('Theme')}</dt>
                    <dd>{backup.theme ?? __('None named')}</dd>
                    <dt>{__('Plugins')}</dt>
                    <dd>{backup.plugins.join(', ') || __('None listed')}</dd>
                    <dt>{__('Saved keys')}</dt>
                    <dd>{backup.saved_keys ? __('Included') : __('None')}</dd>
                </dl>
            </div>
            {backup.problems.map((problem) => (
                <Notice key={problem} tone="danger">
                    {__(problem)}
                </Notice>
            ))}
            {backup.missing.length > 0 && (
                <Notice tone="warn">
                    {__(
                        'Teme can’t fetch these by itself: :plugins. Everything else comes across. Add them from Plugins afterwards; their settings will be waiting.',
                        { plugins: backup.missing.join(', ') },
                    )}
                </Notice>
            )}
            <Form {...BringSiteController.start.form()} className="grid gap-5">
                {({ errors, processing }) => (
                    <>
                        <input type="hidden" name="backup" value={backup.id} />
                        {promotion ? (
                            <input
                                type="hidden"
                                name="site_role"
                                value="real"
                            />
                        ) : (
                            <fieldset className="grid gap-2">
                                <legend className="text-small text-ink mb-2 font-medium">
                                    {__('What will this new site be?')}
                                </legend>
                                <RadioGroup
                                    name="site_role"
                                    defaultValue={chosen}
                                    className="gap-2"
                                >
                                    <RadioGroupCard
                                        id="site-copy"
                                        value="copy"
                                        label={__('A copy, to check first')}
                                        description={__(
                                            'It sends no email, publishes nothing on a schedule and stays out of search engines. The old site stays the real one.',
                                        )}
                                    />
                                    <RadioGroupCard
                                        id="site-real"
                                        value="real"
                                        label={__('The real site, from now on')}
                                        description={__(
                                            'It takes over the backups and the schedule. Stop writing on the old site first.',
                                        )}
                                    />
                                </RadioGroup>
                            </fieldset>
                        )}
                        {errors.backup && (
                            <Notice tone="warn">{errors.backup}</Notice>
                        )}
                        <Button
                            type="submit"
                            variant="primary"
                            loading={processing}
                            disabled={backup.problems.length > 0}
                            data-test="bring-this-site"
                        >
                            {promotion
                                ? __('Bring the newest backup')
                                : __('Bring this site here')}
                        </Button>
                    </>
                )}
            </Form>
            <AuthLink asChild>
                <Link href={show({ query: { change: 1 } })}>
                    {__('Change the storage details')}
                </Link>
            </AuthLink>
        </AuthPage>
    );
}
