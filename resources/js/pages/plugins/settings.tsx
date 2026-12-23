import type { PluginWebsiteRow } from '@/components/fields/ad-websites';
import { Head, setLayoutProps } from '@inertiajs/react';
import { PluginAreaPage } from '@/components/patterns/plugin-area-page';
import { SettingsTransfer } from '@/components/plugins/settings-transfer';
import { __ } from '@/lib/i18n';
import { areaPages, useAreaTrail } from '@/lib/plugin-area';
import SettingsGroup from '@/pages/settings/group';
import type { SettingsGroupPage } from '@/types';
import type { PluginAreaPageProps } from '@/types/plugin-area';

type PluginHosts = {
    plugin: string;
    settings: string[];
    agreed: string[];
    declared: string[];
};

type PluginScripts = {
    code: string;
    waiting: Record<string, { id: string; script: string }[]>;
    approver: boolean;
    /** The websites the plugin's markup may load from (issue 872). */
    websites?: {
        pluginName: string;
        rows: PluginWebsiteRow[];
        unusable: Record<string, string[]>;
    };
};

/**
 * A plugin's settings as the last tab of its area: the same form Settings
 * drew for plugin.{code}, inside the area's page chrome.
 */
export default function PluginAreaSettings(
    props: PluginAreaPageProps &
        SettingsGroupPage & {
            pluginHosts: PluginHosts | null;
            pluginScripts?: PluginScripts | null;
        },
) {
    const {
        plugin,
        area,
        tabs,
        parent: _parent,
        blocks: _blocks,
        asks: _asks,
        current: _current,
        ...settings
    } = props;
    setLayoutProps({ breadcrumbs: useAreaTrail(props) });

    return (
        <>
            <Head title={`${__('Settings')} · ${area.label}`} />
            <PluginAreaPage
                plugin={{ name: plugin.name, icon: plugin.icon }}
                title={__('Settings')}
                areaLabel={area.label}
                description={area.description || undefined}
                actions={
                    settings.pluginTransfer ? (
                        <SettingsTransfer transfer={settings.pluginTransfer} />
                    ) : undefined
                }
                navigation={area.navigation}
                pages={areaPages(plugin, tabs, null)}
            >
                <SettingsGroup
                    {...(settings as SettingsGroupPage & {
                        pluginHosts: PluginHosts | null;
                        pluginScripts?: PluginScripts | null;
                    })}
                    bare
                />
            </PluginAreaPage>
        </>
    );
}
