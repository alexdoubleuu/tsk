@extends('layout')
@section('content')
<section class="page-heading">
    <div><p class="eyebrow">MAKE ROOM FOR WHAT MATTERS</p><h1>One thing at a time.</h1><p class="muted">Capture it. Prioritize it. Get it off your mind.</p></div>
    <div class="date-label">{{ now(config('tracker.timezone'))->format('l, d M') }}<span>EOD &middot; {{ config('tracker.eod_time') }}</span></div>
</section>
<div class="workspace">
    <aside>
        <section class="panel capture">
            <p class="eyebrow">01 / CAPTURE</p>
            <h2>What's on your mind?</h2>
            <form method="post" action="{{ route('tasks.interpret') }}">
                @csrf
                <label for="context">Describe one task in English or Cantonese</label>
                <textarea id="context" name="context" rows="5" maxlength="4000" required placeholder="! UI broken fix eod">{{ old('context', $draft['context'] ?? '') }}</textarea>
                <p class="small muted">Use <strong>!</strong> or say <strong>urgent</strong> to fast-track. EOD is {{ config('tracker.eod_time') }}, UTC+8.</p>
                <button type="submit" class="primary wide">Interpret with DeepSeek <span aria-hidden="true">&rarr;</span></button>
            </form>
            <p class="privacy small">Task text is sent to DeepSeek for interpretation. Don't include secrets or confidential information.</p>
        </section>
        <section class="panel review">
            <p class="eyebrow">02 / {{ $draft ? 'REVIEW & SAVE' : 'MANUAL ENTRY' }}</p>
            <h2>{{ $draft ? 'Look right?' : 'Or, keep it simple.' }}</h2>
            <p class="small muted">{{ $draft ? 'Nothing is saved until you confirm. Adjust anything the AI missed.' : 'No AI needed. Fill in the details and save directly.' }}</p>
            <form method="post" action="{{ route('tasks.store') }}">
                @csrf
                @include('task-fields', ['formKey' => 'new', 'values' => $draft ?? []])
                <button type="submit" class="primary wide">{{ $draft ? 'Confirm & save task' : 'Add task' }}</button>
            </form>
            @if($draft)
                <form method="post" action="{{ route('draft.discard') }}">@csrf<button type="submit" class="quiet">Discard interpretation</button></form>
            @endif
        </section>
    </aside>
    <section class="queue">
        <div class="section-heading"><h2>Up next <span class="count">{{ $tasks->total() }}</span></h2><span class="small muted">Urgent first. Then first in, first out.</span></div>
        @forelse($tasks as $task)
            <article class="task-card {{ $task->urgent ? 'is-urgent' : '' }}">
                <div class="task-meta">
                    <span class="badge {{ $task->urgent ? 'urgent' : 'normal' }}">{{ $task->urgent ? 'FAST-TRACK' : 'IN QUEUE' }}</span>
                    @if($task->due_at)
                        <time class="{{ $task->due_at->isPast() ? 'overdue' : '' }}" datetime="{{ $task->due_at->toIso8601String() }}">Due {{ $task->due_at->timezone(config('tracker.timezone'))->format('d M, H:i') }}{{ $task->due_at->isPast() ? ' / overdue' : '' }}</time>
                    @else
                        <span class="small muted">No deadline</span>
                    @endif
                </div>
                <h3>{{ $task->body }}</h3>
                <p class="small muted">Added {{ $task->created_at->timezone(config('tracker.timezone'))->format('d M Y, H:i') }}</p>
                <div class="task-actions">
                    <details @if(old('form_key') === 'complete-'.$task->id) open @endif>
                        <summary><span class="check-square" aria-hidden="true"></span> Complete</summary>
                        <form method="post" action="{{ route('tasks.complete', $task) }}" class="action-form">
                            @csrf
                            <input type="hidden" name="form_key" value="complete-{{ $task->id }}">
                            <label for="comment-{{ $task->id }}">Completion comment <span class="muted">(optional)</span></label>
                            <textarea id="comment-{{ $task->id }}" name="completion_comment" rows="2" maxlength="4000" placeholder="What changed? Any notes?">{{ old('form_key') === 'complete-'.$task->id ? old('completion_comment') : '' }}</textarea>
                            <p class="small muted">Completion time is recorded when you confirm.</p>
                            <button type="submit" class="primary">Mark completed</button>
                        </form>
                    </details>
                    <details @if(old('form_key') === 'edit-'.$task->id) open @endif>
                        <summary>Edit task</summary>
                        <form method="post" action="{{ route('tasks.update', $task) }}" class="action-form">
                            @csrf @method('PATCH')
                            @include('task-fields', ['formKey' => 'edit-'.$task->id, 'values' => ['body' => $task->body, 'urgent' => $task->urgent, 'due_at' => $task->due_at?->timezone(config('tracker.timezone'))->format('Y-m-d\TH:i')]])
                            <button type="submit" class="primary">Save changes</button>
                        </form>
                    </details>
                </div>
            </article>
        @empty
            <div class="empty panel"><span class="empty-mark" aria-hidden="true">&check;</span><h3>A clear runway.</h3><p class="muted">Add your first task on the left.<br>We'll keep the next thing in sight.</p></div>
        @endforelse
        @include('pager', ['paginator' => $tasks, 'label' => 'Pending tasks pages'])
        <section class="history">
            <div class="section-heading"><h2>Done &amp; dusted <span class="count">{{ $completed->total() }}</span></h2><span class="small muted">Your record of progress</span></div>
            @forelse($completed as $task)
                <article class="history-card">
                    <div class="history-check" aria-hidden="true">&check;</div>
                    <div>
                        <h3>{{ $task->body }}</h3>
                        <p class="small muted">Completed <time datetime="{{ $task->completed_at->toIso8601String() }}">{{ $task->completed_at->timezone(config('tracker.timezone'))->format('d M Y, H:i:s') }}</time></p>
                        @if($task->completion_comment)<p class="comment">{{ $task->completion_comment }}</p>@endif
                    </div>
                </article>
            @empty
                <p class="history-empty muted">Completed tasks and your notes will live here.</p>
            @endforelse
            @include('pager', ['paginator' => $completed, 'label' => 'Completed history pages'])
        </section>
    </section>
</div>
@endsection
