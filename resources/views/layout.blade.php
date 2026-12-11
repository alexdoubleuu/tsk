<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Task Tracker</title>
    <link rel="stylesheet" href="{{ asset('tracker.css') }}?v={{ filemtime(public_path('tracker.css')) }}">
    <script src="{{ asset('tracker.js') }}?v={{ filemtime(public_path('tracker.js')) }}" defer></script>
</head>
<body>
<div class="shell">
    <header class="topbar">
        <a class="brand" href="{{ route('tasks.index') }}"><span class="brand-mark" aria-hidden="true">t.</span> task tracker</a>
        <div class="topbar-right">
            <span class="private-label">YOUR PRIVATE WORKSPACE</span>
            @if(session()->has('tracker_auth'))
                <nav class="page-nav" aria-label="Workspace pages">
                    <a href="{{ route('tasks.index') }}" @if(request()->routeIs('tasks.index')) aria-current="page" @endif>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="m7 12 3 3 7-7"/></svg>
                        Today
                    </a>
                    <a href="{{ route('tasks.archive') }}" @if(request()->routeIs('tasks.archive')) aria-current="page" @endif>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="5" rx="2"/><path d="M5 8v11a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8M10 12h4"/></svg>
                        Archive
                    </a>
                    <a href="{{ route('tags.index') }}" @if(request()->routeIs('tags.index')) aria-current="page" @endif>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 13 13 20 4 11V4h7z"/><circle cx="8" cy="8" r="1"/></svg>
                        Tags
                    </a>
                </nav>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="quiet nav-logout" type="submit">Log out</button></form>
            @endif
        </div>
    </header>
    <main>
        @if(session('status'))
            <div class="notice success" role="status">{{ session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="notice error" role="alert">
                <strong>Something needs your attention.</strong>
                <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
    <footer>Less in your head. More getting done.<span>Single-user &middot; {{ config('tracker.timezone') }}</span></footer>
</div>
</body>
</html>
