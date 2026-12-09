{{-- Light, dark or system. Hidden until core's script shows it; drawn only where the theme leaves the scheme to the reader. --}}
@if ($offered)
<div role="group" aria-label="{{ __('Colour scheme') }}" hidden data-teme-scheme-switch {{ $attributes }}>
    <button type="button" data-teme-scheme="light" aria-pressed="false">{{ __('Light') }}</button>
    <button type="button" data-teme-scheme="dark" aria-pressed="false">{{ __('Dark') }}</button>
    <button type="button" data-teme-scheme="auto" aria-pressed="false">{{ __('System') }}</button>
</div>
@endif
