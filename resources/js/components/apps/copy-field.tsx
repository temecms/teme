import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { copyText } from '@/lib/clipboard';
import { __ } from '@/lib/i18n';

/** Something to paste into an app, whole, with its Copy. */
export function CopyField({
    id,
    label,
    value,
    test,
}: {
    id: string;
    label: string;
    value: string;
    test: string;
}) {
    const [copied, setCopied] = useState(false);

    return (
        <Field htmlFor={id} label={label}>
            <div className="flex items-center gap-2 max-sm:flex-col max-sm:items-stretch">
                <Input
                    id={id}
                    readOnly
                    value={value}
                    data-test={test}
                    onFocus={(event) => event.target.select()}
                />
                <Button
                    type="button"
                    variant="outline"
                    data-test={`${test}-copy`}
                    onClick={() =>
                        void copyText(value).then(
                            () => setCopied(true),
                            () =>
                                toast.error(
                                    __(
                                        'That could not be copied. Select it and copy it by hand.',
                                    ),
                                ),
                        )
                    }
                >
                    {copied ? __('Copied') : __('Copy')}
                    <span className="sr-only"> {label}</span>
                </Button>
            </div>
        </Field>
    );
}
