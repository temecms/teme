import { Link } from '@inertiajs/react';
import { Count } from '@/components/patterns/in-page-nav';

type SideNavItem = {
    href: string;
    label: string;
    count?: number;
    counting?: boolean;
    current?: boolean;
    group?: string | null;
};

/**
 * A place's pages as a list at its side, from 1024px (issue 1186): those
 * under no heading first, then each heading with its own, in the order they
 * come; the current one marked, a count after its label. Below that width
 * the place draws them as InPageNav.
 */
export function SideNav({
    label,
    items,
}: {
    label: string;
    items: SideNavItem[];
}) {
    const headings = [...new Set(items.map((item) => item.group ?? ''))].sort(
        (one, other) => Number(one !== '') - Number(other !== ''),
    );

    return (
        <nav
            aria-label={label}
            data-slot="side-nav"
            className="grid w-48 shrink-0 content-start gap-4 max-lg:hidden lg:sticky lg:top-4"
        >
            {headings.map((heading) => (
                <div key={heading} className="grid gap-0.5">
                    {heading !== '' && (
                        <h2 className="text-caption text-ink-3 px-3 pb-1 font-semibold">
                            {heading}
                        </h2>
                    )}
                    <ul className="grid gap-0.5">
                        {items
                            .filter((item) => (item.group ?? '') === heading)
                            .map((item) => (
                                <li key={item.href}>
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            item.current ? 'page' : undefined
                                        }
                                        className="text-body text-ink-2 hover:bg-surface-3 hover:text-ink aria-[current=page]:bg-accent-soft aria-[current=page]:text-on-accent-soft focus-visible:outline-ring flex min-h-(--ctl-h) items-center justify-between gap-2 rounded-md px-3 font-medium focus-visible:outline-2 focus-visible:-outline-offset-2"
                                    >
                                        <span className="min-w-0 break-words">
                                            {item.label}
                                        </span>
                                        <Count
                                            count={item.count}
                                            counting={item.counting}
                                        />
                                    </Link>
                                </li>
                            ))}
                    </ul>
                </div>
            ))}
        </nav>
    );
}
