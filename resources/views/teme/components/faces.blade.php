{{-- The pictures of the people a byline names, from <x-teme::faces>, or their initials. Hidden from screen readers: the names stand beside them. Its few styles go to the head once, only on a page that draws one, in core's layer, below the theme's. They overlap a little, never over the initials beside them. --}}
@if ($faces !== [])
@pushOnce('teme-head', 'teme-faces')
<style>@layer teme.core{.teme-faces{display:inline-flex;flex:none;vertical-align:middle}.teme-face{display:grid;place-items:center;flex:none;box-sizing:border-box;inline-size:var(--teme-face);block-size:var(--teme-face);overflow:hidden;border-radius:50%;object-fit:cover;background:color-mix(in oklab,var(--teme-accent,#555555) 22%,var(--teme-base,#ffffff));color:var(--teme-contrast,#111111);font:600 calc(var(--teme-face)*.35)/1 system-ui,sans-serif}.teme-face+.teme-face{margin-inline-start:calc(var(--teme-face)*-.15);box-shadow:0 0 0 2px var(--teme-base,#ffffff)}}</style>
@endPushOnce
<span class="teme-faces" style="--teme-face:{{ $size }}px" aria-hidden="true">@foreach ($faces as $face)@if ($face['url'] !== null)<img class="teme-face" src="{{ $face['url'] }}" alt="" width="{{ $size }}" height="{{ $size }}" decoding="async">@else<span class="teme-face" data-hue="{{ $face['hue'] }}">{{ $face['initials'] }}</span>@endif @endforeach</span>
@endif
