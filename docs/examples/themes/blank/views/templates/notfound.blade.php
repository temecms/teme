{{-- Nothing at this address: said plainly, with a way home. The status stays 404. --}}
@extends('theme::layouts.base')

@section('main')
    <div class="wrap">
        <h1>{{ __('We couldn’t find that page') }}</h1>
        <p><a href="{{ $language->home }}">{{ __('Go to the home page') }}</a></p>
    </div>
@endsection
