import { useContext } from 'react';
import { PluginFieldControl } from '@/components/editor/search-social/plugin-tab';
import { PluginSpot } from '@/components/plugins/plugin-spot';
import type { FieldPartProps } from '@/components/plugins/spot-props';
import { __ } from '@/lib/i18n';
import type { PluginSearchField } from '@/types/editor';
import { FieldSpots } from './field-spots';

/**
 * The control of one of a plugin's own fields: the plugin's own drawing where
 * it gives one (issue 1362), else core's control for the field's type. The
 * label, the help and the saving are core's either way.
 */
export function OwnFieldControl({
    code,
    plugin,
    ...control
}: {
    code: string;
    plugin: string;
    id: string;
    hint: string | undefined;
    field: PluginSearchField;
    value: unknown;
    onChange: (next: unknown) => void;
}) {
    const { spots, editor } = useContext(FieldSpots);
    const spot = spots.find(
        (each) => each.code === code && each.field === control.field.key,
    );

    if (spot === undefined) {
        return <PluginFieldControl {...control} />;
    }

    return (
        <PluginSpot<FieldPartProps>
            spot={spot}
            itemId={editor?.item.id}
            failure={__(
                ':plugin couldn’t show :field. What is saved in it is kept.',
                { plugin, field: control.field.label },
            )}
            given={{
                id: control.id,
                describedBy: control.hint,
                value: control.value ?? null,
                onChange: control.onChange,
                editor,
            }}
        />
    );
}
