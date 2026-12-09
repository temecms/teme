{{-- A plain GET search that, with core's script, lists suggestions in a listbox. --}}
<form role="search" action="{{ $action }}" method="get" data-teme-search data-suggest="{{ $suggestions }}" data-lang="{{ $language }}" data-least="{{ $least() }}" data-found="{{ __(':count suggestions') }}" data-none="{{ __('No suggestions') }}" {{ $attributes }}>
    <label for="{{ $id }}">{{ __('Search') }}</label>
    <input id="{{ $id }}" name="s" type="search" value="{{ $value }}" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-list">
    <button type="submit">{{ __('Search') }}</button>
    <ul id="{{ $id }}-list" role="listbox" aria-label="{{ __('Suggestions') }}" data-teme-panel hidden></ul>
    <p role="status" class="teme-sr-only"></p>
</form>
