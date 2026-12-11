@extends('layout')
@section('content')
<section class="page-heading">
    <div><p class="eyebrow">KEEP THINGS ORGANIZED</p><h1>Manage tags.</h1><p class="muted">Create tags for your tasks. DeepSeek can choose from these when capturing a task.</p></div>
</section>
<div class="tag-management">
    <section class="panel">
        <h2>New tag</h2>
        <form method="post" action="{{ route('tags.store') }}" class="tag-form">
            @csrf
            <input type="hidden" name="form_key" value="new-tag">
            <div><label for="new-tag-name">Name</label><input id="new-tag-name" name="name" maxlength="50" required value="{{ old('form_key') === 'new-tag' && is_string(old('name')) ? old('name') : '' }}"></div>
            <div><label for="new-tag-color">Color</label><select id="new-tag-color" name="color">
                @foreach($colors as $color)<option value="{{ $color }}" @selected(old('form_key') === 'new-tag' && old('color') === $color)>{{ ucfirst($color) }}</option>@endforeach
            </select></div>
            <button type="submit" class="primary">Add tag</button>
        </form>
    </section>
    <section class="panel">
        <div class="section-heading"><h2>Your tags <span class="count">{{ $tags->count() }}</span></h2></div>
        @forelse($tags as $tag)
            <div class="tag-management-item">
                <span class="tag tag-{{ $tag->color }}">{{ $tag->name }}</span>
                <form method="post" action="{{ route('tags.update', $tag) }}" class="tag-form">
                    @csrf @method('PATCH')
                    <input type="hidden" name="form_key" value="tag-{{ $tag->id }}">
                    <div><label for="tag-{{ $tag->id }}-name">Name</label><input id="tag-{{ $tag->id }}-name" name="name" maxlength="50" required value="{{ old('form_key') === 'tag-'.$tag->id && is_string(old('name')) ? old('name') : $tag->name }}"></div>
                    <div><label for="tag-{{ $tag->id }}-color">Color</label><select id="tag-{{ $tag->id }}-color" name="color">
                        @foreach($colors as $color)<option value="{{ $color }}" @selected((old('form_key') === 'tag-'.$tag->id ? old('color') : $tag->color) === $color)>{{ ucfirst($color) }}</option>@endforeach
                    </select></div>
                    <button type="submit" class="primary">Save</button>
                </form>
                <details class="tag-delete">
                    <summary>Delete tag</summary>
                    <p class="small muted">This removes the tag from all tasks, but keeps the tasks.</p>
                    <form method="post" action="{{ route('tags.destroy', $tag) }}">@csrf @method('DELETE')<button class="delete-button" type="submit">Confirm delete</button></form>
                </details>
            </div>
        @empty
            <p class="small muted">No tags yet. Add one to get started.</p>
        @endforelse
    </section>
</div>
@endsection
