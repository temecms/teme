{{-- A button that opens and folds the panel it controls. Hidden until core's script shows it, so with no script the panel is simply there. --}}
<button type="button" hidden data-teme-menu-toggle aria-expanded="true" aria-controls="{{ $controls }}" {{ $attributes }}>{{ $words() }}</button>
