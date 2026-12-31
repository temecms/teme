import {
    ArrowLeft,
    ArrowRight,
    ChevronDown,
    ChevronUp,
    GripVertical,
} from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { KeyboardEvent, PointerEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export type SortableListProps<T> = {
    /** The list's name, for a screen reader. */
    label: string;
    items: T[];
    /** What tells one item from another, the same from one draw to the next. */
    itemKey: (item: T) => string;
    /** What the item is called, in its buttons and when a move is announced. */
    itemName: (item: T) => string;
    /** What stands between the handle and the arrows. */
    renderItem: (item: T, place: number) => ReactNode;
    /** What stands after the arrows, such as a switch that shows or hides the item. */
    renderEnd?: (item: T, place: number) => ReactNode;
    /** Called with every item in its new order, once for each move. */
    onReorder: (items: T[]) => void;
    /** Rows, or a grid that wraps. */
    layout?: 'rows' | 'grid';
    disabled?: boolean;
    className?: string;
};

/** A drag in progress: the order so far, and how far the item is from its place in it. */
type Drag = { key: string; order: string[]; x: number; y: number };

/** The place of an item's middle, and its box, in the list; the browser leaves a drag's own shift out of these. */
const boxOf = (element: HTMLElement) => ({
    left: element.offsetLeft,
    top: element.offsetTop,
    right: element.offsetLeft + element.offsetWidth,
    bottom: element.offsetTop + element.offsetHeight,
    x: element.offsetLeft + element.offsetWidth / 2,
    y: element.offsetTop + element.offsetHeight / 2,
});

const moved = <T,>(list: T[], from: number, to: number): T[] => {
    const next = [...list];
    next.splice(to, 0, ...next.splice(from, 1));

    return next;
};

/**
 * A list people put in order (issue 1909): dragged by its handle with a mouse
 * or a finger, moved with the arrow keys from the handle, or with the arrows
 * at each item's end. Every move is said aloud, and the focus stays on the
 * item that moved. As rows, or as a grid that wraps.
 */
export function SortableList<T>({
    label,
    items,
    itemKey,
    itemName,
    renderItem,
    renderEnd,
    onReorder,
    layout = 'rows',
    disabled = false,
    className,
}: SortableListProps<T>) {
    const list = useRef<HTMLUListElement>(null);
    const [drag, setDrag] = useState<Drag | null>(null);
    const [said, setSaid] = useState('');
    // Where the item was taken hold of, and where the pointer is now.
    const held = useRef({ x: 0, y: 0, pointerX: 0, pointerY: 0 });
    // What takes the focus once a move is drawn: the browser drops it when the item changes place.
    const focusNext = useRef<{ key: string; on: string } | null>(null);
    const grid = layout === 'grid';
    const keys = items.map(itemKey);

    const elementOf = (key: string): HTMLElement | null =>
        list.current?.querySelector<HTMLElement>(
            `:scope > [data-sortable="${CSS.escape(key)}"]`,
        ) ?? null;

    const say = (key: string, place: number) => {
        const item = items.find((each) => itemKey(each) === key);

        if (item !== undefined) {
            setSaid(
                __(':name is now :place of :total.', {
                    name: itemName(item),
                    place: place + 1,
                    total: items.length,
                }),
            );
        }
    };

    const move = (from: number, to: number, on: string) => {
        const item = items[from];

        if (disabled || item === undefined) {
            return;
        }

        if (to < 0 || to >= items.length || to === from) {
            setSaid(
                to < from || (to === from && from === 0)
                    ? __(':name is already first.', { name: itemName(item) })
                    : __(':name is already last.', { name: itemName(item) }),
            );

            return;
        }

        focusNext.current = { key: itemKey(item), on };
        say(itemKey(item), to);
        onReorder(moved(items, from, to));
    };

    useLayoutEffect(() => {
        const next = focusNext.current;

        if (next === null) {
            return;
        }

        focusNext.current = null;
        const element = elementOf(next.key);
        const button = (on: string) =>
            element?.querySelector<HTMLButtonElement>(`[data-sort="${on}"]`);
        const wanted = button(next.on);

        // At either end its arrow has nowhere to go: the handle keeps the focus.
        (wanted?.disabled === false ? wanted : button('grip'))?.focus();
    });

    /** Where the held item belongs in the order, by where its middle is. */
    const placeFor = (current: Drag, x: number, y: number): number => {
        const from = current.order.indexOf(current.key);
        const others = current.order.filter((key) => key !== current.key);

        if (!grid) {
            return others.filter((key) => {
                const other = elementOf(key);

                return other !== null && boxOf(other).y < y;
            }).length;
        }

        const own = elementOf(current.key);
        const over = others.find((key) => {
            const other = elementOf(key);

            if (other === null) {
                return false;
            }

            const box = boxOf(other);

            return (
                x >= box.left &&
                x <= box.right &&
                y >= box.top &&
                y <= box.bottom
            );
        });

        if (over === undefined || own === null) {
            return from;
        }

        const to = current.order.indexOf(over);
        const box = boxOf(elementOf(over)!);
        const sameLine = Math.abs(box.y - boxOf(own).y) < own.offsetHeight / 2;
        const rtl = getComputedStyle(own).direction === 'rtl';
        // Past its middle, so two of different widths never swap back and forth.
        const past = to > from !== rtl ? x > box.x : x < box.x;

        return !sameLine || past ? to : from;
    };

    /** The held item under the pointer, after it moved or its place did. */
    const follow = (current: Drag): Drag => {
        const own = elementOf(current.key);
        const around = list.current?.getBoundingClientRect();

        if (own === null || around === undefined) {
            return current;
        }

        const { x, y, pointerX, pointerY } = held.current;
        const left = pointerX - around.left - x;
        const top = pointerY - around.top - y;
        const to = placeFor(
            current,
            left + own.offsetWidth / 2,
            top + own.offsetHeight / 2,
        );
        const from = current.order.indexOf(current.key);

        return {
            key: current.key,
            order: to === from ? current.order : moved(current.order, from, to),
            // Rows only go up and down.
            x: grid ? left - own.offsetLeft : 0,
            y: top - own.offsetTop,
        };
    };

    // Its place changed, so how far it is from the pointer did too: measured before the browser paints.
    const order = drag?.order.join('\n');

    useLayoutEffect(() => {
        setDrag((current) => (current === null ? null : follow(current)));
        // eslint-disable-next-line react-hooks/exhaustive-deps -- only when the order changes
    }, [order]);

    const dragging = drag !== null;
    // What the listeners below use, as it is when they are called.
    const now = useRef({ drag, follow, items, itemKey, onReorder, say });

    useEffect(() => {
        now.current = { drag, follow, items, itemKey, onReorder, say };
    });

    useEffect(() => {
        if (!dragging) {
            return;
        }

        const onMove = (event: globalThis.PointerEvent) => {
            held.current.pointerX = event.clientX;
            held.current.pointerY = event.clientY;
            const current = now.current.drag;

            if (current !== null) {
                setDrag(now.current.follow(current));
                // A long list scrolls along under the item.
                elementOf(current.key)?.scrollIntoView({ block: 'nearest' });
            }
        };
        const onDrop = () => {
            const { drag: current, items: all, itemKey: keyOf } = now.current;
            setDrag(null);

            if (
                current === null ||
                current.order.join('\n') === all.map(keyOf).join('\n')
            ) {
                return;
            }

            focusNext.current = { key: current.key, on: 'grip' };
            now.current.say(current.key, current.order.indexOf(current.key));
            now.current.onReorder(
                current.order
                    .map((key) => all.find((item) => keyOf(item) === key))
                    .filter((item) => item !== undefined),
            );
        };
        const onLeave = () => setDrag(null);
        const onKey = (event: globalThis.KeyboardEvent) => {
            // Put back, and nothing around the list hears the key.
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                setDrag(null);
            }
        };

        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onDrop);
        document.addEventListener('pointercancel', onLeave);
        document.addEventListener('keydown', onKey, true);

        return () => {
            document.removeEventListener('pointermove', onMove);
            document.removeEventListener('pointerup', onDrop);
            document.removeEventListener('pointercancel', onLeave);
            document.removeEventListener('keydown', onKey, true);
        };
    }, [dragging]);

    const take = (event: PointerEvent<HTMLButtonElement>, key: string) => {
        if (disabled || event.button !== 0) {
            return;
        }

        const box = elementOf(key)?.getBoundingClientRect();

        if (box === undefined) {
            return;
        }

        // No text is selected on the way; the focus a press gives is given here instead.
        event.preventDefault();
        event.currentTarget.focus({ preventScroll: true });
        held.current = {
            x: event.clientX - box.left,
            y: event.clientY - box.top,
            pointerX: event.clientX,
            pointerY: event.clientY,
        };
        setDrag({ key, order: keys, x: 0, y: 0 });
    };

    const onKeyDown = (
        event: KeyboardEvent<HTMLButtonElement>,
        place: number,
    ) => {
        const rtl = getComputedStyle(event.currentTarget).direction === 'rtl';
        const to = {
            ArrowUp: place - 1,
            ArrowDown: place + 1,
            ArrowLeft: rtl ? place + 1 : place - 1,
            ArrowRight: rtl ? place - 1 : place + 1,
            Home: 0,
            End: items.length - 1,
        }[event.key];

        if (to !== undefined) {
            event.preventDefault();
            move(place, to, 'grip');
        }
    };

    const Earlier = grid ? ArrowLeft : ChevronUp;
    const Later = grid ? ArrowRight : ChevronDown;

    return (
        <>
            <ul
                ref={list}
                aria-label={label}
                data-slot="sortable-list"
                className={cn(
                    'relative',
                    grid ? 'flex flex-wrap gap-2' : 'grid grid-cols-1 gap-2',
                    className,
                )}
            >
                {items.map((item, place) => {
                    const key = keys[place];
                    const name = itemName(item);
                    const lifted = drag?.key === key;

                    return (
                        <li
                            key={key}
                            data-sortable={key}
                            data-lifted={lifted || undefined}
                            className={cn(
                                'border-line bg-surface flex min-w-0 items-center gap-1 rounded-md border p-1',
                                lifted &&
                                    'shadow-float z-(--z-sticky) cursor-grabbing',
                            )}
                            style={
                                drag === null
                                    ? undefined
                                    : {
                                          order: drag.order.indexOf(key),
                                          transform: lifted
                                              ? `translate(${drag.x}px, ${drag.y}px)`
                                              : undefined,
                                      }
                            }
                        >
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                data-sort="grip"
                                disabled={disabled}
                                aria-label={__(
                                    'Move :name. Place :place of :total. Use the arrow keys.',
                                    {
                                        name,
                                        place: place + 1,
                                        total: items.length,
                                    },
                                )}
                                className="text-ink-3 cursor-grab touch-none"
                                onPointerDown={(event) => take(event, key)}
                                onKeyDown={(event) => onKeyDown(event, place)}
                            >
                                <GripVertical aria-hidden="true" />
                            </Button>
                            <div className="min-w-0 flex-1">
                                {renderItem(item, place)}
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                data-sort="earlier"
                                disabled={disabled || place === 0}
                                aria-label={
                                    grid
                                        ? __('Move :name earlier', { name })
                                        : __('Move :name up', { name })
                                }
                                onClick={() =>
                                    move(place, place - 1, 'earlier')
                                }
                            >
                                <Earlier
                                    aria-hidden="true"
                                    className={cn(grid && 'rtl:rotate-180')}
                                />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                data-sort="later"
                                disabled={
                                    disabled || place === items.length - 1
                                }
                                aria-label={
                                    grid
                                        ? __('Move :name later', { name })
                                        : __('Move :name down', { name })
                                }
                                onClick={() => move(place, place + 1, 'later')}
                            >
                                <Later
                                    aria-hidden="true"
                                    className={cn(grid && 'rtl:rotate-180')}
                                />
                            </Button>
                            {renderEnd !== undefined && (
                                <div className="flex shrink-0 items-center pe-2">
                                    {renderEnd(item, place)}
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
            <p role="status" className="sr-only">
                {said}
            </p>
        </>
    );
}
