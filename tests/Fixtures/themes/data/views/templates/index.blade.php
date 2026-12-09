<x-teme::document>
<main id="main" data-template="index" data-feed="{{ $site->feedUrl }}">
@foreach ($navigation as $slot => $menu)
    @foreach (($menu ?? []) as $item)<a data-network="{{ $item['network'] ?? 'none' }}" href="{{ $item['url'] }}">{{ $item['label'] }}</a>@endforeach
@endforeach
@foreach (array_filter([$page->lead, ...$page->feed->items]) as $item)
    <article data-title="{{ $item->title }}">@foreach ($item->tags as $tag)<a data-tag="{{ $tag->name }}" href="{{ $tag->url }}">{{ $tag->name }}</a>@endforeach</article>
@endforeach
</main>
</x-teme::document>
