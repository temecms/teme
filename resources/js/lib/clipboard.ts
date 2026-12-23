/**
 * Copying, on any site: browsers offer their clipboard only over https and
 * on localhost, so a site on plain http copies the older way (issue 1315).
 */

/** Puts $text on the clipboard; rejects when the browser won't. */
export async function copyText(text: string): Promise<void> {
    if (navigator.clipboard !== undefined) {
        await navigator.clipboard.writeText(text);

        return;
    }

    const before = document.activeElement;
    const area = document.createElement('textarea');
    area.value = text;
    area.readOnly = true;
    area.setAttribute('aria-hidden', 'true');
    area.className = 'sr-only';
    // Inside the open dialog, which takes focus back from anything outside it.
    (before?.closest('[role="dialog"]') ?? document.body).append(area);

    try {
        area.select();

        if (!document.execCommand('copy')) {
            throw new Error('The browser did not copy.');
        }
    } finally {
        area.remove();

        if (before instanceof HTMLElement) {
            before.focus();
        }
    }
}
