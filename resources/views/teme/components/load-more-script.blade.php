{{--
    Core's load-more script, once a page, wherever a load-more is drawn. A click on its link fetches the next page as JSON (format=json added to the link's own address), adds each item to the list the block names, moves the focus to the first new item, says in the block's status line how many were added, and points the link at the page after, or removes the link when there is none, leaving the status line so its last count is still announced. A click while a page is on its way does nothing. Each item is drawn from the template inside the block when it has one, filling the marks data-teme-field title, url (href), standfirst, published and image (the image's own markup); else as a link in a list item. Titles are written with textContent, never as HTML. If anything fails the link is followed as a link, so the next page is always reachable. It is the same for every reader, and stays within 1.5 KB compressed, which a test holds: no comments of its own.
--}}
@pushOnce('teme-core-scripts', 'teme-load-more-script')
<x-teme::inline-script name="load-more">
(() => {
    document.querySelectorAll('[data-teme-load-more]').forEach((box) => {
        const link = box.querySelector('a');
        const status = box.querySelector('[role=status]');
        const template = box.querySelector('template');
        link.addEventListener('click', async (event) => {
            const list = document.getElementById(box.dataset.list || '');
            if (list === null) {
                return;
            }
            event.preventDefault();
            if (link.ariaDisabled === 'true') {
                return;
            }
            link.ariaDisabled = 'true';
            try {
                const url = new URL(link.href, location.href);
                url.searchParams.set('format', 'json');
                const response = await fetch(url);
                const page = await response.json();
                const added = page.items.map((item) => {
                    const node = template === null ? document.createElement('li') : template.content.firstElementChild.cloneNode(true);
                    if (template === null) {
                        const anchor = document.createElement('a');
                        anchor.href = item.url;
                        anchor.textContent = item.title;
                        node.append(anchor);
                    }
                    node.querySelectorAll('[data-teme-field]').forEach((mark) => {
                        const field = mark.dataset.temeField;
                        if (field === 'url') {
                            mark.href = item.url;
                        } else if (field === 'image') {
                            mark.innerHTML = item.image === null ? '' : item.image.html;
                        } else {
                            mark.textContent = (field === 'published' ? item.publishedText : item[field]) || '';
                        }
                    });
                    return node;
                });
                list.append(...added);
                if (added.length > 0) {
                    added[0].tabIndex = -1;
                    added[0].focus();
                }
                status.textContent = box.dataset.loaded.replace(':count', added.length);
                if (page.pagination.next === null) {
                    link.remove();
                } else {
                    link.href = page.pagination.next.replace(/[?&]format=json$/, '');
                    link.ariaDisabled = null;
                }
            } catch (failure) {
                location.href = link.href;
            }
        });
    });
})();
</x-teme::inline-script>
@endPushOnce
