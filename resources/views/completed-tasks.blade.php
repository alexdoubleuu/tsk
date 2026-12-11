@forelse($completed as $task)
    <article class="history-card">
        <div class="history-check" aria-hidden="true">&check;</div>
        <div>
            <div class="task-title"><h3>{{ $task->body }}</h3>@include('tag-badges')</div>
            <p class="small muted"><span class="badge task-id">ID #{{ $task->id }}</span> &middot; Completed <time datetime="{{ $task->completed_at->toIso8601String() }}">{{ $task->completed_at->timezone(config('tracker.timezone'))->format('d M Y, H:i:s') }}</time></p>
            @if($task->completion_comment)<p class="comment">{{ $task->completion_comment }}</p>@endif
        </div>
    </article>
@empty
    <p class="history-empty muted">{{ $emptyMessage }}</p>
@endforelse
@include('pager', ['paginator' => $completed, 'label' => 'Completed history pages'])
