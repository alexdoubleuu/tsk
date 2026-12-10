@php
    $editingThis = old('form_key') === $formKey;
    $bodyValue = $editingThis ? old('body') : ($values['body'] ?? '');
    $urgentValue = $editingThis ? old('urgent', false) : ($values['urgent'] ?? false);
    $dueValue = $editingThis ? old('due_at') : ($values['due_at'] ?? '');
@endphp
<input type="hidden" name="form_key" value="{{ $formKey }}">
<label for="{{ $formKey }}-body">Task @if($formKey === 'new')<span class="muted">(Ctrl+Enter to save)</span>@endif</label>
<textarea id="{{ $formKey }}-body" name="body" rows="2" maxlength="2000" required @if($formKey === 'new') data-submit-shortcut aria-keyshortcuts="Control+Enter" @endif placeholder="What needs to get done?">{{ $bodyValue }}</textarea>
<div class="field-row">
    <div>
        <label for="{{ $formKey }}-due">Due date &amp; time <span class="muted">(optional, UTC+8)</span></label>
        <input type="datetime-local" id="{{ $formKey }}-due" name="due_at" value="{{ $dueValue }}">
    </div>
    <label class="checkbox-label" for="{{ $formKey }}-urgent">
        <input type="checkbox" id="{{ $formKey }}-urgent" name="urgent" value="1" @checked($urgentValue)> Fast-track / urgent
    </label>
</div>
