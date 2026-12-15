<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $code }} · {{ $title }} — Cité Étoile du Monde</title>
    <script>
        try {
            const theme = localStorage.getItem('cite-etoile-theme');
            if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme;
        } catch {}
    </script>
    <style>
        :root { color-scheme: light; --bg: #f2f5f9; --surface: #fff; --text: #1e2633; --muted: #626d7d; --border: #e0e6ee; --accent: #087862; --shadow: #14263814; }
        :root[data-theme="dark"] { color-scheme: dark; --bg: #0f1623; --surface: #1a2332; --text: #e6ebf2; --muted: #b3bccb; --border: #364253; --accent: #57ddc4; --shadow: #0005; }
        @media (prefers-color-scheme: dark) {
            :root:not([data-theme]) { color-scheme: dark; --bg: #0f1623; --surface: #1a2332; --text: #e6ebf2; --muted: #b3bccb; --border: #364253; --accent: #57ddc4; --shadow: #0005; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 1rem/1.55 'Instrument Sans', system-ui, sans-serif; }
        main { min-height: 100vh; min-height: 100svh; display: grid; }
        article { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, .94fr); background: var(--surface); }
        .content { display: grid; grid-template-rows: auto minmax(min-content, 1fr); align-items: center; gap: 2rem; padding: clamp(1.75rem, 6vw, 6.5rem); }
        .brand { justify-self: start; align-self: start; padding: .35rem .65rem; border: 1px solid #dce5e8; border-radius: .375rem; background: #fff; }
        .brand img { display: block; width: clamp(8rem, 13vw, 11rem); height: auto; }
        .reading { align-self: center; max-width: 38rem; }
        .code-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        h1 { margin: 0; font-size: clamp(2rem, 5vw, 4.5rem); letter-spacing: -.045em; line-height: 1.08; text-wrap: balance; }
        .message { max-width: 38ch; margin: 1rem 0 1.75rem; color: var(--muted); font-size: clamp(1rem, 1.5vw, 1.2rem); }
        .home { display: inline-flex; align-items: center; gap: .55rem; min-height: 2.75rem; padding: .6rem 1rem; border-radius: .375rem; color: #0f2925; background: #1abb9c; font-size: .9rem; font-weight: 700; text-decoration: none; }
        .home:hover { background: #45cdb3; }
        a:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
        .visual {
            display: grid; place-items: center; position: relative; isolation: isolate; overflow: hidden;
            min-height: 17rem; background-color: #142532;
            background-image: radial-gradient(ellipse at 49% 60%, #19534c 0%, transparent 68%),
                repeating-linear-gradient(0deg, #82b8b514 0 1px, transparent 1px 2rem),
                repeating-linear-gradient(90deg, #82b8b514 0 1px, transparent 1px 2rem);
        }
        .visual::before, .visual::after { content: ''; position: absolute; z-index: -1; aspect-ratio: 1; border: 1px solid #74e1ca45; transform: rotate(45deg); }
        .visual::before { width: min(70%, 29rem); }
        .visual::after { width: min(52%, 22rem); box-shadow: 0 0 2rem #1abb9c26; }
        .visual__mark { display: grid; justify-items: center; gap: clamp(.75rem, 3vh, 2rem); padding: 1.5rem; }
        .visual img { display: block; width: clamp(5rem, 14vw, 11rem); height: auto; filter: drop-shadow(0 .5rem 1.25rem #0e3d36); }
        .visual span { color: #b0fbe9; font-size: clamp(4.5rem, 12vw, 10rem); font-weight: 750; line-height: 1; letter-spacing: -.08em; font-variant-numeric: tabular-nums; padding-right: .08em; }
        @media (max-width: 42rem) {
            article { grid-template-columns: minmax(0, 1fr); grid-template-rows: minmax(13rem, 36svh) 1fr; }
            .visual { min-height: 0; grid-row: 1; }
            .visual img { width: clamp(3rem, 14vw, 5rem); }
            .visual span { font-size: clamp(3.5rem, 13vw, 6rem); }
            .content { gap: 1.5rem; align-content: start; grid-template-rows: auto auto; }
        }
    </style>
</head>
<body>
    <main>
        @php($illustration = in_array($code, [401, 402, 403, 404, 419, 429, 500, 503], true) ? (string) $code : ($code < 500 ? '4xx' : '5xx'))
        <article aria-labelledby="error-title">
            <div class="content">
                <div class="brand"><img src="{{ asset('images/cite-etoile-logo-v1.png') }}" alt="Cité Étoile du Monde" width="144" height="48"></div>
                <div class="reading">
                    <p class="code-label">{{ $code }}</p>
                    <h1 id="error-title">{{ $title }}</h1>
                    <p class="message">{{ $description }}</p>
                    @php($isCustomer = auth()->user()?->hasRole('customer'))
                    <a class="home" href="{{ route($isCustomer ? 'portal.dashboard' : 'dashboard') }}"><span aria-hidden="true">←</span>{{ __($isCustomer ? 'errors.portal' : 'errors.home') }}</a>
                </div>
            </div>
            <div class="visual" aria-hidden="true">
                <div class="visual__mark">
                    <img src="{{ asset('images/errors/'.$illustration.'.png') }}" alt="" width="320" height="320">
                    <span>{{ $code }}</span>
                </div>
            </div>
        </article>
    </main>
</body>
</html>
