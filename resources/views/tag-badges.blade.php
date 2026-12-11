@if($task->tags->isNotEmpty())
    <span class="tag-list">
        @foreach($task->tags as $tag)<span class="tag tag-{{ $tag->color }}">{{ $tag->name }}</span>@endforeach
    </span>
@endif
