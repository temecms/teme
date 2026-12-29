{{--
    Core's search-suggestions script, once a page, wherever a search-overlay is drawn. After a short pause in typing it asks the suggestions address (/_teme/suggest) for the field's text and writes the answer into the form's listbox as options (plain text with the address in data-url, so no link sits inside an option); ArrowDown and ArrowUp move through them (aria-activedescendant, the focus stays in the field), Enter, or a click, follows the chosen one and otherwise searches as a plain form does, and Escape, a click elsewhere or leaving the form closes the list and drops an answer still on its way. A status line says how many came. It writes titles with textContent, never as HTML. With no script, or a failed request, the form is the ordinary search. It is the same for every reader, and stays within 1.5 KB compressed, which a test holds: no comments of its own.
--}}
@pushOnce('teme-core-scripts', 'teme-search-overlay-script')
<x-teme::inline-script name="search-overlay">
(() => {
    document.querySelectorAll('[data-teme-search]').forEach((form) => {
        const input = form.querySelector('input');
        const list = form.querySelector('[role=listbox]');
        const status = form.querySelector('[role=status]');
        let timer;
        let active = -1;
        let latest = 0;
        const close = () => {
            clearTimeout(timer);
            latest++;
            list.hidden = true;
            list.replaceChildren();
            active = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        };
        const mark = (at) => {
            const options = list.children;
            active = (at + options.length) % options.length;
            Array.from(options).forEach((option, index) => option.setAttribute('aria-selected', index === active ? 'true' : 'false'));
            input.setAttribute('aria-activedescendant', options[active].id);
        };
        input.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const query = input.value.trim();
                const mine = ++latest;
                if (query.length < Number(form.dataset.least)) {
                    close();
                    return;
                }
                try {
                    const response = await fetch(form.dataset.suggest + '?q=' + encodeURIComponent(query) + '&lang=' + encodeURIComponent(form.dataset.lang));
                    const answer = await response.json();
                    if (mine !== latest) {
                        return;
                    }
                    list.replaceChildren(...answer.items.map((item, index) => {
                        const option = document.createElement('li');
                        option.id = list.id + '-' + index;
                        option.setAttribute('role', 'option');
                        option.setAttribute('aria-selected', 'false');
                        option.dataset.url = item.url;
                        option.textContent = item.title;
                        return option;
                    }));
                    active = -1;
                    list.hidden = answer.items.length === 0;
                    input.setAttribute('aria-expanded', answer.items.length === 0 ? 'false' : 'true');
                    input.removeAttribute('aria-activedescendant');
                    status.textContent = answer.items.length === 0 ? form.dataset.none : form.dataset.found.replace(':count', answer.items.length);
                } catch (failure) {
                    if (mine === latest) {
                        close();
                    }
                }
            }, 200);
        });
        input.addEventListener('keydown', (event) => {
            if (list.hidden) {
                return;
            }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                mark(event.key === 'ArrowDown' ? active + 1 : active < 0 ? -1 : active - 1);
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                location.assign(list.children[active].dataset.url);
            }
        });
        form.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !list.hidden) {
                event.preventDefault();
                close();
            }
        });
        list.addEventListener('click', (event) => {
            const option = event.target instanceof Element ? event.target.closest('[role=option]') : null;
            if (option !== null) {
                location.assign(option.dataset.url);
            }
        });
        form.addEventListener('focusout', (event) => {
            if (event.relatedTarget !== null && !form.contains(event.relatedTarget)) {
                close();
            }
        });
        document.addEventListener('click', (event) => {
            if (!form.contains(event.target)) {
                close();
            }
        });
    });
})();
</x-teme::inline-script>
@endPushOnce
