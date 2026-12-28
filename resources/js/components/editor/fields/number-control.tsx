import type { FieldControlProps } from '@/components/editor/fields/field-control';
import { Input } from '@/components/ui/input';
import { useTypedNumber } from '@/hooks/use-typed-number';

/**
 * A number. It keeps what is typed as text, and gives a number for a whole
 * one when `step` is 1, any number otherwise, and null for anything else.
 */
export function NumberControl({
    value,
    onChange,
    id,
    describedBy,
    invalid,
    min,
    step,
    placeholder,
    disabled,
}: FieldControlProps & {
    min?: number;
    step?: number;
    placeholder?: string;
    disabled?: boolean;
}) {
    const [text, typed] = useTypedNumber(value, step === 1);

    return (
        <Input
            id={id}
            type="number"
            min={min}
            step={step}
            inputMode="numeric"
            placeholder={placeholder}
            aria-describedby={describedBy}
            aria-invalid={invalid || undefined}
            disabled={disabled}
            value={text}
            onChange={(event) => onChange(typed(event.target.value))}
        />
    );
}
