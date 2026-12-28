import { createContext, useContext, useState } from 'react';
import type { ReactNode } from 'react';
import type { PluginSpotEntry } from '@/components/plugins/spot-props';
import type { FieldDefinition } from '@/types';
import { OwnControl } from './field-layout';

/**
 * Tells the settings form a value the browser's own form events never do: a
 * repeater's items, or what a plugin's own control holds.
 */
export const HoldValue = createContext<(key: string, value: unknown) => void>(
    () => undefined,
);

/** A list's items as the form sends them: one hidden input a value. */
export function sent(name: string, value: unknown): ReactNode[] {
    if (Array.isArray(value)) {
        return value.flatMap((one, index) => sent(`${name}[${index}]`, one));
    }

    if (value !== null && typeof value === 'object') {
        return Object.entries(value).flatMap(([key, one]) =>
            sent(`${name}[${key}]`, one),
        );
    }

    const text =
        value === true
            ? '1'
            : value === false
              ? '0'
              : typeof value === 'string' || typeof value === 'number'
                ? String(value)
                : '';

    return [<input key={name} type="hidden" name={name} value={text} />];
}

/** A setting whose control the plugin draws: its value is sent with the rest of the form. */
export function OwnSetting({
    id,
    field,
    control,
    name,
    value,
    disabled,
    'aria-describedby': describedBy,
}: {
    id: string;
    field: FieldDefinition;
    control: PluginSpotEntry;
    name: string;
    value: unknown;
    disabled?: boolean;
    'aria-describedby'?: string;
}) {
    const hold = useContext(HoldValue);
    const [held, setHeld] = useState(value);

    return (
        <fieldset disabled={disabled} className="min-w-0">
            <OwnControl
                id={id}
                label={field.label}
                control={control}
                value={held}
                onChange={(next) => {
                    setHeld(next);
                    hold(field.key, next);
                }}
                aria-describedby={describedBy}
            />
            {Array.isArray(held) && held.length === 0
                ? sent(`${name}[]`, '')
                : field.type === 'urls' && Array.isArray(held)
                  ? sent(name, held.join('\n'))
                  : sent(name, held)}
        </fieldset>
    );
}
