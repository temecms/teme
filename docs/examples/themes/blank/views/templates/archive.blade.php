{{-- A category, tag, author or date, titled by its subject, then its items. --}}
@extends('theme::layouts.base')

@section('main')
    <div class="wrap">
        <h1>{{ $page->subject?->title }}</h1>
        @if (($page->subject?->description ?? '') !== '')
            <p>{{ $page->subject->description }}</p>
        @endif

        @forelse ($page->items as $item)
            @include('theme::partials.card', ['item' => $item])
            <x-teme::between-items :after="$loop->iteration" :last="$loop->last" />
        @empty
            <p>{{ __('Nothing here yet.') }}</p>
        @endforelse

        @include('theme::partials.pagination', ['pagination' => $page->pagination])
    </div>
@endsection
