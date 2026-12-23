import { Label } from '@/components/ui/label';
import { RailSection } from '@/components/editor/rail/rail-section';
import {
    pluginFieldId,
    tabValues,
} from '@/components/editor/search-social/plugin-tab';
import { OwnFieldControl } from '@/components/editor/spots/own-field-control';
import type { PluginSearchTab } from '@/types/editor';

type Values = Record<string, unknown>;

/**
 * A plugin's own fields in the editor's side panel
 * (docs/guides/developers/plugins/seo.md): a rail section under the
 * plugin's name and mark, its line, then each field over its control. It
 * starts closed, so a plugin never crowds the panel. Drawn by core from the
 * manifest; its values are saved with the item's revision.
 */
export function PluginSideSection({
    tab,
    value,
    onChange,
}: {
    tab: PluginSearchTab;
    value: unknown;
    onChange: (next: Values) => void;
}) {
    const values = tabValues(value);
    const set = (key: string, next: unknown) => {
        const changed: Values = { ...values, [key]: next };

        if (
            next === null ||
            next === '' ||
            next === false ||
            (Array.isArray(next) && next.length === 0)
        ) {
            delete changed[key];
        }

        onChange(changed);
    };

    return (
        <RailSection
            title={tab.label}
            plugin={tab.plugin}
            triggerId={`editor-side-${tab.key}`}
            testId={`side-section-${tab.code}`}
            defaultOpen={false}
        >
            <div className="grid gap-4 px-3 pt-1 pb-4">
                {tab.description !== '' && (
                    <p className="text-ink-2 text-caption">{tab.description}</p>
                )}
                {tab.fields.map((field) => {
                    const id = pluginFieldId(tab.key, field.key);
                    const hint =
                        field.description !== '' ? `${id}-hint` : undefined;

                    return (
                        <div key={field.key} className="grid gap-2">
                            {field.type !== 'boolean' && (
                                <Label htmlFor={id}>{field.label}</Label>
                            )}
                            <OwnFieldControl
                                code={tab.code}
                                plugin={tab.plugin}
                                id={id}
                                hint={hint}
                                field={field}
                                value={values[field.key]}
                                onChange={(next) => set(field.key, next)}
                            />
                            {hint !== undefined && (
                                <p
                                    id={hint}
                                    className="text-ink-2 text-caption"
                                >
                                    {field.description}
                                </p>
                            )}
                        </div>
                    );
                })}
            </div>
        </RailSection>
    );
}
