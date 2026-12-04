{{-- What plugins place just before or after an article's title, each cleaned. --}}
@foreach ($html as $markup)
<div class="teme-around-title">{!! $markup !!}</div>
@endforeach
