{{-- A plain link to the page; with core's script, a button for the share sheet, or one that copies the link. --}}
<span data-teme-share data-title="{{ $title }}" data-copied="{{ __('Link copied') }}" {{ $attributes }}>
    <a href="{{ $url }}">{{ $words() }}</a>
    <button type="button" hidden>{{ $words() }}</button>
    <span role="status" class="teme-sr-only"></span>
</span>
