{{-- A real link to the listing's next page; with core's script it adds that page's items in place. A template inside it, with data-teme-field marks, draws each item the theme's way. --}}
@if ($next !== null)
<div data-teme-load-more data-list="{{ $list }}" data-loaded="{{ __(':count more loaded') }}" data-failed="{{ __('The next page could not be loaded') }}" {{ $attributes }}>
    <a href="{{ $next }}" rel="next">{{ $words() }}</a>
    {{ $slot }}
    <p role="status" class="teme-sr-only"></p>
</div>
@endif
