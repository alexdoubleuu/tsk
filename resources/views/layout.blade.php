<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Task Tracker</title>
    <link rel="stylesheet" href="{{ asset('tracker.css') }}">
    <script src="{{ asset('tracker.js') }}" defer></script>
</head>
<body>
<div class="shell">
    <header class="topbar">
        <a class="brand" href="{{ route('tasks.index') }}"><span class="brand-mark" aria-hidden="true">t.</span> task tracker</a>
        <div class="topbar-right">
            <span class="private-label">YOUR PRIVATE WORKSPACE</span>
            @if(session()->has('tracker_auth'))
                <nav class="page-nav" aria-label="Workspace pages">
                    <a href="{{ route('tasks.index') }}" @if(request()->routeIs('tasks.index')) aria-current="page" @endif>Today</a>
                    <a href="{{ route('tasks.archive') }}" @if(request()->routeIs('tasks.archive')) aria-current="page" @endif>Archive</a>
                </nav>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="quiet" type="submit">Log out</button></form>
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
