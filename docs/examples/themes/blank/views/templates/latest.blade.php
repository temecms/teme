{{-- The latest posts, at the site's address or the posts page's: the lead and the pinned posts, then the feed. --}}
@extends('theme::layouts.base')

@section('main')
    <div class="wrap">
        @if (! $isFront && $page->feed->subject !== null)
            <h1>{{ $page->feed->subject->title }}</h1>
        @endif

        @if ($page->lead !== null)
            @include('theme::partials.card', ['item' => $page->lead])
        @endif
        @foreach ($page->featured as $item)
            @include('theme::partials.card', ['item' => $item])
        @endforeach
        @foreach ($page->feed->items as $item)
            @include('theme::partials.card', ['item' => $item])
            <x-teme::between-items :after="$loop->iteration" :last="$loop->last" />
        @endforeach

        @include('theme::partials.pagination', ['pagination' => $page->feed->pagination])
    </div>
@endsection
