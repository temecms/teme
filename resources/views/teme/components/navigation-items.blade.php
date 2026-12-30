{{-- One level of a menu, and the levels under it. A heading is a button that opens the list after it, which it names by id; the list is drawn open, so its items are there with no script, and core's menu script folds it. A link and its sub-items are drawn as before. An item the page is inside, and isn't, has data-teme-inside; one with an icon has it before its words where the theme says it draws icons ($icons). --}}
@if (($listId ?? null) !== null)
<ul id="{{ $listId }}" data-teme-submenu>
@else
<ul>
@endif
@foreach ($items as $item)
@php($place = ($idBase ?? 'teme-menu').'-'.$loop->iteration)
@if ($item['heading'] ?? false)
<li><button type="button" data-teme-heading aria-expanded="true" aria-controls="{{ $place }}"{!! ($item['inside'] ?? false) ? ' data-teme-inside' : '' !!}>@if (($icons ?? false) && ($item['icon'] ?? null) !== null)<x-teme::icon :name="$item['icon']" />@endif{{ $item['label'] }}</button>
@include('teme::components.navigation-items', ['items' => $item['children'], 'idBase' => $place, 'listId' => $place])
@include('teme::components.menu-script')
</li>
@else
<li><a href="{{ $item['url'] }}"{!! $item['current'] ? ' aria-current="page"' : '' !!}{!! ($item['inside'] ?? false) ? ' data-teme-inside' : '' !!}{!! $item['opensNewTab'] ? ' target="_blank" rel="noopener"' : '' !!}>@if (($icons ?? false) && ($item['icon'] ?? null) !== null)<x-teme::icon :name="$item['icon']" />@endif{{ $item['label'] }}</a>
@if ($item['children'] !== [])
@include('teme::components.navigation-items', ['items' => $item['children'], 'idBase' => $place, 'listId' => null])
@endif
</li>
@endif
@endforeach
</ul>
