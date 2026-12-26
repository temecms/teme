import { useEffect } from 'react';

/**
 * Lands on the setting an address names (#field-{key}), as Find a setting
 * and Ctrl K open one: focused, in view, and marked until the person types
 * in it or leaves it. Read again for each new address.
 */
export function useFoundField(url: string): void {
    useEffect(() => {
        const id = decodeURIComponent(window.location.hash.slice(1));

        if (!id.startsWith('field-')) {
            return;
        }

        const field = document.getElementById(id);
        let wrapper = field?.parentElement ?? null;

        while (wrapper !== null && wrapper.dataset.slot !== 'settings-field') {
            wrapper = wrapper.parentElement;
        }

        const unmark = () => wrapper?.removeAttribute('data-found');

        wrapper?.setAttribute('data-found', '');
        field?.focus({ preventScroll: true });
        field?.scrollIntoView({ block: 'center' });
        field?.addEventListener('input', unmark, { once: true });
        field?.addEventListener('blur', unmark, { once: true });

        return () => {
            unmark();
            field?.removeEventListener('input', unmark);
            field?.removeEventListener('blur', unmark);
        };
    }, [url]);
}
