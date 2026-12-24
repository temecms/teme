import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

/**
 * A card that is one button: a thing to look at closer, such as a plugin in
 * the directory. Its content is phrasing only, as a button's is.
 */
export function ChoiceCard({ className, ...props }: ComponentProps<'button'>) {
    return (
        <button
            type="button"
            className={cn(
                'bg-surface shadow-raised hover:bg-surface-2 focus-visible:outline-ring grid h-full w-full cursor-pointer content-start gap-3 rounded-lg p-5 text-start transition-[background-color] duration-(--dur-1) ease-(--ease) focus-visible:outline-2 focus-visible:outline-offset-2',
                className,
            )}
            {...props}
        />
    );
}
