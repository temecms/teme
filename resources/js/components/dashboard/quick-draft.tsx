import { Form } from '@/components/form';
import QuickDraftController from '@/actions/App/Http/Admin/Dashboard/QuickDraftController';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/i18n';

/**
 * Quick draft (I-240): one line, saved as a draft with that title without
 * opening the editor. HomePanel wraps it in the panel frame.
 */
export function QuickDraft() {
    return (
        <Form
            {...QuickDraftController.form()}
            options={{ preserveScroll: true }}
            resetOnSuccess
            className="flex items-start gap-2"
        >
            {({ processing, errors }) => (
                <>
                    <Field
                        htmlFor="quick-draft-title"
                        label={__('An idea to write later')}
                        error={errors.title}
                        className="min-w-0 flex-1"
                    >
                        <Input
                            id="quick-draft-title"
                            name="title"
                            autoComplete="off"
                            maxLength={200}
                        />
                    </Field>
                    <Button
                        variant="neutral"
                        disabled={processing}
                        className="mt-6"
                    >
                        {__('Save')}
                    </Button>
                </>
            )}
        </Form>
    );
}
