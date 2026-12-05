{{-- A theme's region: its published content, or nothing, with what plugins place at its start and end inside it (`$start`, `$end`); what plugins place before or after it, around it, also when it's empty. A region that waits for a viewport width is a placeholder here, which core's regions script fills once, from `source`, when the viewport reaches `minWidth`, so below it nothing of the region loads. The fragment's plugin stylesheets go to the head and its plugin scripts run once, unless the page already has them. --}}
{!! $before !!}
@if ($html !== null && $minWidth !== null)
<div data-teme-region-wrap><div {{ $attributes->merge(['class' => "teme-region teme-region-{$name}"]) }} data-region="{{ $name }}" data-teme-region-min="{{ $minWidth }}" data-teme-region-src="{{ $source }}"></div></div>
@once
@push('teme-core-scripts')
<x-teme::inline-script name="regions">
(() => {
    'use strict';
    const fill = async (box) => {
        const page = await fetch(box.dataset.temeRegionSrc, { credentials: 'omit' });
        if (!page.ok) return;
        const html = document.createElement('template');
        html.innerHTML = await page.text();
        const modules = [];
        for (const assets of html.content.querySelectorAll('template[data-teme-assets]')) {
            for (const link of assets.content.querySelectorAll('link[rel="stylesheet"]')) {
                const href = new URL(link.getAttribute('href'), document.baseURI).href;
                if (![...document.querySelectorAll('link[rel="stylesheet"]')].some((had) => had.href === href)) document.head.append(link);
            }
            for (const script of assets.content.querySelectorAll('script[type="module"][src]')) modules.push(script);
            assets.remove();
        }
        for (const dead of html.content.querySelectorAll('script')) {
            const live = document.createElement('script');
            for (const { name, value } of dead.attributes) live.setAttribute(name, value);
            live.text = dead.text;
            dead.replaceWith(live);
        }
        box.replaceChildren(html.content);
        for (const dead of modules) {
            const src = new URL(dead.getAttribute('src'), document.baseURI).href;
            if ([...document.querySelectorAll('script[src]')].some((had) => had.src === src)) continue;
            const live = document.createElement('script');
            for (const { name, value } of dead.attributes) live.setAttribute(name, value);
            document.body.append(live);
        }
    };
    const start = () => {
        for (const box of document.querySelectorAll('[data-teme-region-wrap] > [data-teme-region-min]')) {
            const wide = matchMedia('(min-width: ' + box.dataset.temeRegionMin + 'px)');
            const once = () => {
                if (!wide.matches) return;
                wide.removeEventListener('change', once);
                fill(box).catch(() => {});
            };
            wide.addEventListener('change', once);
            once();
        }
    };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
</x-teme::inline-script>
@endpush
@endonce
@elseif ($html !== null)
<div {{ $attributes->merge(['class' => "teme-region teme-region-{$name}"]) }} data-region="{{ $name }}">{!! $start !!}{!! $html !!}{!! $end !!}</div>
@elseif ($undeclared)
<div data-teme-undeclared-region="{{ $name }}">The theme uses a region "{{ $name }}" that its manifest doesn't declare.</div>
@endif
{!! $after !!}
