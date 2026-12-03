<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Readiness report') | Production Readiness Kit</title>
    @vite('resources/css/app.css')
</head>
<body>
    <header class="site-header">
        <div class="bar">
            <a class="wordmark" href="{{ url('/') }}">Abdallah Elhasany</a>
            <span class="product">Production Readiness Kit</span>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="site-footer">
        <p>Abdallah Elhasany | <bdi>عبدالله الحسني</bdi></p>
    </footer>
</body>
</html>
