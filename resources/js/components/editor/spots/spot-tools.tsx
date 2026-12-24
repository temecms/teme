import { PANEL_ICONS } from '@/components/editor/plugin-panels/plugin-panel';
import type { EditorTool } from '@/components/editor/tools/editor-tools';
import { PluginSpot } from '@/components/plugins/plugin-spot';
import type {
    EditorPartProps,
    PluginEditor,
    PluginSpotEntry,
} from '@/components/plugins/spot-props';
import { Plug } from 'lucide-react';
import { __ } from '@/lib/i18n';

/**
 * The panes plugins draw themselves (issue 1362), as tools in the editor's
 * bar beside core's: each marked as its plugin's, listed in Tools, pinnable,
 * and drawn in the rail.
 */
export function spotTools(
    spots: PluginSpotEntry[],
    editor: PluginEditor,
): EditorTool[] {
    return spots.map((spot) => ({
        id: `spot:${spot.code}:${spot.id}`,
        owner: spot.plugin,
        label: spot.label,
        icon: PANEL_ICONS[spot.icon] ?? Plug,
        size: 'pane',
        available: true,
        render: () => (
            <div className="p-4" data-test="plugin-pane">
                <PluginSpot<EditorPartProps>
                    spot={spot}
                    itemId={editor.item.id}
                    given={{ editor }}
                    failure={__(
                        ':plugin couldn’t show its pane. The rest of the editor is fine.',
                        { plugin: spot.plugin },
                    )}
                />
            </div>
        ),
    }));
}
