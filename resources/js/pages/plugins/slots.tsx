import { Head, router, setLayoutProps } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { useState } from 'react';
import PluginSlotsController from '@/actions/App/Http/Admin/PluginSlotsController';
import { ListPage } from '@/components/patterns/list-page';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { orderParts } from '@/components/plugins/plugin-spots';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Panel } from '@/components/ui/panel';
import { PluginMark } from '@/components/ui/plugin-mark';
import { SelectField } from '@/components/ui/select-field';
import { useSectionCrumb } from '@/lib/crumbs';
import { __ } from '@/lib/i18n';
import {
    index as pluginsIndex,
    slots as providerChoices,
} from '@/routes/plugins';

type SlotProvider = { name: string; label: string };

type Slot = {
    id: string;
    label: string;
    chosen: string | null;
    notice: string | null;
    providers: SlotProvider[];
};

/** A place where parts of plugins meet, with those parts in order. */
type SharedPlace = {
    place: string;
    label: string;
    parts: { key: string; label: string; plugin: string }[];
};

/** Saves who fills a slot; '' is Teme's own. */
const choose = (slot: string, plugin: string): void =>
    router.post(PluginSlotsController.choose.url({ slot }), { plugin });

/** One slot: what it is, and who fills it. */
function SlotRow({
    slot,
    none,
    onChoose,
}: {
    slot: Slot;
    /** What is said while no enabled plugin could fill it. */
    none: string;
    onChoose: (plugin: string) => void;
}) {
    return (
        <div
            className="flex flex-wrap items-center gap-4 px-4 py-3"
            data-test={`slot-${slot.id}`}
        >
            <div className="min-w-0 flex-1">
                <p className="font-medium">{slot.label}</p>
                {slot.notice && (
                    <p className="text-small text-ink-2">{slot.notice}</p>
                )}
                {slot.providers.length === 0 && (
                    <p className="text-small text-ink-3">{none}</p>
                )}
            </div>
            {slot.id === 'search' && slot.chosen && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        router.post(PluginSlotsController.reindex.url())
                    }
                >
                    {__('Send every item again')}
                </Button>
            )}
            <SelectField
                aria-label={slot.label}
                emptyLabel={__('Teme’s own')}
                value={slot.chosen ?? ''}
                options={slot.providers.map((provider) => ({
                    value: provider.name,
                    label: provider.label,
                }))}
                onValueChange={onChoose}
            />
        </div>
    );
}

/** One shared place: its parts in order, each with a button up and a button down. */
function PlaceOrder({ place, label, parts }: SharedPlace) {
    const keys = parts.map((part) => part.key);

    return (
        <Panel data-test={`order-${place}`} className="overflow-hidden">
            <h3 className="text-small px-4 pt-3 pb-1 font-semibold">{label}</h3>
            <ol className="divide-line divide-y">
                {parts.map((part, index) => (
                    <li
                        key={part.key}
                        data-part={part.key}
                        className="flex items-center gap-3 px-4 py-2"
                    >
                        <span aria-hidden="true" className="text-ink-2">
                            {index + 1}
                        </span>
                        <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-3">
                            <span className="font-medium">{part.label}</span>
                            <PluginMark name={part.plugin} />
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            disabled={index === 0}
                            aria-label={__('Move :label up', {
                                label: part.label,
                            })}
                            onClick={() =>
                                orderParts(place, keys, index, index - 1)
                            }
                        >
                            <ArrowUp aria-hidden="true" />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            disabled={index === parts.length - 1}
                            aria-label={__('Move :label down', {
                                label: part.label,
                            })}
                            onClick={() =>
                                orderParts(place, keys, index, index + 1)
                            }
                        >
                            <ArrowDown aria-hidden="true" />
                        </Button>
                    </li>
                ))}
            </ol>
        </Panel>
    );
}

/**
 * The provider choices: which plugin draws a screen, asked before it takes
 * over, one row per service, and what comes first where parts share a place. A slot with no enabled plugin says so, and
 * core's own stands.
 */
export default function PluginSlots({
    screens,
    slots,
    orders,
}: {
    screens: Slot[];
    slots: Slot[];
    orders: SharedPlace[];
}) {
    const manageCrumb = useSectionCrumb('manage');
    const title = __('Provider choices');
    const [asked, setAsked] = useState<{
        screen: Slot;
        plugin: SlotProvider;
    } | null>(null);

    setLayoutProps({
        breadcrumbs: [
            manageCrumb,
            { title: __('Plugins'), href: pluginsIndex.url() },
            { title, href: providerChoices.url() },
        ],
    });

    const chooseScreen = (screen: Slot, name: string) => {
        const plugin = screen.providers.find((each) => each.name === name);

        if (plugin === undefined) {
            choose(screen.id, '');
        } else {
            setAsked({ screen, plugin });
        }
    };

    return (
        <>
            <Head title={title} />

            <ListPage
                title={title}
                description={__(
                    'Where more than one could do a job, choose which one does it.',
                )}
            >
                {orders.length > 0 && (
                    <section
                        aria-labelledby="choices-order"
                        className="grid gap-3"
                    >
                        <div className="grid gap-1">
                            <h2
                                id="choices-order"
                                className="text-lead font-semibold"
                            >
                                {__('Order')}
                            </h2>
                            <p className="text-small text-ink-2">
                                {__(
                                    'Where plugins add several things to the same place, choose which comes first. Everyone sees this order.',
                                )}
                            </p>
                        </div>
                        {orders.map((order) => (
                            <PlaceOrder key={order.place} {...order} />
                        ))}
                    </section>
                )}

                <section
                    aria-labelledby="choices-screens"
                    className="grid gap-3"
                >
                    <div className="grid gap-1">
                        <h2
                            id="choices-screens"
                            className="text-lead font-semibold"
                        >
                            {__('Screens')}
                        </h2>
                        <p className="text-small text-ink-2">
                            {__(
                                'A plugin can offer its own version of a screen. It replaces Teme’s for everyone who opens that screen, until you change it back.',
                            )}
                        </p>
                    </div>
                    <Panel className="divide-line divide-y overflow-hidden">
                        {screens.map((screen) => (
                            <SlotRow
                                key={screen.id}
                                slot={screen}
                                none={__('No plugin offers another version.')}
                                onChoose={(name) => chooseScreen(screen, name)}
                            />
                        ))}
                    </Panel>
                    <p className="text-small text-ink-3">
                        {__(
                            'Signing in, Plugins, Settings, People, Backups and Updates are always Teme’s, so you can always get back.',
                        )}
                    </p>
                </section>

                <section
                    aria-labelledby="choices-services"
                    className="grid gap-3"
                >
                    <div className="grid gap-1">
                        <h2
                            id="choices-services"
                            className="text-lead font-semibold"
                        >
                            {__('Services')}
                        </h2>
                        <p className="text-small text-ink-2">
                            {__(
                                'With one enabled plugin for a service, that plugin is used by itself. Without a choice, Teme’s own stays in place.',
                            )}
                        </p>
                    </div>
                    <Panel className="divide-line divide-y overflow-hidden">
                        {slots.map((slot) => (
                            <SlotRow
                                key={slot.id}
                                slot={slot}
                                none={__('No plugin that is on does this yet.')}
                                onChoose={(plugin) => choose(slot.id, plugin)}
                            />
                        ))}
                    </Panel>
                </section>
                <Dialog
                    open={asked !== null}
                    onOpenChange={(open) => !open && setAsked(null)}
                >
                    {asked !== null && (
                        <ResponsiveDialogContent phone="foot">
                            <DialogHeader>
                                <DialogTitle>
                                    {__('Let :plugin draw :screen?', {
                                        plugin: asked.plugin.label,
                                        screen: asked.screen.label,
                                    })}
                                </DialogTitle>
                                <DialogDescription>
                                    {__(
                                        'Everyone who opens :screen will see :plugin’s version. What is on your site stays as it is, and each person can still do only what their role allows. If it ever breaks, Teme’s own screen shows by itself.',
                                        {
                                            plugin: asked.plugin.label,
                                            screen: asked.screen.label,
                                        },
                                    )}
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="neutral">
                                        {__('Cancel')}
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="button"
                                    variant="primary"
                                    data-test="use-version"
                                    onClick={() => {
                                        choose(
                                            asked.screen.id,
                                            asked.plugin.name,
                                        );
                                        setAsked(null);
                                    }}
                                >
                                    {__('Use it')}
                                </Button>
                            </DialogFooter>
                        </ResponsiveDialogContent>
                    )}
                </Dialog>
            </ListPage>
        </>
    );
}
