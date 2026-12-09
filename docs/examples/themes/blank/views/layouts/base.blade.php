{{-- Every page's frame: core's document, the header, the page's one <main>, and the footer. <x-teme::document> writes the <html>, the head, the skip link and your stylesheet's tag. --}}
<x-teme::document>
    @include('theme::partials.site-header')
    <main id="main" class="site-main" tabindex="-1">
        @yield('main')
    </main>
    @include('theme::partials.site-footer')
</x-teme::document>
