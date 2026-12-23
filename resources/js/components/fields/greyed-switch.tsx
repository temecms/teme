import { useLayoutEffect, useRef, useState } from 'react';
import { SettingsField } from '@/components/fields/settings-field';
import { Greyed } from '@/components/plugins/area/settings-parts';
import type { FieldDefinition } from '@/types';

/**
 * A switch another setting of its page makes useless for now: greyed in
 * place while that one is on (`enabledWhen`), saying why. It keeps what was
 * chosen, saved or not: a switched-off control sends nothing, so what it
 * showed is sent for it, and greying it alone is never a change to save.
 */
export function GreyedSwitch({
    field,
    value,
    error,
    greyed,
    reason,
}: {
    field: FieldDefinition;
    value: unknown;
    error?: string;
    greyed: boolean;
    /** Said under the name while greyed; none where a line above says it for several. */
    reason?: string;
}) {
    const box = useRef<HTMLDivElement>(null);
    const [on, setOn] = useState(value === true);
    const name = `values[${field.key}]`;

    useLayoutEffect(() => {
        if (greyed) {
            setOn(
                box.current
                    ?.querySelector('[role="switch"]')
                    ?.getAttribute('aria-checked') === 'true',
            );
        }
    }, [greyed]);

    return (
        <div ref={box} className="contents">
            <Greyed greyed={greyed}>
                <SettingsField
                    field={field}
                    value={value}
                    error={error}
                    reason={greyed ? reason : undefined}
                />
            </Greyed>
            {greyed && <input type="hidden" name={name} value="0" />}
            {greyed && on && <input type="hidden" name={name} value="1" />}
        </div>
    );
}
