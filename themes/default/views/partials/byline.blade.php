{{-- Who wrote it and when, given $authors, $published and $publishedText; "Updated" and the reading time only when given, and the writers' pictures only when $faces gives them a size. --}}
@php($withFaces = ($faces ?? 0) > 0 && $authors !== [])
@if ($withFaces)
<span class="with-faces"><x-teme::faces :people="$authors" :size="$faces" /><span>
@endif
@if ($authors !== [])
    {{ __('By') }} <x-teme::people :people="$authors" /> ·
@endif
<time datetime="{{ $published->format(DATE_ATOM) }}">{{ $publishedText }}</time>
@if (($updated ?? null) !== null && ($updatedText ?? null) !== null)
    · <span>{{ __('Updated') }} <time datetime="{{ $updated->format(DATE_ATOM) }}">{{ $updatedText }}</time></span>
@endif
@if (($readingMinutes ?? null) !== null)
    · <span>{{ trans_choice(':count min read', $readingMinutes, ['count' => $readingMinutes]) }}</span>
@endif
@if ($withFaces)
</span></span>
@endif
