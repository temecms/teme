import { useCallback, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';

/**
 * What it holds at a phone's width, 390px (issue 1789): in a frame of its
 * own, so what Teme draws differently on a phone is drawn that way here too.
 * The frame takes the admin's styles and its light or dark from this page.
 */
export function PhoneFrame({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const [body, setBody] = useState<HTMLElement | null>(null);
    const [height, setHeight] = useState(480);

    const ready = useCallback((frame: HTMLIFrameElement | null) => {
        const inside = frame?.contentDocument;

        if (!inside) {
            setBody(null);

            return;
        }

        for (const sheet of document.head.querySelectorAll(
            'link[rel="stylesheet"], style',
        )) {
            inside.head.append(inside.importNode(sheet, true));
        }

        for (const name of ['class', 'style', 'lang', 'dir', 'data-theme']) {
            const value = document.documentElement.getAttribute(name);

            if (value !== null) {
                inside.documentElement.setAttribute(name, value);
            }
        }

        inside.title = 'Teme';
        inside.body.className = document.body.className;

        // As tall as what it holds, so nothing scrolls inside it.
        const watch = new ResizeObserver(() =>
            setHeight(Math.max(120, inside.body.scrollHeight)),
        );
        watch.observe(inside.body);
        setBody(inside.body);

        return () => watch.disconnect();
    }, []);

    return (
        <iframe
            ref={ready}
            title={title}
            data-test="phone-frame"
            width={390}
            height={height}
            className="mx-auto block max-w-full border-0"
        >
            {body !== null && createPortal(children, body)}
        </iframe>
    );
}
