{{-- One listed item, given $item (a ListingItem): its picture, title as a link, standfirst and byline. --}}
<article class="card">
    @if ($item->image !== null)
        <x-teme::image :id="$item->image->id" context="card" :decorative="true" />
    @endif
    <h2 class="card-title">@if ($item->url !== '')<a href="{{ $item->url }}">{{ $item->title }}</a>@else{{ $item->title }}@endif</h2>
    @if ($item->standfirst !== null && $item->standfirst !== '')
        <p>{{ $item->standfirst }}</p>
    @endif
    <p class="meta">
        @if ($item->authors !== []){{ __('By') }} {{ collect($item->authors)->pluck('name')->join(', ') }} · @endif
        <time datetime="{{ $item->published->format(DATE_ATOM) }}">{{ $item->publishedText }}</time>
    </p>
</article>
