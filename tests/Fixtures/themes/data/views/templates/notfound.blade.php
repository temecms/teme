<x-teme::document>
<main id="main" data-template="notfound">
@foreach ($page->latest as $item)<a data-latest="{{ $item->title }}" href="{{ $item->url }}">{{ $item->title }}</a>@endforeach
</main>
</x-teme::document>
