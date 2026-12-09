{{-- The floor every theme has: any kind of page may land here, with any view model, so it reads nothing from $page. --}}
@extends('theme::layouts.base')

@section('main')
    <div class="wrap">
        <p>{{ __('This page has no template of its own.') }}</p>
    </div>
@endsection
