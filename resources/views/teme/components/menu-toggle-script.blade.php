{{--
    Core's menu-toggle script, once a page, wherever a menu-toggle is drawn; a theme's own markup for the block never replaces it. As the page loads it shows each toggle button and folds the panel it controls (aria-expanded false, hidden, data-teme-panel); a click opens or folds it. Opening moves the focus to the panel's first link or field, and closing with the button or Escape puts it back on the button. It finds buttons by data-teme-menu-toggle and panels by aria-controls, never a theme's classes. With no script every panel stays open as drawn. It is the same for every reader, so a content security policy allows it by its hash, and it stays within 1 KB compressed, which a test holds: no comments of its own, and these explanations stay here.
--}}
@pushOnce('teme-core-scripts', 'teme-menu-toggle-script')
<x-teme::inline-script name="menu-toggle">
(() => {
    const set = (button, open, back) => {
        const panel = document.getElementById(button.getAttribute('aria-controls') || '');
        if (panel === null) {
            return;
        }
        panel.setAttribute('data-teme-panel', '');
        panel.hidden = !open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        const inside = open ? panel.querySelector('a[href],button,input,select,textarea') : null;
        if (inside !== null) {
            inside.focus();
        } else if (back) {
            button.focus();
        }
    };
    document.querySelectorAll('[data-teme-menu-toggle]').forEach((button) => {
        button.hidden = false;
        set(button, false, false);
        button.addEventListener('click', () => set(button, button.getAttribute('aria-expanded') !== 'true', true));
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !(event.target instanceof Element)) {
            return;
        }
        document.querySelectorAll('[data-teme-menu-toggle][aria-expanded="true"]').forEach((button) => {
            const panel = document.getElementById(button.getAttribute('aria-controls') || '');
            if (panel !== null && (panel.contains(event.target) || button === event.target)) {
                set(button, false, true);
            }
        });
    });
})();
</x-teme::inline-script>
@endPushOnce
