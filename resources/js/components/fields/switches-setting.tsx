import { useState } from 'react';
import { Switch } from '@/components/ui/switch';
import type { SettingChoice } from '@/types';

type Props = {
    id: string;
    name: string;
    choices: SettingChoice[];
    /** The values stored as switched off. */
    value: unknown;
    disabled?: boolean;
};

/**
 * A switches setting (issue 585): one switch a choice, as the plugin gave
 * them when the page opened, each with its quiet note. A choice that can't
 * be changed here shows switched off and greyed, with the reason under it.
 * The form sends the values switched off, keeping those of choices not
 * shown or not changeable as they were stored.
 */
export function SwitchesSetting({ id, name, choices, value, disabled }: Props) {
    const stored = Array.isArray(value)
        ? value.filter((one): one is string => typeof one === 'string')
        : [];
    const [off, setOff] = useState<string[]>(stored);
    const changeable = new Set(
        choices
            .filter((choice) => choice.unavailable === null)
            .map((choice) => choice.value),
    );
    // Kept as stored: a choice the plugin didn't give now, or can't be changed here.
    const kept = stored.filter((one) => !changeable.has(one));
    const sent = [
        ...kept,
        ...off.filter((one) => changeable.has(one) && !kept.includes(one)),
    ];

    return (
        <div
            id={id}
            role="group"
            aria-labelledby={`${id}-label`}
            aria-describedby={`${id}-hint ${id}-error`}
            className="grid gap-3"
        >
            {/* Sent when every switch is on, so turning them all on saves. */}
            <input
                type="hidden"
                name={`${name}[]`}
                value=""
                disabled={disabled}
            />
            {sent.map((one) => (
                <input
                    key={one}
                    type="hidden"
                    name={`${name}[]`}
                    value={one}
                    disabled={disabled}
                />
            ))}
            {choices.map((choice, index) => {
                const control = `${id}-${index}`;
                const unavailable = choice.unavailable !== null;

                return (
                    <div key={choice.value} className="grid gap-0.5">
                        <div className="flex items-center gap-2">
                            <Switch
                                id={control}
                                checked={
                                    !unavailable && !off.includes(choice.value)
                                }
                                onCheckedChange={(on) =>
                                    setOff((current) =>
                                        on
                                            ? current.filter(
                                                  (one) => one !== choice.value,
                                              )
                                            : [...current, choice.value],
                                    )
                                }
                                disabled={disabled || unavailable}
                                aria-describedby={
                                    unavailable ? `${control}-why` : undefined
                                }
                            />
                            <label
                                htmlFor={control}
                                className={
                                    unavailable
                                        ? 'text-body text-ink-3'
                                        : 'text-body text-ink peer-disabled:text-ink-3'
                                }
                            >
                                {choice.label}
                            </label>
                            {choice.note !== null && (
                                <span className="text-caption text-ink-3 tabular-nums">
                                    {choice.note}
                                </span>
                            )}
                        </div>
                        {unavailable && (
                            <p
                                id={`${control}-why`}
                                className="text-caption text-ink-3 ps-12"
                            >
                                {choice.unavailable}
                            </p>
                        )}
                    </div>
                );
            })}
        </div>
    );
}
