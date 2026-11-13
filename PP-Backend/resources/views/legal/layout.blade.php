<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Plant Farm</title>
    <style>
        :root { --bg: #f5f7f7; --surface: #fff; --text: #101817; --muted: #66716f; --line: #e4e9e8; --brand: #17696e; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0c1011; --surface: #161b1c; --text: #f2f5f5; --muted: #9aa5a4; --line: #2a3233; --brand: #2fc2c6; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.6 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 680px; margin: 0 auto; padding: 32px 16px 56px; }
        .brand { color: var(--brand); font-weight: 700; letter-spacing: .02em; }
        h1 { font-size: 28px; line-height: 1.2; margin: 8px 0 4px; }
        h2 { font-size: 17px; margin: 28px 0 6px; }
        p { margin: 0 0 12px; }
        .muted { color: var(--muted); font-size: 14px; }
        a { color: var(--brand); }
        nav { margin-top: 40px; padding-top: 16px; border-top: 1px solid var(--line); font-size: 14px; }
        nav a { margin-right: 16px; }
        .card { background: var(--surface); border: 1px solid var(--line); border-radius: 16px; padding: 16px; margin: 16px 0; }
    </style>
</head>
<body>
<main>
    <div class="brand">Plant Farm</div>
    <h1>@yield('title')</h1>
    @yield('content')
    <nav>
        <a href="{{ url('privacy') }}">Privacy Policy</a>
        <a href="{{ url('terms') }}">Terms of Use</a>
        <a href="{{ url('support') }}">Support</a>
    </nav>
</main>
</body>
</html>
