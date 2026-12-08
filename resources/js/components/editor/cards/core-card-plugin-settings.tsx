import { PluginMark } from '@/components/ui/plugin-mark';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import type { PluginCardAttribute } from '@/types/editor';
import { useId } from 'react';
import { CardField, TextSetting } from './card-frame';
import { useCardEnvironment } from './card-environment';
import type { CardSettingsProps } from './card-environment';

type Values = Record<string, Record<string, unknown>>;

/** The plugins' values on a card, as its `plugins` attribute holds them. */
function valuesOf(attrs: Record<string, unknown>): Values {
    const plugins = attrs.plugins;

    return plugins !== null &&
        typeof plugins === 'object' &&
        !Array.isArray(plugins)
        ? (plugins as Values)
        : {};
}

/**
 * The settings enabled plugins add to a core card (contributes.cardAttributes),
 * each plugin's under its own name. A value is kept in the card's `plugins`
 * attribute by the plugin's code; an empty one is taken out, so a card carries
 * only what was chosen.
 */
export function CardPluginSettings({
    card,
    attrs,
    update,
}: CardSettingsProps & { card: string }) {
    const { manifest } = useCardEnvironment();
    const id = useId();
    const settings = (manifest.cardAttributes ?? []).filter(
        (setting) => setting.card === card,
    );

    if (settings.length === 0) {
        return null;
    }

    const plugins = valuesOf(attrs);
    const groups = [...new Set(settings.map((setting) => setting.code))];

    const set = (code: string, key: string, value: unknown) => {
        const own = { ...plugins[code] };

        if (value === null || value === '') {
            delete own[key];
        } else {
            own[key] = value;
        }

        const next = { ...plugins, [code]: own };

        if (Object.keys(own).length === 0) {
            delete next[code];
        }

        update({ plugins: Object.keys(next).length === 0 ? null : next });
    };

    return (
        <>
            {groups.map((code) => {
                const own = settings.filter((setting) => setting.code === code);

                return (
                    <div
                        key={code}
                        className="border-line grid gap-3 border-t pt-3"
                        role="group"
                        aria-labelledby={`${id}-${code}`}
                        data-test="plugin-card-settings"
                    >
                        <span id={`${id}-${code}`}>
                            <PluginMark name={own[0].plugin} />
                        </span>
                        {own.map((setting) => (
                            <PluginCardSetting
                                key={setting.key}
                                setting={setting}
                                value={plugins[code]?.[setting.key]}
                                onChange={(value) =>
                                    set(code, setting.key, value)
                                }
                            />
                        ))}
                    </div>
                );
            })}
        </>
    );
}

function PluginCardSetting({
    setting,
    value,
    onChange,
}: {
    setting: PluginCardAttribute;
    value: unknown;
    onChange: (value: unknown) => void;
}) {
    const id = useId();

    if (setting.type === 'boolean') {
        return (
            <div className="flex items-center gap-2">
                <Switch
                    id={id}
                    checked={(value ?? setting.default) === true}
                    onCheckedChange={(checked) => onChange(checked)}
                />
                <Label htmlFor={id}>{setting.label}</Label>
            </div>
        );
    }

    if (setting.type === 'select') {
        return (
            <CardField label={setting.label}>
                {(props) => (
                    <SelectField
                        {...props}
                        value={
                            typeof value === 'string'
                                ? value
                                : typeof setting.default === 'string'
                                  ? setting.default
                                  : ''
                        }
                        emptyLabel="—"
                        onValueChange={(next) => onChange(next)}
                        options={setting.options}
                        className="h-8.5 w-full max-w-40"
                    />
                )}
            </CardField>
        );
    }

    return (
        <TextSetting
            label={setting.label}
            value={value ?? setting.default}
            onChange={(next) => onChange(next)}
        />
    );
}
