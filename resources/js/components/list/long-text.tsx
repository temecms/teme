import { useLayoutEffect, useRef, useState } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** What to do when an element's size changes: one observer for every text on the page. */
const watched = new WeakMap<Element, () => void>();
let observer: ResizeObserver | null = null;

function watch(element: Element, onSize: () => void): () => void {
    observer ??= new ResizeObserver((entries) => {
        for (const entry of entries) {
            watched.get(entry.target)?.();
        }
    });
    watched.set(element, onSize);
    observer.observe(element);

    return () => {
        watched.delete(element);
        observer?.unobserve(element);
    };
}

/**
 * Text of any length in a list (issue 2010): two lines at most, also inside
 * a long word or address, then "…", with the whole of it on hover, on focus
 * or with a tap. A screen reader has it all from the start. `plain` is for
 * text inside a link or a button, which has the focus and the tap already.
 */
export function LongText({
    children,
    className,
    plain = false,
}: {
    children: string | number;
    className?: string;
    plain?: boolean;
}) {
    const ref = useRef<HTMLSpanElement>(null);
    const [cut, setCut] = useState(false);
    const [open, setOpen] = useState(false);

    useLayoutEffect(() => {
        const element = ref.current;

        if (element === null) {
            return;
        }

        // A pixel or two more is a letter's tail, not a line.
        const measure = () =>
            setCut(element.scrollHeight > element.clientHeight + 2);
        measure();

        return watch(element, measure);
    }, [children]);

    const text = (
        <span
            ref={ref}
            data-slot="long-text"
            data-cut={cut || undefined}
            className={cn(
                'line-clamp-2 rounded-sm wrap-anywhere whitespace-normal',
                cut &&
                    !plain &&
                    'focus-visible:outline-ring cursor-help focus-visible:outline-2 focus-visible:outline-offset-2',
                className,
            )}
            {...(cut && !plain
                ? {
                      role: 'button',
                      tabIndex: 0,
                      'aria-label': __(':text. Show all of it', {
                          text: String(children),
                      }),
                  }
                : {})}
        >
            {children}
        </span>
    );

    const asleep = plain || !cut;

    // The same tree whether it is cut or not: another one would replace the text, and its size would no longer be watched.
    return (
        <Tooltip open={cut && open} onOpenChange={setOpen}>
            <TooltipTrigger
                asChild
                // A press closes a tooltip by itself; here a tap is how a phone opens it.
                onPointerDown={asleep ? undefined : (e) => e.preventDefault()}
                onClick={
                    asleep
                        ? undefined
                        : (event) => {
                              event.preventDefault();
                              setOpen(true);
                          }
                }
                onKeyDown={
                    asleep
                        ? undefined
                        : (event) => {
                              if (event.key === 'Enter' || event.key === ' ') {
                                  event.preventDefault();
                                  setOpen(true);
                              }
                          }
                }
            >
                {text}
            </TooltipTrigger>
            <TooltipContent className="font-normal wrap-anywhere">
                {children}
            </TooltipContent>
        </Tooltip>
    );
}
