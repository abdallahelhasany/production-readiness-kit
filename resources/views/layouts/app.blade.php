<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
        <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Karla:wght@400;500;600;700&display=swap" rel="stylesheet">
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
