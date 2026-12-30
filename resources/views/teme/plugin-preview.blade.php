{{-- An empty page in the site's look, which the admin frames and fills with a plugin's markup (issue 1908): the theme's tokens, fonts and stylesheet as every public page has them, and the plugin's own. What is in teme.core is only for a theme that says nothing of it. --}}
<!doctype html>
<html lang="{{ $document->lang }}" dir="{{ $document->dir }}" data-scheme="{{ $document->scheme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Preview of the site') }}</title>
    <style>@layer teme.core, teme.plugins, teme.theme;@layer teme.core{:root{color-scheme:light}:root[data-scheme="dark"]{color-scheme:dark}body{margin:0;background:var(--teme-base, #ffffff);color:var(--teme-contrast, #111111);font-family:var(--teme-font-body, system-ui, sans-serif);line-height:1.6}}[data-teme-preview]{display:block!important;padding:1.5rem!important}</style>
@if ($document->tokens !== '')
    <style>{!! $document->tokens !!}</style>
@endif
    {!! $assets !!}
@foreach ($styles as $style)
    <link rel="stylesheet" href="{{ $style['href'] }}" data-teme-plugin-style="{{ $style['key'] }}">
@endforeach
</head>
<body inert>
    <main data-teme-preview>
        <p>{{ __('This is a sample of an article, so you can see how it looks among the words around it.') }}</p>
        <div id="teme-preview-slot"></div>
        <p>{{ __('The article goes on after it.') }}</p>
    </main>
</body>
</html>
