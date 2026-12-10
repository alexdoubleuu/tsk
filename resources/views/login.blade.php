@extends('layout')
@section('content')
<section class="login-panel panel">
    <p class="eyebrow">A LITTLE SPACE TO FOCUS</p>
    <h1>Your tasks.<br>Your pace.</h1>
    <p class="muted">Unlock your private workspace to pick up where you left off.</p>
    @if(! $configured)
        <div class="notice error">Set your password on the server with <code>php artisan tracker:password</code> before signing in.</div>
    @endif
    <form method="post" action="{{ route('login.store') }}">
        @csrf
        <label for="password">Workspace password</label>
        <input type="password" id="password" name="password" required autofocus autocomplete="current-password">
        <button type="submit" class="primary wide" @disabled(! $configured)>Unlock workspace <span aria-hidden="true">&rarr;</span></button>
    </form>
    <p class="small muted">No account needed. Login lasts for your browser session, subject to the server's inactivity timeout. Log out on shared devices.</p>
</section>
@endsection
