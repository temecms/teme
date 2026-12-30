{{-- Who wrote it and when, given $authors, $published and $publishedText; "Updated" and the reading time only when given. --}}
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
