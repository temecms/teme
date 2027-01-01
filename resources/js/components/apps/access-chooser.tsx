import { ChevronRight } from 'lucide-react';
import { useId, useState } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** A few abilities a person gives an app together, and the ticks in them. */
export type AccessSet = {
    value: string;
    label: string;
    hint: string;
    may: string[];
};

export type AccessGroup = {
    label: string;
    ticks: {
        value: string;
        label: string;
        hint: string | null;
        risky: boolean;
    }[];
};

/** The ready set that is exactly these ticks, or undefined for a person's own choice. */
export function setOf(sets: AccessSet[], may: string[]): AccessSet | undefined {
    return sets.find(
        (set) =>
            set.may.length === may.length &&
            set.may.every((tick) => may.includes(tick)),
    );
}

/**
 * What an app or an AI assistant may do on the site (issue 1880): four ready
 * sets, and each tick behind them. The same on the page an app opens, on a
 * token and on one that is connected.
 */
export function AccessChooser({
    sets,
    groups,
    may,
    onChange,
}: {
    sets: AccessSet[];
    groups: AccessGroup[];
    may: string[];
    onChange: (may: string[]) => void;
}) {
    const id = useId();
    const chosen = setOf(sets, may);
    const [open, setOpen] = useState(chosen === undefined);

    return (
        <div className="grid min-w-0 gap-3" data-test="access-chooser">
            <RadioGroup
                aria-label={__('What it may do')}
                value={chosen?.value ?? ''}
                onValueChange={(value) => {
                    const set = sets.find((one) => one.value === value);

                    if (set !== undefined) {
                        onChange([...set.may]);
                    }
                }}
            >
                {sets.map((set) => (
                    <label
                        key={set.value}
                        htmlFor={`${id}-${set.value}`}
                        className={cn(
                            'border-control has-data-[state=checked]:border-accent has-data-[state=checked]:bg-accent-soft flex min-h-11 cursor-pointer items-start gap-3 rounded-md px-4 py-3',
                            chosen?.value !== set.value && 'hover:bg-surface-2',
                        )}
                    >
                        <span className="text-body flex h-lh shrink-0 items-center">
                            <RadioGroupItem
                                id={`${id}-${set.value}`}
                                value={set.value}
                                aria-describedby={`${id}-${set.value}-hint`}
                                data-test={`access-set-${set.value}`}
                            />
                        </span>
                        <span className="grid min-w-0">
                            <span className="text-body text-ink font-medium">
                                {set.label}
                            </span>
                            <span
                                id={`${id}-${set.value}-hint`}
                                className="text-small text-ink-2"
                            >
                                {set.hint}
                            </span>
                        </span>
                    </label>
                ))}
            </RadioGroup>

            <Collapsible open={open} onOpenChange={setOpen}>
                <CollapsibleTrigger
                    data-test="access-each"
                    className="text-body text-accent-ink focus-visible:outline-ring group flex min-h-9 items-center gap-2 rounded-md font-medium focus-visible:outline-2"
                >
                    <ChevronRight
                        aria-hidden="true"
                        className="size-4 shrink-0 transition-transform group-data-[state=open]:rotate-90"
                    />
                    {__('Choose each one')}
                    {chosen === undefined && (
                        <span className="text-small text-ink-2 font-normal">
                            {__('Your own choice')}
                        </span>
                    )}
                </CollapsibleTrigger>
                <CollapsibleContent className="grid gap-4 pt-2">
                    {groups.map((group) => (
                        <fieldset key={group.label} className="min-w-0">
                            <legend className="text-small text-ink-2 pb-1 font-medium">
                                {group.label}
                            </legend>
                            {group.ticks.map((tick) => (
                                <div
                                    key={tick.value}
                                    className="flex items-start gap-3 py-2"
                                >
                                    <span className="text-body flex h-lh shrink-0 items-center">
                                        <Checkbox
                                            id={`${id}-tick-${tick.value}`}
                                            checked={may.includes(tick.value)}
                                            aria-describedby={
                                                tick.hint === null
                                                    ? undefined
                                                    : `${id}-tick-${tick.value}-hint`
                                            }
                                            data-test={`access-tick-${tick.value}`}
                                            onCheckedChange={(checked) =>
                                                onChange(
                                                    checked === true
                                                        ? [...may, tick.value]
                                                        : may.filter(
                                                              (one) =>
                                                                  one !==
                                                                  tick.value,
                                                          ),
                                                )
                                            }
                                        />
                                    </span>
                                    <span className="grid min-w-0">
                                        <span className="flex flex-wrap items-center gap-x-2">
                                            <Label
                                                htmlFor={`${id}-tick-${tick.value}`}
                                                className="text-body text-ink"
                                            >
                                                {tick.label}
                                            </Label>
                                            {tick.risky && (
                                                <StatusPill tone="warn" flat>
                                                    {__('Take care')}
                                                </StatusPill>
                                            )}
                                        </span>
                                        {tick.hint !== null && (
                                            <span
                                                id={`${id}-tick-${tick.value}-hint`}
                                                className="text-small text-ink-2"
                                            >
                                                {tick.hint}
                                            </span>
                                        )}
                                    </span>
                                </div>
                            ))}
                        </fieldset>
                    ))}
                </CollapsibleContent>
            </Collapsible>

            <p className="text-small text-ink-2">
                {__(
                    'Never, whatever you tick: people, passwords, settings, site code, or installing plugins and themes.',
                )}
            </p>
        </div>
    );
}
