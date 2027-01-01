/**
 * Whether something on the page is a browser extension's, such as the panel
 * a password manager opens (issue 1749): it stands beside the admin and what
 * the admin itself draws over the page, never inside them. Pressing it is
 * using the extension, so it closes no dialog.
 */
export function fromAnExtension(target: EventTarget | null): boolean {
    if (!(target instanceof Element)) {
        return false;
    }

    let top: Element = target;

    while (
        top.parentElement !== null &&
        top.parentElement !== document.body &&
        top.parentElement !== document.documentElement
    ) {
        top = top.parentElement;
    }

    // Everything the admin draws over the page says its part in data-slot; toasts are inside #app.
    return (
        top !== document.body &&
        top !== document.documentElement &&
        top.id !== 'app' &&
        ![top, ...top.querySelectorAll('*')].some((part) =>
            part.hasAttribute('data-slot'),
        )
    );
}
