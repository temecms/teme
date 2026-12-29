{{-- The site's name as a link home, with its tagline; or its logo (issue 22), the alt text the site's name, with the name and tagline beside it only when the theme's setting asks, the logo then decorative so the name isn't read twice. --}}
@php($logo = $site->logo)
@if ($logo === null)
<a href="{{ $language->home }}"><span>{{ $site->name }}</span>@if ($site->tagline !== '')<span class="site-tagline">{{ $site->tagline }}</span>@endif</a>
@else
@php($named = (bool) ($themeSettings['show_name_with_logo'] ?? false))
<a href="{{ $language->home }}" class="site-brand"><x-teme::image :id="$logo->id" context="logo" :alt="$logo->alt" :decorative="$named" class="site-logo" />@if ($named)<span class="site-name"><span>{{ $site->name }}</span>@if ($site->tagline !== '')<span class="site-tagline">{{ $site->tagline }}</span>@endif</span>@endif</a>
@endif
