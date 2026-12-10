@extends('layout')
@section('content')
<section class="page-heading">
    <div><p class="eyebrow">YOUR RECORD OF PROGRESS</p><h1>Completed archive.</h1><p class="muted">Every finished task, with its completion time and notes.</p></div>
</section>
<section class="panel">
    <form method="get" action="{{ route('tasks.archive') }}" class="archive-search">
        <label for="archive-search">Search archive</label>
        <div class="search-control">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg>
            <input type="search" id="archive-search" name="q" value="{{ $search }}" maxlength="100" aria-describedby="archive-search-help" placeholder="Search tasks or notes...">
            <button type="submit" class="primary">Search</button>
        </div>
        <div class="search-help-row">
            <p id="archive-search-help" class="small muted">Partial words and small English typos work, too.</p>
            @if($search !== '')<a class="clear-search" href="{{ route('tasks.archive') }}">Clear search</a>@endif
        </div>
    </form>
    <div class="section-heading"><h2>{{ $search !== '' ? 'Search results' : 'All completed tasks' }} <span class="count">{{ $completed->total() }}</span></h2><a class="small" href="{{ route('tasks.index') }}">Back to today &rarr;</a></div>
    @include('completed-tasks', ['emptyMessage' => $search !== '' ? 'No completed tasks match this search.' : 'Completed tasks and your notes will live here.'])
</section>
@endsection
