import { useState } from 'react';
import InputError from '@/components/input-error';
import { ResponsiveDialogContent } from '@/components/patterns/responsive-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';
import { __, __n } from '@/lib/i18n';
import type { HiddenThemeCard, ThemeSwitch } from '@/types';

/** What the person chose in the question, sent with the switch. */
export type SwitchChoices = {
    menus: Record<string, string>;
    regions: string[];
};

type Target = { code: string; name: string };

/**
 * The question before the site changes its theme (issue 1750): that visitors
 * see it at once, the menu each place will show, with a choice for those that
 * would show none, what is copied into its regions, and what waits with the
 * theme left behind. It stays open, with the reason, when the switch is refused.
 */
export function ActivateQuestion({
    target,
    plan,
    menus,
    leaving,
    hidden,
    busy,
    error,
    onConfirm,
    onPreview,
    onCancel,
}: {
    /** The theme about to be activated; null while nothing is asked. */
    target: Target | null;
    plan: ThemeSwitch | undefined;
    menus: { id: string; name: string }[];
    /** The name of the theme in use, or null when none is. */
    leaving: string | null;
    /** The cards the theme in use brings, which show only with it. */
    hidden: HiddenThemeCard[];
    busy: boolean;
    error?: string;
    onConfirm: (code: string, choices: SwitchChoices) => void;
    /** Offers Preview first; left out where it is being previewed already. */
    onPreview?: (code: string) => void;
    onCancel: () => void;
}) {
    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => !open && !busy && onCancel()}
        >
            <ResponsiveDialogContent phone="foot" data-test="activate-question">
                {target !== null && (
                    // A question of its own for each theme, so one's choices never reach another's.
                    <Question
                        key={target.code}
                        target={target}
                        plan={plan}
                        menus={menus}
                        leaving={leaving}
                        hidden={hidden}
                        busy={busy}
                        error={error}
                        onConfirm={onConfirm}
                        onPreview={onPreview}
                    />
                )}
            </ResponsiveDialogContent>
        </Dialog>
    );
}

function Question({
    target,
    plan,
    menus,
    leaving,
    hidden,
    busy,
    error,
    onConfirm,
    onPreview,
}: {
    target: Target;
    plan: ThemeSwitch | undefined;
    menus: { id: string; name: string }[];
    leaving: string | null;
    hidden: HiddenThemeCard[];
    busy: boolean;
    error?: string;
    onConfirm: (code: string, choices: SwitchChoices) => void;
    onPreview?: (code: string) => void;
}) {
    const [chosen, setChosen] = useState<Record<string, string>>({});
    const [regions, setRegions] = useState<string[]>(
        (plan?.copy ?? []).map((region) => region.key),
    );
    // A site with no menu at all has nothing to put anywhere.
    const places = menus.length === 0 ? [] : (plan?.menus ?? []);
    const none = places.filter((place) => place.menu === null);
    const copy = plan?.copy ?? [];
    const kept = plan?.kept ?? [];
    const waiting = plan?.waiting ?? 0;

    return (
        <>
            <DialogHeader>
                <DialogTitle>
                    {__('Activate :name?', { name: target.name })}
                </DialogTitle>
                <DialogDescription>
                    {leaving === null
                        ? __('Visitors see it at once.')
                        : __(
                              'Visitors see it at once. :theme stays installed, and you can activate it again.',
                              { theme: leaving },
                          )}
                </DialogDescription>
            </DialogHeader>
            {places.length > 0 && (
                <section className="grid gap-2" data-test="switch-menus">
                    <h3 className="text-body font-semibold">
                        {places.length === none.length
                            ? __('Menus')
                            : __('Your menus come along')}
                    </h3>
                    <ul className="divide-line grid divide-y">
                        {places.map((place) => (
                            <li
                                key={place.key}
                                className="flex min-h-11 items-center justify-between gap-3 py-1"
                            >
                                {place.menu !== null ? (
                                    <>
                                        <span className="min-w-0">
                                            {place.label}
                                        </span>
                                        <span className="font-semibold">
                                            {place.menu}
                                        </span>
                                    </>
                                ) : (
                                    <>
                                        <Label
                                            htmlFor={`switch-${place.key}`}
                                            className="min-w-0"
                                        >
                                            {place.label}
                                        </Label>
                                        <SelectField
                                            id={`switch-${place.key}`}
                                            className="w-44 shrink-0"
                                            value={chosen[place.key] ?? ''}
                                            emptyLabel={__('No menu')}
                                            options={menus.map((menu) => ({
                                                value: menu.id,
                                                label: menu.name,
                                            }))}
                                            onValueChange={(menu) =>
                                                setChosen((current) => ({
                                                    ...current,
                                                    [place.key]: menu,
                                                }))
                                            }
                                        />
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                    {none.length > 0 && (
                        <p className="text-small text-ink-2">
                            {__(
                                'Choose a menu for the places that show none now, or leave them for later.',
                            )}
                        </p>
                    )}
                </section>
            )}
            {(copy.length > 0 || kept.length > 0 || hidden.length > 0) && (
                <section className="grid gap-2" data-test="switch-regions">
                    <h3 className="text-body font-semibold">
                        {__('What you placed')}
                    </h3>
                    {copy.map((region) => (
                        <div
                            key={region.key}
                            className="border-edge flex items-start gap-3 rounded-md border p-3"
                        >
                            <Checkbox
                                id={`switch-region-${region.key}`}
                                className="mt-1"
                                checked={regions.includes(region.key)}
                                aria-describedby={`switch-region-${region.key}-says`}
                                onCheckedChange={(on) =>
                                    setRegions((current) =>
                                        on === true
                                            ? [...current, region.key]
                                            : current.filter(
                                                  (key) => key !== region.key,
                                              ),
                                    )
                                }
                            />
                            <div className="grid min-w-0 gap-1">
                                <Label
                                    htmlFor={`switch-region-${region.key}`}
                                    className="font-semibold"
                                >
                                    {region.label}
                                </Label>
                                <p
                                    id={`switch-region-${region.key}-says`}
                                    className="text-small text-ink-2"
                                >
                                    {region.whole
                                        ? __(
                                              'Copied to the same place in :name.',
                                              { name: target.name },
                                          )
                                        : __(
                                              'Copied to the same place in :name, without the parts :name can’t show.',
                                              { name: target.name },
                                          )}
                                </p>
                            </div>
                        </div>
                    ))}
                    {kept.length > 0 && leaving !== null && (
                        <p className="text-small text-ink-2">
                            {__(
                                ':name has no place for: :regions. What you placed there is kept, and comes back with :theme.',
                                {
                                    regions: kept.join(', '),
                                    name: target.name,
                                    theme: leaving,
                                },
                            )}
                        </p>
                    )}
                    {hidden.length > 0 && leaving !== null && (
                        <p
                            className="text-small text-ink-2"
                            data-test="switch-hidden-cards"
                        >
                            {__(
                                'These cards belong to :theme and show only with it: :cards. They are kept.',
                                {
                                    theme: leaving,
                                    cards: hidden
                                        .map((card) => card.label)
                                        .join(', '),
                                },
                            )}
                        </p>
                    )}
                </section>
            )}
            {waiting > 0 && (
                <p className="text-small text-ink-2" data-test="switch-waiting">
                    {__n(
                        ':count design change you haven’t published goes live too.|:count design changes you haven’t published go live too.',
                        waiting,
                    )}
                </p>
            )}
            <InputError message={error} />
            <DialogFooter>
                <DialogClose asChild>
                    <Button variant="neutral" disabled={busy}>
                        {__('Cancel')}
                    </Button>
                </DialogClose>
                {onPreview !== undefined && (
                    <Button
                        type="button"
                        variant="neutral"
                        disabled={busy}
                        data-test="activate-preview-first"
                        onClick={() => onPreview(target.code)}
                    >
                        {__('Preview first')}
                    </Button>
                )}
                <Button
                    type="button"
                    loading={busy}
                    data-test="activate-confirm"
                    onClick={() =>
                        onConfirm(target.code, { menus: chosen, regions })
                    }
                >
                    {__('Activate')}
                </Button>
            </DialogFooter>
        </>
    );
}
