import { Link } from '@inertiajs/react';
import { LongText } from '@/components/list/long-text';
import { PluginMark } from '@/components/ui/plugin-mark';
import type { JobRow } from '@/types/jobs';

/**
 * A job's name on Tools › Jobs, with the plugin mark when the job belongs
 * to a plugin (I-3445), and the line saying what it worked on, linked when
 * that has a page.
 */
export function JobLabel({
    job,
}: {
    job: Pick<JobRow, 'label' | 'plugin'> & {
        context?: { label: string; href: string | null } | null;
    };
}) {
    const context = job.context ?? null;

    return (
        <div className="grid grid-cols-1 justify-items-start gap-1">
            <LongText className="font-semibold">{job.label}</LongText>
            {job.plugin !== null && <PluginMark name={job.plugin} />}
            {context !== null &&
                (context.href !== null ? (
                    <Link
                        href={context.href}
                        className="text-small text-ink-3 hover:text-ink underline underline-offset-2"
                    >
                        <LongText plain>{context.label}</LongText>
                    </Link>
                ) : (
                    <LongText className="text-small text-ink-3">
                        {context.label}
                    </LongText>
                ))}
        </div>
    );
}
