import { useId } from 'react';
import { PluginFieldControl } from '@/components/editor/search-social/plugin-tab';
import InputError from '@/components/input-error';
import { NavMark } from '@/components/nav-mark';
import { Label } from '@/components/ui/label';
import { usePluginScreens } from '@/lib/plugin-places';
import type { QuickEditGroup } from '@/types/content';

type Values = Record<string, unknown>;

/** The values that differ from the item's own, as a save sends them: null for one taken out. */
export function changedValues(
    groups: QuickEditGroup[],
    before: Record<string, Values>,
    now: Record<string, Values>,
): Record<string, Values> {
    const changed: Record<string, Values> = {};

    for (const { key, fields } of groups) {
        for (const field of fields) {
            const value = plain(now[key]?.[field.key]);

            if (value !== plain(before[key]?.[field.key])) {
                changed[key] = { ...changed[key], [field.key]: value };
            }
        }
    }

    return changed;
}

/** Nothing written, and an empty tick, are no value. */
function plain(value: unknown): unknown {
    return value === undefined || value === '' || value === false
        ? null
        : value;
}

/**
 * A plugin's own fields in Quick edit (issue 1841), below Teme's and under
 * the plugin's name and picture, saved with the rest by the same button.
 */
export function PluginQuickFields({
    group,
    item,
    values,
    errors,
    onChange,
}: {
    group: QuickEditGroup;
    /** The item's ID, to keep the fields' IDs apart. */
    item: string;
    values: Values;
    errors: Partial<Record<string, string>>;
    onChange: (values: Values) => void;
}) {
    const heading = useId();
    // Its picture is only for someone who may open the plugin.
    const screen = usePluginScreens().find(
        (each) => each.key === `plugin.${group.code}`,
    );

    return (
        <section
            aria-labelledby={heading}
            data-test={`quick-edit-${group.code}`}
            className="grid gap-4 pt-2"
        >
            <h3
                id={heading}
                className="text-caption text-ink-3 flex items-center gap-2 font-semibold uppercase"
            >
                <NavMark
                    icon={screen?.icon ?? 'puzzle'}
                    picture={screen?.picture}
                    className="size-4.5"
                />
                {group.plugin}
            </h3>
            {group.fields.map((field) => {
                const id = `quick-${item}-${group.key}-${field.key}`;
                const problem = errors[`fields.${group.key}.${field.key}`];
                const described = [
                    field.description === '' ? null : `${id}-hint`,
                    problem === undefined ? null : `${id}-error`,
                ]
                    .filter((each) => each !== null)
                    .join(' ');

                return (
                    <div key={field.key} className="grid gap-2">
                        {field.type !== 'boolean' && (
                            <Label htmlFor={id}>{field.label}</Label>
                        )}
                        <PluginFieldControl
                            id={id}
                            hint={described === '' ? undefined : described}
                            field={field}
                            value={values[field.key]}
                            onChange={(next) =>
                                onChange({ ...values, [field.key]: next })
                            }
                        />
                        {field.description !== '' && (
                            <p
                                id={`${id}-hint`}
                                className="text-ink-2 text-caption"
                            >
                                {field.description}
                            </p>
                        )}
                        <InputError id={`${id}-error`} message={problem} />
                    </div>
                );
            })}
        </section>
    );
}
