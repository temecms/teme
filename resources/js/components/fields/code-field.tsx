import { Textarea } from '@/components/ui/textarea';

/**
 * A code field (docs/plans/plugin-sockets-2.md, A2, A5): markup in a plain
 * monospace box, never run or drawn here. What its scripts and websites wait
 * for stands under the field and its help, in CodeApproval.
 */
export function CodeField({
    id,
    name,
    value,
    defaultValue,
    onChange,
    describedBy,
    invalid,
}: {
    id: string;
    name?: string;
    value?: string;
    defaultValue?: string;
    onChange?: (value: string) => void;
    describedBy?: string;
    invalid?: boolean;
}) {
    return (
        <Textarea
            id={id}
            name={name}
            value={value}
            defaultValue={defaultValue}
            onChange={(event) => onChange?.(event.target.value)}
            aria-describedby={describedBy}
            aria-invalid={invalid || undefined}
            spellCheck={false}
            autoCapitalize="off"
            autoCorrect="off"
            rows={6}
            className="text-small font-mono"
            data-test="code-field"
        />
    );
}
