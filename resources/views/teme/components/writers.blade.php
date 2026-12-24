{{-- The site's writers, from <x-teme::writers>: the theme's own view when it names one, given $writers (Writer), else a plain list of links. --}}
@if ($writers !== [])
@if ($partial !== null)
@include('theme::'.$partial, ['writers' => $writers])
@else
<ul {{ $attributes->merge(['class' => 'teme-writers']) }}>
@foreach ($writers as $writer)
<li>@if ($writer->person->url !== '')<a href="{{ $writer->person->url }}">{{ $writer->person->name }}</a>@else{{ $writer->person->name }}@endif</li>
@endforeach
</ul>
@endif
@endif
