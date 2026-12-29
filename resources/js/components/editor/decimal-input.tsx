import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { useTypedNumber } from '@/hooks/use-typed-number';

/**
 * A box for any number a plugin's or theme's field takes, decimals too. It
 * keeps what is typed as typed (issue 1672) and gives the number it stands
 * for, or null.
 */
export function DecimalInput({
    value,
    onChange,
    // The server takes any number between the two; a whole step would call 1.05 wrong.
    step = 'any',
    ...props
}: Omit<ComponentProps<typeof Input>, 'type' | 'value' | 'onChange'> & {
    value: unknown;
    onChange: (value: number | null) => void;
}) {
    const [text, typed] = useTypedNumber(value);

    return (
        <Input
            {...props}
            type="number"
            step={step}
            inputMode="decimal"
            value={text}
            onChange={(event) => onChange(typed(event.target.value))}
        />
    );
}
