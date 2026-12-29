{{-- The search page, at /?s=: the form prefilled and each result as a card. --}}
@extends('theme::layouts.base')

@section('main')
    <div class="wrap">
        <h1>{{ $page->subject?->title }}</h1>
        <form role="search" action="{{ $language->home }}" method="get">
            <label>{{ __('Search') }} <input name="s" type="search" value="{{ $page->search?->query ?? '' }}"></label>
            <button type="submit">{{ __('Search') }}</button>
        </form>

        @if ($page->search === null || $page->search->empty)
            <p>{{ __('Type a word or two to search the site.') }}</p>
        @elseif ($page->search->results === [])
            <p role="status">{{ __('Nothing matched “:query”. Try fewer words, or check the spelling.', ['query' => $page->search->query]) }}</p>
        @else
            @foreach ($page->search->results as $result)
                @include('theme::partials.card', ['item' => $result->item])
                <x-teme::between-items :after="$loop->iteration" :last="$loop->last" />
            @endforeach
            @include('theme::partials.pagination', ['pagination' => $page->pagination])
        @endif
    </div>
@endsection
