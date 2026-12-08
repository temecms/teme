{{-- One visible field a comment-check plugin adds to the form, in core's own field styles: a checkbox in the style of core's remember line, or a short text in the style of core's other fields, with its error when the form comes back refused. Included, not a component: it reads $field, and the form's $form. --}}
@php
    $id = 'c-'.$field['name'];
    $fieldError = collect($form->errors)->first(fn (array $candidate): bool => $candidate['field'] === 'extra.'.$field['name']);
    $value = $form->values[$field['name']] ?? '';
@endphp
<div class="{{ $field['kind'] === 'checkbox' ? 'teme-remember' : 'teme-field' }} teme-extra-field">
    @if ($field['kind'] === 'checkbox')
        @if ($fieldError !== null)
            <p class="teme-error" id="{{ $id }}-error"><span class="teme-sr-only">{{ __('Error:') }} </span>{{ $fieldError['message'] }}</p>
        @endif
        <label for="{{ $id }}"><input id="{{ $id }}" type="checkbox" name="{{ $field['name'] }}" value="1" @checked($value === '1') @if ($field['required']) required @endif @if ($fieldError !== null) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif> {{ $field['label'] }}@unless ($field['required']) <span class="teme-optional">{{ __('(optional)') }}</span>@endunless</label>
    @else
        <label for="{{ $id }}">{{ $field['label'] }}@unless ($field['required']) <span class="teme-optional">{{ __('(optional)') }}</span>@endunless</label>
        @if ($fieldError !== null)
            <p class="teme-error" id="{{ $id }}-error"><span class="teme-sr-only">{{ __('Error:') }} </span>{{ $fieldError['message'] }}</p>
        @endif
        <input id="{{ $id }}" name="{{ $field['name'] }}" type="text" maxlength="200" value="{{ $value }}" data-width="name" @if ($field['required']) required @endif @if ($fieldError !== null) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
    @endif
</div>
