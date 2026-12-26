import { CheckIcon, ChevronDownIcon } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { PluginMark } from '@/components/ui/plugin-mark';
import { StatusPill } from '@/components/ui/status-pill';
import { __ } from '@/lib/i18n';
import type { EditorStages, StageChoice } from '@/types';

/** A stage's label, with the plugin marked off when it is. */
export function stageWords(stage: StageChoice): string {
    return stage.on
        ? stage.label
        : __(':stage (plugin off)', { stage: stage.label });
}

/**
 * A draft's status pill with its editorial stage: “Draft · Pitch”. When the
 * person may move the draft, the pill opens a menu of the plugins' stages and
 * “No stage (plain draft)”; otherwise it only says where the draft is.
 */
export function StageChip({
    stages,
    onMove,
}: {
    stages: EditorStages;
    onMove: (stage: string | null) => void;
}) {
    const current = stages.current;
    const words =
        current === null
            ? __('Draft')
            : __('Draft · :stage', { stage: stageWords(current) });
    const tone = current !== null && current.on ? current.tone : 'neutral';
    const pill = (
        <StatusPill data-test="status-chip" title={words} tone={tone}>
            <span className="sr-only">{__('Status:')} </span>
            {words}
            {current?.on === true && (
                <PluginMark name={current.plugin} iconOnly />
            )}
            {stages.choices.length > 0 && (
                <ChevronDownIcon aria-hidden="true" className="size-3.5" />
            )}
        </StatusPill>
    );

    if (stages.choices.length === 0) {
        return pill;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className="focus-visible:outline-ring rounded-full outline-none focus-visible:outline-2"
                data-test="stage-menu"
            >
                {pill}
                <span className="sr-only"> {__('Move to stage')}</span>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                <DropdownMenuLabel>{__('Move to stage')}</DropdownMenuLabel>
                {stages.choices.map((choice) => (
                    <DropdownMenuItem
                        key={choice.value}
                        onSelect={() => onMove(choice.value)}
                    >
                        <span className="flex-1">{choice.label}</span>
                        {current?.value === choice.value && (
                            <CheckIcon aria-hidden="true" className="size-4" />
                        )}
                    </DropdownMenuItem>
                ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => onMove(null)}>
                    <span className="flex-1">
                        {__('No stage (plain draft)')}
                    </span>
                    {current === null && (
                        <CheckIcon aria-hidden="true" className="size-4" />
                    )}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
