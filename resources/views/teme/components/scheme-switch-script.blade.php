{{--
    Core's colour-scheme script, once a page, wherever a scheme-switch is drawn and the theme's color_scheme is auto. It shows each switch and marks the button for the stored choice (aria-pressed); a click stores light or dark in the browser's localStorage under teme-scheme, or forgets it for system, and sets data-scheme on the html element to match (auto for system). A small head script, written beside it, applies the stored choice before the page paints so nothing flashes. It names nothing of the reader's but what the browser keeps, so a stored page stays shared. With no script the switch is not drawn and the reader's system decides. It stays within 1 KB compressed, which a test holds: no comments of its own.
--}}
@if (app(\App\Domain\Design\SiteDesign::class)->scheme() === 'auto')
@pushOnce('teme-head', 'teme-scheme-head')
<x-teme::inline-script name="scheme">
(() => {
    try {
        const stored = localStorage.getItem('teme-scheme');
        if (stored === 'light' || stored === 'dark') {
            document.documentElement.setAttribute('data-scheme', stored);
        }
    } catch (failure) {}
})();
</x-teme::inline-script>
@endPushOnce
@pushOnce('teme-core-scripts', 'teme-scheme-switch-script')
<x-teme::inline-script name="scheme-switch">
(() => {
    const root = document.documentElement;
    let stored = 'auto';
    try {
        stored = localStorage.getItem('teme-scheme') || 'auto';
    } catch (failure) {}
    const show = () => document.querySelectorAll('[data-teme-scheme]').forEach((button) => {
        button.setAttribute('aria-pressed', button.dataset.temeScheme === stored ? 'true' : 'false');
    });
    document.querySelectorAll('[data-teme-scheme-switch]').forEach((group) => {
        group.hidden = false;
        group.addEventListener('click', (event) => {
            const button = event.target instanceof Element ? event.target.closest('[data-teme-scheme]') : null;
            if (button === null) {
                return;
            }
            stored = button.dataset.temeScheme;
            root.setAttribute('data-scheme', stored);
            try {
                stored === 'auto' ? localStorage.removeItem('teme-scheme') : localStorage.setItem('teme-scheme', stored);
            } catch (failure) {}
            show();
        });
    });
    show();
})();
</x-teme::inline-script>
@endPushOnce
@endif
