{{-- An item: a post or a page. The title, the byline, the featured picture and the body, which core has drawn into $page->bodyHtml. --}}
@extends('theme::layouts.base')

@section('main')
    <article class="wrap">
        <header>
            <x-teme::around-title where="before" />
            @if ($isFront)
                <h2>{{ $page->title }}</h2>
            @else
                <h1>{{ $page->title }}</h1>
            @endif
            <x-teme::around-title where="after" />
            <p class="meta">
                @if ($page->authors !== []){{ __('By') }} {{ collect($page->authors)->pluck('name')->join(', ') }} · @endif
                <time datetime="{{ $page->published->format(DATE_ATOM) }}">{{ $page->publishedText }}</time>
            </p>
        </header>

        @if ($page->lead !== null && $page->leadIsFeatured)
            <x-teme::image :id="$page->lead->id" context="content" :priority="true" :alt="$page->lead->alt" :decorative="$page->lead->decorative" />
        @endif

        <div class="prose">{!! $page->bodyHtml !!}</div>
    </article>
@endsection
