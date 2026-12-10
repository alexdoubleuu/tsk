@extends('layout')
@section('content')
<section class="page-heading">
    <div><p class="eyebrow">YOUR RECORD OF PROGRESS</p><h1>Completed archive.</h1><p class="muted">Every finished task, with its completion time and notes.</p></div>
</section>
<section class="panel">
    <form method="get" action="{{ route('tasks.archive') }}" class="archive-search">
        <div>
            <label for="archive-search">Search task text or completion comments</label>
            <input type="search" id="archive-search" name="q" value="{{ $search }}" maxlength="100" placeholder="Partial text or an English spelling mistake">
        </div>
        <button type="submit" class="primary">Search</button>
        @if($search !== '')<a class="small" href="{{ route('tasks.archive') }}">Clear</a>@endif
    </form>
    <div class="section-heading"><h2>{{ $search !== '' ? 'Search results' : 'All completed tasks' }} <span class="count">{{ $completed->total() }}</span></h2><a class="small" href="{{ route('tasks.index') }}">Back to today &rarr;</a></div>
    @include('completed-tasks', ['emptyMessage' => $search !== '' ? 'No completed tasks match this search.' : 'Completed tasks and your notes will live here.'])
</section>
@endsection
