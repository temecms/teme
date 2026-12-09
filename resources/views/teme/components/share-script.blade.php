{{--
    Core's share script, once a page, wherever a share is drawn. It swaps each share's plain link for its button; the button opens the browser's share sheet (navigator.share) with the page's title and the link's address, and where there is none copies the address (navigator.clipboard) and says so in the share's status line. Closing the sheet is not an error. With no script, or where neither exists, the plain link stays. It is the same for every reader, and stays within 1 KB compressed, which a test holds: no comments of its own.
--}}
@pushOnce('teme-core-scripts', 'teme-share-script')
<x-teme::inline-script name="share">
(() => {
    document.querySelectorAll('[data-teme-share]').forEach((box) => {
        const link = box.querySelector('a');
        const button = box.querySelector('button');
        const status = box.querySelector('[role=status]');
        if (!navigator.share && !(navigator.clipboard && navigator.clipboard.writeText)) {
            return;
        }
        link.hidden = true;
        button.hidden = false;
        button.addEventListener('click', async () => {
            try {
                if (navigator.share) {
                    await navigator.share({ title: box.dataset.title, url: link.href });
                } else {
                    await navigator.clipboard.writeText(link.href);
                    status.textContent = box.dataset.copied;
                }
            } catch (failure) {}
        });
    });
})();
</x-teme::inline-script>
@endPushOnce
