{{-- The site's name, a heading only on the home page so every page has one <h1>, and the menu shown at the "primary" place. --}}
<header class="site-header">
    <div class="wrap">
        @if ($isFront)
            <h1 class="site-title"><a href="{{ $language->home }}">{{ $site->name }}</a></h1>
        @else
            <p class="site-title"><a href="{{ $language->home }}">{{ $site->name }}</a></p>
        @endif
        <x-teme::navigation slot="primary" :label="__('Primary')" />
    </div>
</header>
