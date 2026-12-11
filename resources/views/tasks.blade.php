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
            <form method="post" action="{{ route('tasks.interpret') }}" id="capture-form">
                @csrf
                <label for="context">Describe one task in English or Cantonese <span class="muted">(Ctrl+Enter to submit)</span></label>
                <textarea id="context" name="context" rows="5" maxlength="4000" required data-submit-shortcut aria-keyshortcuts="Control+Enter" placeholder="! UI broken fix eod">{{ old('context') }}</textarea>
                <p class="small muted">Use <strong>!</strong> or say <strong>urgent</strong> to fast-track. EOD is {{ config('tracker.eod_time') }}, UTC+8.</p>
                <button type="submit" class="primary wide">Add with DeepSeek <span aria-hidden="true">&rarr;</span></button>
                <p id="capture-status" class="capture-status small" role="status" aria-live="polite"></p>
            </form>
            <p class="privacy small">Task text and available tag names are sent to DeepSeek for interpretation. Don't include secrets or confidential information.</p>
        </section>
        <section class="panel review">
            <p class="eyebrow">02 / {{ $draft ? 'UNSAVED PREVIOUS DRAFT' : 'MANUAL ENTRY' }}</p>
            <h2>{{ $draft ? 'Look right?' : 'Or, keep it simple.' }}</h2>
            <p class="small muted">{{ $draft ? 'This earlier interpretation is still unsaved. Review it before saving.' : 'No AI needed. Fill in the details and save directly.' }}</p>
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
        @include('pending-tasks')
        <section class="history">
            <div class="section-heading"><h2>Done today <span class="count">{{ $completed->total() }}</span></h2><a class="small" href="{{ route('tasks.archive') }}">View full archive &rarr;</a></div>
            @include('completed-tasks', ['emptyMessage' => 'No tasks completed today yet. Earlier completions are in the archive.'])
        </section>
    </section>
</div>
@endsection
