{{-- A listing's pages, given $pagination: Previous and Next, which core works out. --}}
@if ($pagination->previous !== null || $pagination->next !== null)
    <nav class="pagination" aria-label="{{ __('Pages') }}">
        <ol>
            @if ($pagination->previous !== null)
                <li><a href="{{ $pagination->previous }}" rel="prev">{{ __('Previous') }}</a></li>
            @endif
            @if ($pagination->next !== null)
                <li><a href="{{ $pagination->next }}" rel="next">{{ __('Next') }}</a></li>
            @endif
        </ol>
    </nav>
@endif
