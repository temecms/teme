import { Link, usePage } from '@inertiajs/react';
import { Check, Info, OctagonAlert, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { problemsOf } from '@/components/dashboard/needs-you';
import { TextButton } from '@/components/ui/text-button';
import { __ } from '@/lib/i18n';
import type { SiteHealthData } from '@/types';
import type { StatusBanner } from '@/types/status';

/** One problem or thing in progress, with where it is dealt with. */
function Line({ banner }: { banner: StatusBanner }) {
    const [Icon, ink] =
        banner.level === 'error'
            ? [OctagonAlert, 'text-danger-ink']
            : banner.level === 'warning'
              ? [TriangleAlert, 'text-warn-ink']
              : [Info, 'text-ink-2'];

    return (
        <li className="text-small flex items-start gap-2">
            <span className="flex h-lh shrink-0 items-center">
                <Icon aria-hidden="true" className={`size-4 ${ink}`} />
            </span>
            <div className="grid min-w-0 justify-items-start gap-0.5">
                <p className="text-ink break-words">{banner.message}</p>
                {banner.actionUrl !== null && banner.actionLabel !== null && (
                    <TextButton asChild>
                        <Link href={banner.actionUrl}>
                            {banner.actionLabel}
                        </Link>
                    </TextButton>
                )}
            </div>
        </li>
    );
}

/**
 * Home's Site health (issue 1900): one line, and the checks that pass when
 * asked. What is wrong stands in Needs you, and here only for someone whose
 * Home doesn't show that. The checks are those of the top bar's site status.
 */
export function SiteHealth({
    data,
    needsShown,
}: {
    data: SiteHealthData;
    needsShown: boolean;
}) {
    const { siteStatus, pageCacheOn } = usePage().props;
    const [open, setOpen] = useState(false);
    const problems = problemsOf(siteStatus);
    const listed = siteStatus.filter(
        (banner) => !needsShown || !problems.includes(banner),
    );
    const passing = data.checks.filter(
        (check) =>
            !siteStatus.some((banner) => check.keys.includes(banner.key)),
    );

    return (
        <div className="grid gap-2" data-test="home-site-health">
            <ul className="grid gap-2">
                {listed.map((banner) => (
                    <Line
                        key={`${banner.key}-${banner.message}`}
                        banner={banner}
                    />
                ))}
                <li className="text-small flex items-start gap-2">
                    <span className="flex h-lh shrink-0 items-center">
                        <Check
                            aria-hidden="true"
                            className="text-ok-ink size-4"
                        />
                    </span>
                    <span className="text-ink">
                        {problems.length === 0
                            ? __('All is well')
                            : __('The rest of the site is well')}
                    </span>
                </li>
            </ul>
            <TextButton
                className="text-small justify-self-start"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                {open ? __('Hide the checks') : __('Show the checks')}
            </TextButton>
            {open && (
                <ul
                    className="text-small text-ink-2 grid gap-1 ps-6"
                    data-test="home-site-checks"
                >
                    {passing.map((check) => (
                        <li key={check.label}>{check.label}</li>
                    ))}
                    {/* No check says the cache is off, as that is a choice. */}
                    {!pageCacheOn && <li>{__('Page cache is off')}</li>}
                </ul>
            )}
        </div>
    );
}
