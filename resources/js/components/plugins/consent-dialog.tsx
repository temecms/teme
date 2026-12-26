import { CheckIcon, ChevronDown } from 'lucide-react';
import { useState } from 'react';
import {
    ScriptSizeLine,
    UndeclaredScriptsLine,
} from '@/components/plugins/script-size-line';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Notice } from '@/components/ui/notice';
import { PluginIcon } from '@/components/ui/plugin-icon';
import { ScrollArea } from '@/components/ui/scroll-area';
import { StatusPill } from '@/components/ui/status-pill';
import { formatCost } from '@/lib/ai-cost';
import { __ } from '@/lib/i18n';
import { navSectionLabel } from '@/lib/nav-sections';
import type {
    PluginAccessLine,
    PluginAiSite,
    PluginRowPage,
    PluginSettingHosts,
} from '@/types';

/**
 * The words the dialog's button carries: the plain Enable while an earlier
 * agreement still covers what the plugin asks, and Agree and enable whenever
 * a person agrees to access, at the first enable and for an update that asks
 * for more; Agree alone for a plugin that is running and keeps running.
 */
export function confirmLabel(plugin: PluginRowPage): string {
    if (plugin.agreedBefore && !plugin.asksMore) {
        return __('Turn on :name', { name: plugin.label });
    }

    return plugin.enabled
        ? __('Agree to :version', { version: plugin.version })
        : __('Agree and turn on :version', { version: plugin.version });
}

/** A NEW mark as a small info pill (design system 4.13), never an accent badge. */
function NewMark() {
    return (
        <StatusPill tone="info" flat className="text-caption h-5 px-2">
            {__('New')}
        </StatusPill>
    );
}

/** One consented line with an optional New mark. */
function AccessLine({
    line,
    hosts,
}: {
    line: PluginAccessLine;
    hosts?: PluginSettingHosts | null;
}) {
    return (
        <li className="flex items-baseline gap-2">
            <CheckIcon
                aria-hidden="true"
                className="text-ok-ink size-4 shrink-0"
            />
            {hosts !== null &&
            hosts !== undefined &&
            line.words === hosts.replaces ? (
                <span data-test="consent-setting-hosts">
                    {hosts.line}
                    <br />
                    {hosts.now}
                </span>
            ) : (
                <span>{line.words}</span>
            )}
            {line.new && <NewMark />}
        </li>
    );
}

/**
 * The consent dialog: trust in a warn banner, then It asks to / Tools it offers /
 * What it adds / It listens for / It needs. AI task lines from the server (PluginWords) sit
 * under It asks to. The password ask stays on Teme's password screen when
 * needed; this dialog has no password box.
 */
export function ConsentDialog({
    plugin,
    settingHosts = null,
    aiSite,
    justInstalled = false,
    onClose,
    onConfirm,
}: {
    plugin: PluginRowPage | null;
    settingHosts?: PluginSettingHosts | null;
    aiSite: PluginAiSite;
    /** It ends an install: it says the plugin is ready, and No is Later. */
    justInstalled?: boolean;
    onClose: () => void;
    /** Told whether everyone gets it in their menu, for a plugin that asks to be there. */
    onConfirm: (plugin: PluginRowPage, inMenu?: boolean) => void;
}) {
    // What the person said of each plugin's place in the menu; until then, what its row says (issue 1794).
    const [menuFor, setMenuFor] = useState<Record<string, boolean>>({});
    const inMenu =
        plugin?.menu == null
            ? undefined
            : (menuFor[plugin.name] ?? plugin.menu.ticked);

    return (
        <Dialog
            open={plugin !== null}
            onOpenChange={(next) => !next && onClose()}
        >
            {plugin !== null && (
                <DialogContent
                    data-test="consent-dialog"
                    // Never taller than the window: the dialog scrolls inside it (issue 877). As a column, its scrolling part shrinks to fit, so a long list of tools stays inside it (issue 785).
                    className="flex max-h-(--dialog-xl-h) flex-col"
                    // The page gives focus back to the button that opened it.
                    onCloseAutoFocus={(event) => event.preventDefault()}
                >
                    <DialogHeader>
                        <div className="flex items-center gap-4">
                            <PluginIcon
                                size={56}
                                name={plugin.label}
                                src={plugin.icon}
                            />
                            <div className="grid min-w-0 gap-1">
                                <DialogTitle>
                                    {justInstalled
                                        ? __(':name is ready', {
                                              name: plugin.label,
                                          })
                                        : plugin.state === 'waiting'
                                          ? __(
                                                ':name :version asks for more access',
                                                {
                                                    name: plugin.label,
                                                    version: plugin.version,
                                                },
                                            )
                                          : __('Turn on :name :version?', {
                                                name: plugin.label,
                                                version: plugin.version,
                                            })}
                                </DialogTitle>
                                {justInstalled && (
                                    <p className="text-body text-ink-2">
                                        {__(
                                            'It is installed and still off. Turning it on lets it do what is below.',
                                        )}
                                    </p>
                                )}
                                <DialogDescription className="sr-only">
                                    {__(
                                        'Review what :name asks for before you turn it on.',
                                        { name: plugin.label },
                                    )}
                                </DialogDescription>
                            </div>
                        </div>
                    </DialogHeader>
                    <ScrollArea
                        className="grid max-h-(--dialog-xl-h) gap-4"
                        label={__(
                            'Review what :name asks for before you turn it on.',
                            { name: plugin.label },
                        )}
                    >
                        <Notice tone="warn" data-test="consent-trust">
                            <strong>{__('Plugins are trusted code.')}</strong>{' '}
                            {__(
                                ':name runs inside Teme with the same access to the server as Teme itself.',
                                { name: plugin.label },
                            )}{' '}
                            {__(
                                'Teme holds it to the list below wherever it hands out services, but it cannot stop a plugin that means harm. Turn on plugins only from people you trust.',
                            )}
                        </Notice>

                        {plugin.agreedBefore && plugin.asksMore && (
                            <p
                                className="text-small"
                                data-test="consent-agree-again"
                            >
                                {plugin.enabled
                                    ? __(
                                          'You agreed to what version :agreed asks. Version :version adds the items marked New. :name keeps running; agreeing adds the invite and join events and owner names.',
                                          {
                                              agreed:
                                                  plugin.agreedVersion ?? '',
                                              version: plugin.version,
                                              name: plugin.label,
                                          },
                                      )
                                    : __(
                                          'You agreed to what version :agreed asks. Version :version adds the items marked New. Until you agree, :name stays off.',
                                          {
                                              agreed:
                                                  plugin.agreedVersion ?? '',
                                              version: plugin.version,
                                              name: plugin.label,
                                          },
                                      )}
                            </p>
                        )}

                        {plugin.asks.length > 0 && (
                            <section
                                aria-labelledby="consent-asks"
                                className="grid gap-2"
                            >
                                <h3
                                    id="consent-asks"
                                    className="text-small font-semibold"
                                >
                                    {__('It asks to')}
                                </h3>
                                <ul
                                    data-test="consent-asks"
                                    className="text-small grid gap-3"
                                >
                                    {plugin.asks.map((line) => (
                                        <AccessLine
                                            key={line.words}
                                            line={line}
                                            hosts={settingHosts}
                                        />
                                    ))}
                                </ul>
                            </section>
                        )}

                        {plugin.tools.length > 0 && (
                            <section
                                aria-labelledby="consent-tools"
                                className="grid gap-2"
                            >
                                <h3
                                    id="consent-tools"
                                    className="text-small font-semibold"
                                >
                                    {__('Tools it offers')}
                                </h3>
                                <p className="text-small text-ink-2">
                                    {__(
                                        'Each tool can be run from the management API, with a preview first. Nothing runs unless you allow a key to run plugin tools.',
                                    )}
                                </p>
                                <ul
                                    data-test="consent-tools"
                                    className="text-small grid gap-3"
                                >
                                    {plugin.tools.map((tool) => (
                                        <li
                                            key={tool.id}
                                            data-test={`consent-tool-${tool.id}`}
                                            className="grid gap-1"
                                        >
                                            <span className="flex flex-wrap items-baseline gap-2">
                                                <span className="font-medium">
                                                    {tool.label}
                                                </span>
                                                <StatusPill
                                                    tone={
                                                        tool.writes
                                                            ? 'warn'
                                                            : 'neutral'
                                                    }
                                                    flat
                                                    className="text-caption h-5 px-2"
                                                >
                                                    {tool.writes
                                                        ? __('Changes things')
                                                        : __('Reads only')}
                                                </StatusPill>
                                            </span>
                                            <span className="text-ink-2">
                                                {tool.description}
                                            </span>
                                            <span className="text-ink-2">
                                                {tool.permission === null
                                                    ? __(
                                                          'Only administrators can run it.',
                                                      )
                                                    : __(
                                                          'Needs the permission: :permission',
                                                          {
                                                              permission:
                                                                  tool.permission,
                                                          },
                                                      )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}

                        <ScriptSizeLine
                            scripts={plugin.scripts}
                            testId="consent-scripts"
                        />
                        <UndeclaredScriptsLine
                            undeclared={plugin.undeclaredScripts}
                            testId="consent-undeclared-scripts"
                        />

                        {plugin.shown.capabilities.includes('ai') && (
                            <p
                                data-test="consent-ai-controls"
                                className="text-small text-ink-2"
                            >
                                {__(
                                    'It spends the site’s AI budget (:budget a month) and the site’s hourly request limit (:limit requests an hour). An administrator can switch it off, give it its own budget, or change its limits in Settings › AI.',
                                    {
                                        budget:
                                            aiSite.budgetMicrounits === null
                                                ? __('none set')
                                                : formatCost(
                                                      aiSite.budgetMicrounits,
                                                  ),
                                        limit: String(aiSite.hourlyLimit),
                                    },
                                )}
                            </p>
                        )}

                        {plugin.adds.length > 0 && (
                            <section
                                aria-labelledby="consent-adds"
                                className="grid gap-2"
                            >
                                <h3
                                    id="consent-adds"
                                    className="text-small font-semibold"
                                >
                                    {__('What it adds to the admin')}
                                </h3>
                                <ul
                                    data-test="consent-adds"
                                    className="text-small grid gap-2"
                                >
                                    {plugin.adds.map((label) => (
                                        <li
                                            key={label}
                                            className="flex items-baseline gap-2"
                                        >
                                            <CheckIcon
                                                aria-hidden="true"
                                                className="text-ok-ink size-4 shrink-0"
                                            />
                                            <span>{label}</span>
                                        </li>
                                    ))}
                                </ul>
                                {plugin.settings.length > 0 && (
                                    <Collapsible className="pt-1">
                                        <CollapsibleTrigger className="text-small text-accent-ink group focus-visible:outline-ring flex cursor-pointer items-center gap-1 rounded-md py-1 font-medium outline-none hover:underline focus-visible:outline-2 focus-visible:outline-offset-2">
                                            {__('Show its settings')}
                                            <ChevronDown
                                                aria-hidden="true"
                                                className="size-4 transition-transform group-data-[state=open]:rotate-180"
                                            />
                                        </CollapsibleTrigger>
                                        <CollapsibleContent className="text-small text-ink-2 pt-2">
                                            <ul
                                                data-test="consent-settings"
                                                className="mt-2 grid list-disc gap-1 pl-5"
                                            >
                                                {plugin.settings.map(
                                                    (label) => (
                                                        <li key={label}>
                                                            {label}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </CollapsibleContent>
                                    </Collapsible>
                                )}
                            </section>
                        )}

                        {plugin.listensFor.length > 0 && (
                            <section
                                aria-labelledby="consent-listens"
                                className="grid gap-2"
                            >
                                <h3
                                    id="consent-listens"
                                    className="text-small font-semibold"
                                >
                                    {__('It listens for')}
                                </h3>
                                <ul
                                    data-test="consent-listens"
                                    className="text-small grid gap-2"
                                >
                                    {plugin.listensFor.map((words) => (
                                        <li
                                            key={words}
                                            className="flex items-baseline gap-2"
                                        >
                                            <CheckIcon
                                                aria-hidden="true"
                                                className="text-ok-ink size-4 shrink-0"
                                            />
                                            <span>{words}</span>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}

                        {plugin.requires.length > 0 && (
                            <section
                                aria-labelledby="consent-needs"
                                className="grid gap-2"
                            >
                                <h3
                                    id="consent-needs"
                                    className="text-small font-semibold"
                                >
                                    {__('It needs')}
                                </h3>
                                <ul
                                    data-test="consent-requires"
                                    className="text-small grid gap-2"
                                >
                                    {plugin.requires.map((line) => (
                                        <li
                                            key={line.words}
                                            className="flex flex-wrap items-baseline gap-2"
                                        >
                                            <CheckIcon
                                                aria-hidden="true"
                                                className="text-ok-ink size-4 shrink-0"
                                            />
                                            <span>{line.words}</span>
                                            {line.new && <NewMark />}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </ScrollArea>
                    {plugin.menu !== null && (
                        <div
                            className="border-line grid gap-1 border-t pt-4"
                            data-test="consent-menu"
                        >
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="consent-in-menu"
                                    checked={inMenu === true}
                                    aria-describedby="consent-in-menu-help"
                                    onCheckedChange={(checked) =>
                                        setMenuFor((now) => ({
                                            ...now,
                                            [plugin.name]: checked === true,
                                        }))
                                    }
                                />
                                <Label
                                    htmlFor="consent-in-menu"
                                    className="text-body text-ink"
                                >
                                    {__('Show it in everyone’s menu')}
                                </Label>
                            </div>
                            <p
                                id="consent-in-menu-help"
                                className="text-caption text-ink-3"
                            >
                                {__(
                                    'It asks to stand under :part, for whoever may use it. You can change this later in Plugins.',
                                    { part: navSectionLabel(plugin.menu.fits) },
                                )}
                            </p>
                        </div>
                    )}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                {justInstalled ? __('Later') : __('Cancel')}
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            data-test="consent-confirm"
                            onClick={() => onConfirm(plugin, inMenu)}
                        >
                            {confirmLabel(plugin)}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            )}
        </Dialog>
    );
}
