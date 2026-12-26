import { Link } from '@inertiajs/react';
import { ChevronDown, MoreHorizontal } from 'lucide-react';
import PluginAreaController from '@/actions/App/Http/Admin/PluginAreaController';
import type { Change } from '@/components/extensions/installer';
import { PlaceItems } from '@/components/plugins/place-menu';
import { UpdateLine } from '@/components/plugins/update-line';
import type { PluginVersions } from '@/components/plugins/update-line';
import {
    ScriptSizeLine,
    UndeclaredScriptsLine,
} from '@/components/plugins/script-size-line';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { PluginIcon } from '@/components/ui/plugin-icon';
import { StatusPill } from '@/components/ui/status-pill';
import { TextButton } from '@/components/ui/text-button';
import { formatCost } from '@/lib/ai-cost';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { PluginRowPage, PluginState } from '@/types';

/** A state's tone; the word is the server's, so colour is never alone. */
const TONES: Record<PluginState, 'ok' | 'neutral' | 'warn' | 'danger'> = {
    enabled: 'ok',
    not_enabled: 'neutral',
    disabled: 'neutral',
    disabled_on_server: 'neutral',
    waiting: 'warn',
    some_parts_stopped: 'warn',
    stopped_by_teme: 'danger',
    cant_be_used: 'danger',
    code_gone: 'danger',
};

/** The reason's ink, following its state's tone. */
const REASON_INK = {
    ok: 'text-ink-2',
    neutral: 'text-ink-2',
    warn: 'text-warn-ink',
    danger: 'text-danger-ink',
} as const;

/** The one button a row offers: Turn on, Review access, Run database changes, or Turn off. */
function RowAction({
    plugin,
    onAsk,
    onDisable,
    onMigrate,
    working = false,
}: {
    plugin: PluginRowPage;
    onAsk: (plugin: PluginRowPage, opener: HTMLElement) => void;
    onDisable: (plugin: PluginRowPage) => void;
    onMigrate: (plugin: PluginRowPage) => void;
    /** A change to this plugin (enable, disable, database changes, data or forgetting it) is being sent. */
    working?: boolean;
}) {
    if (plugin.action === 'disable') {
        return (
            <Button
                type="button"
                variant="neutral"
                size="sm"
                loading={working}
                data-test="plugin-disable"
                onClick={() => onDisable(plugin)}
            >
                {__('Turn off')}
                <span className="sr-only"> {plugin.label}</span>
            </Button>
        );
    }

    if (plugin.action === 'migrate') {
        return (
            <Button
                type="button"
                variant="neutral"
                size="sm"
                loading={working}
                data-test="plugin-migrate"
                onClick={() => onMigrate(plugin)}
            >
                {__('Run database changes')}
                <span className="sr-only"> {plugin.label}</span>
            </Button>
        );
    }

    if (plugin.action === null) {
        return null;
    }

    return (
        <Button
            type="button"
            variant={plugin.action === 'review' ? 'primary' : 'neutral'}
            size="sm"
            loading={working}
            data-test="plugin-enable"
            onClick={(event) => onAsk(plugin, event.currentTarget)}
        >
            {plugin.action === 'review'
                ? __('Review access for :version', {
                      version: plugin.version,
                  })
                : __('Turn on')}
            {plugin.action === 'enable' && (
                <span className="sr-only"> {plugin.label}</span>
            )}
        </Button>
    );
}

/** The ⋯ button of a plugin's row, to give focus back to. */
const menuOf = (plugin: PluginRowPage): HTMLElement | null =>
    document.querySelector<HTMLElement>(`[data-plugin-menu="${plugin.name}"]`);

/** The ⋯ menu: Settings, What it may do, Another version… for one installed here, its place in the menu, and Uninstall…. */
function RowMenu({
    plugin,
    versions,
    onDetails,
    onChange,
    onUninstall,
    onUpdate,
    working = false,
}: {
    plugin: PluginRowPage;
    versions: PluginVersions;
    /** A change to this plugin is being sent: its menu waits. */
    working?: boolean;
    onDetails: (plugin: PluginRowPage, opener: HTMLElement | null) => void;
    onChange?: (change: Change) => void;
    onUninstall: (plugin: PluginRowPage, opener: HTMLElement | null) => void;
    onUpdate: (constraint: string) => void;
}) {
    const here = onChange !== undefined && plugin.origin === 'extensions';
    const busy = versions.active !== undefined;
    const earlier = versions.earlier;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    data-plugin-menu={plugin.name}
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    disabled={working}
                    aria-label={__('More for :name', { name: plugin.label })}
                    data-test="plugin-menu"
                >
                    <MoreHorizontal aria-hidden="true" className="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {plugin.hasSettings && (
                    <DropdownMenuItem asChild>
                        <Link
                            href={PluginAreaController.settings({
                                code: plugin.code,
                            })}
                            data-test="plugin-settings"
                        >
                            {__('Settings')}
                        </Link>
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem
                    data-test="plugin-details"
                    onSelect={() => onDetails(plugin, menuOf(plugin))}
                >
                    {__('What it may do')}
                </DropdownMenuItem>
                {here && !busy && earlier !== undefined && (
                    <DropdownMenuItem
                        data-test="plugin-menu-back"
                        onSelect={() => onUpdate(earlier.version)}
                    >
                        {__('Go back to :version', {
                            version: earlier.version,
                        })}
                    </DropdownMenuItem>
                )}
                {here && !busy && (
                    <DropdownMenuItem
                        data-test="plugin-version"
                        onSelect={() =>
                            onChange({
                                action: 'update',
                                kind: 'plugin',
                                package: plugin.name,
                                label: plugin.label,
                                version: plugin.version,
                            })
                        }
                    >
                        {__('Another version…')}
                    </DropdownMenuItem>
                )}
                {plugin.enabled && (
                    <PlaceItems code={plugin.code} forEveryone separated />
                )}
                {(here || plugin.canUninstall) && !busy && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            data-test="plugin-uninstall"
                            variant="destructive"
                            onSelect={() => onUninstall(plugin, menuOf(plugin))}
                        >
                            {__('Uninstall…')}
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * One plugin on the Plugins screen (issue 1373): a tick to choose it, its
 * icon, its name with a pill unless it simply runs, what it does, who made
 * it and its version, what is wrong, then its versions' strip, one button
 * and ⋯. The Composer package's name stays in What it may do.
 */
export function PluginRow({
    plugin,
    home,
    versions,
    selected,
    onSelect,
    onAsk,
    onDisable,
    onDetails,
    onMigrate,
    onChange,
    onUninstall,
    onUpdate,
    onRead,
    onOpen,
    uninstalled = false,
    working = false,
    onShowPlugin,
}: {
    plugin: PluginRowPage;
    /** The plugin's own page; absent for one that opens nothing (issue 1758). */
    home?: string;
    versions: PluginVersions;
    selected: boolean;
    onSelect: (selected: boolean) => void;
    onAsk: (plugin: PluginRowPage, opener: HTMLElement) => void;
    onDisable: (plugin: PluginRowPage) => void;
    onDetails: (plugin: PluginRowPage, opener: HTMLElement | null) => void;
    onMigrate: (plugin: PluginRowPage) => void;
    /** Asks for another version; only for someone who may install. */
    onChange?: (change: Change) => void;
    onUninstall: (plugin: PluginRowPage, opener: HTMLElement | null) => void;
    onUpdate: (constraint: string) => void;
    onRead: () => void;
    onOpen: (id: string) => void;
    /** Uninstalled in this visit: the row reads Uninstalled and offers nothing. */
    uninstalled?: boolean;
    /** A change to this plugin (on, off, database changes) is being sent. */
    working?: boolean;
    /** Scrolls to a dependent plugin named under the row. */
    onShowPlugin?: (label: string) => void;
}) {
    const tone = TONES[plugin.state];

    return (
        <li
            data-test={`plugin-${plugin.code === '' ? plugin.name : plugin.code}`}
            className="border-line border-b last:border-b-0"
        >
            <div className="flex flex-wrap items-start gap-x-4 gap-y-3 px-5 py-5 md:flex-nowrap">
                <span className="flex h-14 items-center">
                    <Checkbox
                        checked={selected}
                        disabled={uninstalled}
                        data-test="plugin-select"
                        aria-label={__('Select :name', { name: plugin.label })}
                        onCheckedChange={(checked) =>
                            onSelect(checked === true)
                        }
                    />
                </span>
                <PluginIcon size={56} name={plugin.label} src={plugin.icon} />
                <div className="grid min-w-0 flex-1 basis-0 gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-lead text-ink font-semibold">
                            {plugin.label}
                        </h2>
                        {(uninstalled || plugin.state !== 'enabled') && (
                            <StatusPill tone={tone} data-test="plugin-state">
                                {uninstalled
                                    ? __('Uninstalled')
                                    : tone === 'neutral' &&
                                        plugin.state !== 'disabled_on_server'
                                      ? __('Off')
                                      : plugin.badge}
                            </StatusPill>
                        )}
                    </div>
                    {plugin.description !== '' && (
                        <p className="text-body text-ink">
                            {plugin.description}
                        </p>
                    )}
                    <p className="text-small text-ink-3">
                        {plugin.author !== '' &&
                            (plugin.authorUrl !== '' ? (
                                <>
                                    {__('By')}{' '}
                                    <TextButton asChild>
                                        <a
                                            href={plugin.authorUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            data-test="plugin-author-link"
                                        >
                                            {plugin.author}
                                        </a>
                                    </TextButton>
                                </>
                            ) : (
                                __('By :author', { author: plugin.author })
                            ))}
                        {plugin.author !== '' && plugin.version !== '' && (
                            <>{' · '}</>
                        )}
                        {plugin.version !== '' &&
                            __('Version :version', {
                                version: plugin.version,
                            })}
                    </p>
                    {plugin.ai !== null && (
                        <p
                            data-test="plugin-ai"
                            className="text-small text-ink-2"
                        >
                            {plugin.ai.budgetMicrounits === null
                                ? __('AI this month: :cost', {
                                      cost: formatCost(
                                          plugin.ai.costMicrounits,
                                      ),
                                  })
                                : __('AI this month: :cost of :budget', {
                                      cost: formatCost(
                                          plugin.ai.costMicrounits,
                                      ),
                                      budget: formatCost(
                                          plugin.ai.budgetMicrounits,
                                      ),
                                  })}
                        </p>
                    )}
                    {plugin.reason !== '' && (
                        <p
                            data-test="plugin-reason"
                            className={cn('text-small', REASON_INK[tone])}
                        >
                            {plugin.reason}
                        </p>
                    )}
                    {plugin.schedules !== null && (
                        <p
                            data-test="plugin-schedules"
                            className="text-small text-warn-ink"
                        >
                            {plugin.schedules}
                        </p>
                    )}
                    <ScriptSizeLine
                        scripts={plugin.scripts}
                        testId="plugin-scripts"
                    />
                    <UndeclaredScriptsLine
                        undeclared={plugin.undeclaredScripts}
                        testId="plugin-undeclared-scripts"
                    />
                    {plugin.typesChanges.length > 0 && (
                        <Collapsible
                            data-test="plugin-types-changes"
                            className="pt-1"
                        >
                            <CollapsibleTrigger className="text-small text-accent-ink group focus-visible:outline-ring flex cursor-pointer items-center gap-1 rounded-md py-1 font-medium outline-none hover:underline focus-visible:outline-2 focus-visible:outline-offset-2">
                                {__('What changed')}
                                <ChevronDown
                                    aria-hidden="true"
                                    className="size-4 transition-transform group-data-[state=open]:rotate-180"
                                />
                            </CollapsibleTrigger>
                            <CollapsibleContent className="text-small text-ink-2 grid gap-3 pt-1">
                                {plugin.typesChanges.map((group) => (
                                    <div
                                        key={group.outcome}
                                        className="grid gap-2"
                                    >
                                        <p className="text-ink font-medium">
                                            {group.outcome}
                                        </p>
                                        {group.types.map((type) => (
                                            <div
                                                key={type.handle}
                                                className="grid gap-0.5 ps-1"
                                            >
                                                <p className="text-ink-2 font-medium">
                                                    {type.label}
                                                </p>
                                                {type.fields.length > 0 && (
                                                    <ul className="list-disc ps-5">
                                                        {type.fields.map(
                                                            (field, index) => (
                                                                // Two fields may share a label: the place keys it.
                                                                <li key={index}>
                                                                    {field}
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                ))}
                            </CollapsibleContent>
                        </Collapsible>
                    )}
                    {(plugin.requires.length > 0 ||
                        plugin.requiredBy.length > 0) && (
                        <div className="text-small text-ink-2 grid gap-1 pt-1">
                            {plugin.requires.length > 0 && (
                                <p data-test="plugin-requires">
                                    {__('Requires :names', {
                                        names: plugin.requires
                                            .map((line) => line.words)
                                            .join(', '),
                                    })}
                                </p>
                            )}
                            {plugin.requiredBy.length > 0 && (
                                <p data-test="plugin-required-by">
                                    {__('Required by')}{' '}
                                    {plugin.requiredBy.map((label, index) => (
                                        <span key={label}>
                                            {index > 0 && ', '}
                                            {onShowPlugin !== undefined ? (
                                                <TextButton
                                                    type="button"
                                                    onClick={() =>
                                                        onShowPlugin(label)
                                                    }
                                                >
                                                    {label}
                                                </TextButton>
                                            ) : (
                                                label
                                            )}
                                        </span>
                                    ))}
                                </p>
                            )}
                        </div>
                    )}
                    {!uninstalled && (
                        <UpdateLine
                            plugin={plugin}
                            versions={versions}
                            working={working}
                            onUpdate={onUpdate}
                            onRead={onRead}
                            onOpen={onOpen}
                        />
                    )}
                </div>
                <div className="flex shrink-0 flex-wrap items-center justify-end gap-2 max-md:w-full max-md:justify-start">
                    {!uninstalled && (
                        <>
                            {home !== undefined && (
                                <Button variant="neutral" size="sm" asChild>
                                    <Link href={home} data-test="plugin-open">
                                        {__('Open')}
                                        <span className="sr-only">
                                            {' '}
                                            {plugin.label}
                                        </span>
                                    </Link>
                                </Button>
                            )}
                            <RowAction
                                plugin={plugin}
                                onAsk={onAsk}
                                onDisable={onDisable}
                                onMigrate={onMigrate}
                                working={working}
                            />
                            <RowMenu
                                plugin={plugin}
                                versions={versions}
                                working={working}
                                onDetails={onDetails}
                                onChange={onChange}
                                onUninstall={onUninstall}
                                onUpdate={onUpdate}
                            />
                        </>
                    )}
                </div>
            </div>
        </li>
    );
}
