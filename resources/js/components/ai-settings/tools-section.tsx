import { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import { SettingsField } from '@/components/fields/settings-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { __ } from '@/lib/i18n';
import type { AiToolRow, AiToolsBlock } from '@/types/ai-settings';

type Props = {
    section: AiToolsBlock;
    values: Record<string, unknown>;
    errors: Record<string, string>;
    activityUrl: string | null;
};

/** How many of the tool switches inside `root` are on now, read from the switches themselves. */
function switchedOn(root: HTMLElement | null): number | null {
    if (root === null) {
        return null;
    }

    return Array.from(root.querySelectorAll('button')).filter(
        (control) =>
            control.getAttribute('role') === 'switch' &&
            control.getAttribute('aria-checked') === 'true',
    ).length;
}

/**
 * Settings › AI's "Tools the assistant may use": every tool a plugin's run
 * may offer the model, in two groups, each with its own switch (a tool
 * switched off is not offered at all), and the most rounds one run may take.
 */
export function ToolsSection({ section, values, errors, activityUrl }: Props) {
    const group = useRef<HTMLDivElement>(null);
    const [anyOn, setAnyOn] = useState(
        section.tools.some((tool) => values[tool.field] === true),
    );

    // The switches are uncontrolled, so the warning follows their own state.
    useEffect(() => {
        const root = group.current;

        if (root === null) {
            return;
        }

        const observer = new MutationObserver(() => {
            setAnyOn((switchedOn(root) ?? 0) > 0);
        });
        observer.observe(root, {
            attributes: true,
            attributeFilter: ['aria-checked'],
            subtree: true,
        });

        return () => observer.disconnect();
    }, []);

    const rounds = section.fields.find(
        (field) => field.key === section.roundsField,
    );
    const groups: { kind: AiToolRow['kind']; title: string }[] = [
        { kind: 'reads', title: __('Reads the site') },
        { kind: 'proposes', title: __('Proposes, never changes') },
    ];

    return (
        <div className="grid gap-5" data-test="ai-tools-section">
            <p className="text-small text-ink-2">
                {__(
                    'Tools the assistant can call during a run a plugin starts. Every tool runs as the person using the plugin, with exactly their rights, and none changes your site: a tool that writes only leaves a proposal that person must approve.',
                )}
            </p>

            {!anyOn && (
                <Notice tone="warn" data-test="ai-tools-all-off">
                    <p>
                        {__(
                            'Every tool is switched off, so a plugin’s runs with tools can’t start. Switch on at least one.',
                        )}
                    </p>
                </Notice>
            )}

            <div ref={group} className="grid gap-5">
                {groups.map(({ kind, title }) => {
                    const tools = section.tools.filter(
                        (tool) => tool.kind === kind,
                    );

                    if (tools.length === 0) {
                        return null;
                    }

                    return (
                        <fieldset
                            key={kind}
                            className="grid gap-3"
                            data-test={`ai-tools-${kind}`}
                        >
                            <legend className="text-small text-ink font-semibold">
                                {title}
                            </legend>
                            {tools.map((tool) => {
                                const field = section.fields.find(
                                    (candidate) => candidate.key === tool.field,
                                );

                                if (field === undefined) {
                                    return null;
                                }

                                return (
                                    <div
                                        key={tool.id}
                                        data-test={`ai-tool-${tool.id}`}
                                        className="grid gap-1"
                                    >
                                        <SettingsField
                                            field={field}
                                            value={values[tool.field]}
                                            error={
                                                errors[`values.${tool.field}`]
                                            }
                                        />
                                        <div className="flex items-center gap-2 ps-12">
                                            <Badge variant="secondary">
                                                {tool.kind === 'reads'
                                                    ? __('Reads')
                                                    : __('Proposes')}
                                            </Badge>
                                            <code className="text-caption text-ink-3 font-mono">
                                                {tool.id}
                                            </code>
                                        </div>
                                    </div>
                                );
                            })}
                        </fieldset>
                    );
                })}
            </div>

            {rounds !== undefined && (
                <SettingsField
                    field={rounds}
                    value={values[rounds.key]}
                    error={errors[`values.${rounds.key}`]}
                />
            )}

            <p className="text-caption text-ink-3">
                {__(
                    'Teme keeps no conversation: a plugin keeps its own and sends what the model should see. AI activity records each run’s figures, never its words.',
                )}
            </p>

            {activityUrl !== null && (
                <div>
                    <Button asChild variant="neutral" size="sm">
                        <Link href={activityUrl}>{__('Open AI activity')}</Link>
                    </Button>
                </div>
            )}
        </div>
    );
}
