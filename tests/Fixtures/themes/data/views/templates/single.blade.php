<x-teme::document>
<main id="main" data-template="single">
<h1>{{ $page->title }}</h1>
@foreach ($page->authors as $author)<span data-author="{{ $author->name }}" data-picture="{{ $author->picture['url'] ?? 'none' }}" data-picture-alt="{{ $author->picture['alt'] ?? '' }}"></span>@endforeach
</main>
</x-teme::document>
