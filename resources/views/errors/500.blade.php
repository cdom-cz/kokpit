{{--
    The generic Czech server-error page (Phase 23, UI-SPEC "Load failure", PD-23-13, D-18). A standalone document: no
    layout include and no variable of the exception handler is read, so no exception message, class, status detail,
    URL or id can ever be printed here. `{{ }}` output only. The retry link has an empty href, which reloads the
    current document; target _top also leaves the Livewire error modal. The 404 page stays the framework's own.
--}}
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('knowledge.partner.load_failed.heading') }}</title>
    <style>
        html { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; box-sizing: border-box; font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif; background: #f9fafb; color: #111827; }
        main { max-width: 28rem; text-align: center; }
        h1 { margin: 0 0 0.75rem; font-size: 1.25rem; font-weight: 600; line-height: 1.75rem; }
        p { margin: 0 0 1.25rem; font-size: 0.875rem; line-height: 1.5rem; color: #4b5563; }
        a { color: #b45309; font-size: 0.875rem; font-weight: 600; text-decoration: underline; }
        a:focus-visible { outline: 2px solid #b45309; outline-offset: 2px; }
        @media (prefers-color-scheme: dark) {
            body { background: #111827; color: #f9fafb; }
            p { color: #9ca3af; }
            a { color: #fbbf24; }
            a:focus-visible { outline-color: #fbbf24; }
        }
    </style>
</head>
<body>
    <main>
        <h1>{{ __('knowledge.partner.load_failed.heading') }}</h1>
        <p>{{ __('knowledge.partner.load_failed.body') }}</p>
        <a href="" target="_top">{{ __('knowledge.partner.load_failed.retry') }}</a>
    </main>
</body>
</html>
