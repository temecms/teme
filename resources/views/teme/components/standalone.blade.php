{{-- The one card the pages outside the admin's app draw, the error pages and the holding page: the admin's tokens as plain CSS, and nothing loaded but its fonts. --}}
@props(['title', 'holding' => false, 'error' => null, 'refreshSeconds' => null, 'brand' => ['name' => null, 'mark' => null]])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
@if ($refreshSeconds !== null)
    <meta http-equiv="refresh" content="{{ $refreshSeconds }}">
@endif
@if (! $holding && $brand['name'] !== null)
    <title>{{ $title }} - {{ $brand['name'] }}</title>
@else
    <title>{{ $title }}</title>
@endif
@if (($fonts = app(\App\Http\Standalone\StandaloneStyle::class)->fonts()) !== null)
    <link rel="stylesheet" href="{{ $fonts }}" data-fonts>
@endif
    <style>{!! app(\App\Http\Standalone\StandaloneStyle::class)->tokens() !!}
        :root { color-scheme: light dark; }

        * { box-sizing: border-box; }

        .sa-page {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 32px 16px;
            background: var(--page);
            color: var(--ink);
            font: var(--text-body)/1.5 var(--font-sans);
        }

        main {
            width: min(420px, 100%);
            display: grid;
            gap: 20px;
            padding: 32px;
            background: var(--surface);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-float);
        }

        main > * { margin: 0; }

        .sa-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .sa-mark {
            flex: none;
            display: grid;
            place-items: center;
            width: 36px;
            height: 36px;
            border-radius: var(--radius-md);
            background: var(--accent);
            color: var(--on-accent);
            font: 600 var(--text-lead)/1 var(--font-serif);
        }

        .sa-name,
        .sa-product {
            font-size: var(--text-body);
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        h1 {
            margin: 0;
            font-size: var(--text-title);
            font-weight: 600;
            line-height: 1.2;
            text-wrap: balance;
        }

        p { margin: 0; }

        .sa-quiet {
            color: var(--ink-2);
            font-size: var(--text-body);
        }

        [data-foot] {
            color: var(--ink-3);
            font-size: var(--text-small);
            text-align: center;
        }

        .sa-brand-text {
            display: grid;
            min-width: 0;
        }

        .sa-sub {
            color: var(--ink-3);
            font-size: var(--text-caption);
        }

        .sa-pill {
            justify-self: start;
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: 0 10px;
            border-radius: var(--radius-full);
            font-size: var(--text-small);
            font-weight: 500;
        }

        .sa-pill svg {
            flex: none;
            width: 14px;
            height: 14px;
            margin-inline-end: 6px;
        }

        .sa-dot {
            flex: none;
            width: 8px;
            height: 8px;
            margin-inline-end: 8px;
            border-radius: var(--radius-full);
            background: currentColor;
        }

        .sa-pill-warn { background: var(--warn-soft); color: var(--warn-ink); }

        .sa-pill-danger { background: var(--danger-soft); color: var(--danger-ink); }

        .sa-pill-info { background: var(--info-soft); color: var(--info-ink); }

        .sa-notice {
            display: grid;
            gap: 8px;
            padding: 16px 20px;
            border-radius: var(--radius-md);
            background: var(--info-soft);
            color: var(--ink);
        }

        .sa-notice > p:first-child { font-weight: 600; }

        .sa-button {
            justify-self: start;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: var(--ctl-h);
            padding: 0 16px;
            border-radius: var(--radius-sm);
            background: var(--accent);
            color: var(--on-accent);
            font-size: var(--text-body);
            font-weight: 500;
            text-decoration: none;
        }

        .sa-button:hover { background: var(--accent-hover); }

        .sa-button:focus-visible {
            outline: 2px solid var(--ring);
            outline-offset: 2px;
        }

        .sa-actions {
            display: grid;
            gap: 8px;
        }

        .sa-actions .sa-button { justify-self: stretch; }

        .sa-button-neutral {
            background: var(--surface-3);
            color: var(--ink);
        }

        .sa-button-neutral:hover { background: var(--surface-4); }

        .sa-ref {
            display: flex;
            flex-wrap: wrap;
            gap: 4px 12px;
            margin: 0;
            font-size: var(--text-small);
        }

        .sa-ref dt { color: var(--ink-2); }

        .sa-ref dd { margin: 0; }

        .sa-ref code {
            padding: 2px 6px;
            border-radius: var(--radius-sm);
            background: var(--surface-3);
            font-family: var(--font-mono);
        }

        .sa-bar {
            height: 8px;
            overflow: hidden;
            border-radius: var(--radius-full);
            background: var(--surface-3);
        }

        .sa-bar > i {
            display: block;
            height: 100%;
            border-radius: inherit;
            background: var(--accent);
        }

        .sa-bar-note {
            margin-top: 8px;
            color: var(--ink-3);
            font-size: var(--text-caption);
        }

        hr {
            width: 100%;
            height: 0;
            border: 0;
            border-top: 1px solid var(--line);
        }

        .hold-addr {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--ink-2);
            font-size: var(--text-small);
            overflow-wrap: anywhere;
        }

        .hold-addr::before {
            content: "";
            flex: none;
            width: 8px;
            height: 8px;
            border-radius: var(--radius-full);
            background: var(--warn);
        }

        .sa-sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip-path: inset(50%);
            white-space: nowrap;
        }

        @media (max-width: 39.99rem) {
            .sa-page {
                place-items: start center;
                padding: 20px 16px;
            }

            main { padding: 20px; }
        }
    </style>
</head>
<body class="sa-page">
@if ($holding)
<main data-holding>
@else
<main data-error="{{ $error }}">
@endif
    <div class="sa-brand">
@if ($brand['name'] !== null && $brand['mark'] !== null)
        <span class="sa-mark" aria-hidden="true">{{ $brand['mark'] }}</span>
        <span class="sa-brand-text">
            <span class="sa-name">{{ $brand['name'] }}</span>
@if (request()->is('admin', 'admin/*'))
            <span class="sa-sub">{{ __('Admin') }}</span>
@endif
        </span>
@else
        {!! app(\App\Http\Standalone\StandalonePage::class)->temeMark() !!}
        <span class="sa-product">Teme</span>
@endif
    </div>
    {{ $slot }}
</main>
</body>
</html>
