import type { CSSProperties, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Home's panel grid: 12 columns, gap 16, in source order so the screen, reading and
 * keyboard orders agree. A panel spans 4, 6, 8 or 12 by size from 1024;
 * from 768 to 1023 small and medium span 6, large and full 12; under 768
 * every panel spans 12.
 */
export function PanelGrid({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            data-test="home-grid"
            className={cn('grid grid-cols-12 gap-4', className)}
        >
            {children}
        </div>
    );
}

/** Tailwind span classes for a panel size across the three breakpoints. */
export function panelSpanClass(
    size: 'small' | 'medium' | 'large' | 'full',
): string {
    switch (size) {
        case 'small':
            return 'col-span-12 md:col-span-6 lg:col-span-4';
        case 'medium':
            return 'col-span-12 md:col-span-6 lg:col-span-6';
        case 'large':
            return 'col-span-12 lg:col-span-8';
        case 'full':
            return 'col-span-12';
    }
}

/**
 * Home's two columns from 1100 (issue 1900): what matters most in the wide
 * one, small panels at the side, each as tall as what it holds. Narrower,
 * the side's panels come after the others, two across from 768.
 */
export function HomeColumns({
    main,
    side,
}: {
    main: ReactNode;
    side: ReactNode;
}) {
    return (
        <div
            data-test="home-columns"
            style={{ '--home-cols': 'minmax(0, 1fr) 20rem' } as CSSProperties}
            className="mb-8 grid grid-cols-[minmax(0,1fr)] items-start gap-4 min-[1100px]:grid-cols-(--home-cols)"
        >
            <div
                data-column="main"
                className="grid grid-cols-2 items-start gap-4"
            >
                {main}
            </div>
            <div
                data-column="side"
                className="grid grid-cols-[minmax(0,1fr)] items-start gap-4 md:max-[1100px]:grid-cols-2"
            >
                {side}
            </div>
        </div>
    );
}

/** Where a panel stands in its column: a medium one takes half of the wide column from 768. */
export function columnSpanClass(
    size: 'small' | 'medium' | 'large' | 'full',
): string {
    switch (size) {
        case 'small':
            return 'min-w-0';
        case 'medium':
            return 'col-span-2 min-w-0 md:col-span-1';
        default:
            return 'col-span-2 min-w-0';
    }
}
