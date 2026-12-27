import type { PluginWebsiteRow } from '@/components/fields/ad-websites';
import type { UndecidedScript } from '@/components/fields/code-approval';
import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { PluginAreaPage } from '@/components/patterns/plugin-area-page';
import { SettingsTransfer } from '@/components/plugins/settings-transfer';
import { useFoundField } from '@/hooks/use-found-field';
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
    waiting: Record<string, UndecidedScript[]>;
    approver: boolean;
    /** The websites the plugin's markup may load from (issue 872). */
    websites?: {
        pluginName: string;
        rows: PluginWebsiteRow[];
        unusable: Record<string, string[]>;
        named: Record<string, string[]>;
    };
};

/**
 * A plugin's settings, the last tab of its one page (issue 1758).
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
        blocks: _blocks,
        asks: _asks,
        current: _current,
        ...settings
    } = props;
    setLayoutProps({ breadcrumbs: useAreaTrail(props) });
    useFoundField(usePage().url);

    return (
        <>
            <Head title={`${__('Settings')} · ${plugin.name}`} />
            <PluginAreaPage
                plugin={plugin}
                title={__('Settings')}
                areaLabel={plugin.name}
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
                    sectionsBeside={area.navigation === 'tabs'}
                />
            </PluginAreaPage>
        </>
    );
}
