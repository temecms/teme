import { Link } from '@inertiajs/react';
import { Form } from '@/components/form';
import { useState } from 'react';
import PromoteSiteController from '@/actions/App/Http/Admin/Tools/Backups/PromoteSiteController';
import PasswordInput from '@/components/password-input';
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
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';
import { show as bringNewest } from '@/routes/site-promotion';

/**
 * The banner on a copy brought from a backup (issue 1251). Someone who
 * manages backups can use the copy as the real site as it is, or bring the
 * old site's newest backup over it.
 */
export function SiteCopyBanner({ canPromote }: { canPromote: boolean }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Notice
                tone="warn"
                data-test="site-copy-banner"
                action={
                    canPromote ? (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                onClick={() => setOpen(true)}
                                data-test="use-this-copy"
                            >
                                {__('Use this copy as the real site')}
                            </Button>
                            <Button size="sm" variant="neutral" asChild>
                                <Link href={bringNewest()}>
                                    {__('Bring the newest backup')}
                                </Link>
                            </Button>
                        </div>
                    ) : undefined
                }
            >
                {__(
                    'This site is a copy. It sends no email, publishes nothing on a schedule and stays out of search engines.',
                )}
            </Notice>
            {canPromote && <UseCopyDialog open={open} onOpenChange={setOpen} />}
        </>
    );
}

function UseCopyDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <ResponsiveDialogContent
                size="sm"
                phone="foot"
                data-test="use-copy-dialog"
            >
                <DialogHeader>
                    <DialogTitle>
                        {__('Use this copy as the real site?')}
                    </DialogTitle>
                    <DialogDescription>
                        {__(
                            'This site starts sending email, publishes on schedule and lets search engines in. Nothing on it changes.',
                        )}
                    </DialogDescription>
                </DialogHeader>
                <ul className="text-body text-ink-2 grid list-disc gap-1 ps-5">
                    <li>
                        {__(
                            'Use it when nothing was written on the old site since this copy was brought.',
                        )}
                    </li>
                    <li>
                        {__(
                            'Then set backups up in Tools › Backups, in a folder of its own.',
                        )}
                    </li>
                </ul>
                <Form
                    {...PromoteSiteController.useCopy.form()}
                    noValidate
                    className="grid gap-5"
                    resetOnError={['current_password']}
                    onSuccess={() => onOpenChange(false)}
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                htmlFor="use-copy-password"
                                label={__('Your password')}
                                error={errors.current_password}
                            >
                                <PasswordInput
                                    id="use-copy-password"
                                    name="current_password"
                                    autoComplete="current-password"
                                />
                            </Field>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {__('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="submit"
                                    loading={processing}
                                    data-test="use-copy-confirm"
                                >
                                    {__('Use it as the real site')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </ResponsiveDialogContent>
        </Dialog>
    );
}
