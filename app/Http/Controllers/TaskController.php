<?php

namespace App\Http\Controllers;

use App\Models\Tag;
use App\Models\Task;
use App\Services\TaskInterpreter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        $today = CarbonImmutable::now(config('tracker.timezone'))->startOfDay();

        return view('tasks', [
            'tasks' => Task::with('tags')->pendingOrder()->paginate(30, ['*'], 'pending_page')->withQueryString(),
            'completed' => Task::with('tags')->where('completed_at', '>=', $today->utc())
                ->where('completed_at', '<', $today->addDay()->utc())
                ->orderByDesc('completed_at')->orderByDesc('id')
                ->paginate(15, ['*'], 'history_page')->withQueryString(),
            'draft' => $request->session()->get('draft'),
            'allTags' => Tag::orderBy('name')->get(),
        ]);
    }

    public function archive(Request $request): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100', 'regex:/[\p{L}\p{N}]/u'],
            'history_page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $search = $data['q'] ?? '';
        $query = Task::with('tags')->whereNotNull('completed_at')->orderByDesc('completed_at')->orderByDesc('id');

        if ($search === '') {
            $completed = $query->paginate(15, ['*'], 'history_page');
        } else {
            preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($search), $matches);
            $terms = array_unique($matches[0]);
            $page = $data['history_page'] ?? 1;
            $tasks = [];
            $total = 0;

            // shortcut: scans this single-user archive; use indexed search if it grows beyond a few thousand tasks.
            foreach ($query->lazy(200) as $task) {
                if ($this->matchesSearch($task, $terms)) {
                    if ($total >= ($page - 1) * 15 && count($tasks) < 15) {
                        $tasks[] = $task;
                    }
                    $total++;
                }
            }

            $completed = new LengthAwarePaginator($tasks, $total, 15, $page, [
                'path' => route('tasks.archive'),
                'pageName' => 'history_page',
            ]);
        }

        return view('archive', [
            'completed' => $completed->appends(['q' => $search]),
            'search' => $search,
        ]);
    }

    private function matchesSearch(Task $task, array $terms): bool
    {
        $text = mb_strtolower($task->body.' '.$task->completion_comment);
        $words = null;
        foreach ($terms as $term) {
            if (str_contains($text, $term)) {
                continue;
            }
            if (! preg_match('/^[a-z]{4,}$/', $term)) {
                return false;
            }
            $words ??= array_unique(preg_split('/[^a-z]+/', $text, -1, PREG_SPLIT_NO_EMPTY));
            $tolerance = strlen($term) >= 6 ? 2 : 1;
            $matched = false;
            foreach ($words as $word) {
                if (abs(strlen($word) - strlen($term)) <= $tolerance && levenshtein($term, $word) <= $tolerance) {
                    $matched = true;
                    break;
                }
            }
            if (! $matched) {
                return false;
            }
        }

        return true;
    }

    public function interpret(Request $request, TaskInterpreter $interpreter): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['context' => ['required', 'string', 'max:4000']]);

        try {
            $draft = $interpreter->interpret($data['context']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['context' => $exception->getMessage()]);
        }

        $task = DB::transaction(function () use ($draft) {
            $task = Task::create([
                'body' => $draft['body'],
                'urgent' => $draft['urgent'],
                'due_at' => $this->utcDue($draft['due_at']),
                'context' => $draft['context'],
            ]);
            $task->tags()->sync($draft['tag_ids']);

            return $task;
        });

        if ($request->expectsJson()) {
            $tasks = Task::with('tags')->pendingOrder()->paginate(30, ['*'], 'pending_page')
                ->withPath(route('tasks.index'))->withQueryString();

            return response()->json([
                'message' => $tasks->contains('id', $task->id) ? 'Task added. You can edit it if needed.' : 'Task added. It is on another page of the task list.',
                'html' => view('pending-tasks', ['tasks' => $tasks, 'allTags' => Tag::orderBy('name')->get()])->render(),
            ], 201);
        }

        return redirect()->route('tasks.index')->with('status', 'Task added. You can edit it if needed.');
    }

    public function discard(Request $request): RedirectResponse
    {
        $request->session()->forget('draft');

        return redirect()->route('tasks.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->taskData($request);
        $data['context'] = $request->session()->get('draft.context');
        $tagIds = $data['tag_ids'];
        unset($data['tag_ids']);
        DB::transaction(function () use ($data, $tagIds) {
            $task = Task::create($data);
            $task->tags()->sync($tagIds);
        });
        $request->session()->forget('draft');

        return redirect()->route('tasks.index')->with('status', 'Task added.');
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $data = $this->taskData($request);
        $tagIds = $data['tag_ids'];
        unset($data['tag_ids']);
        DB::transaction(function () use ($task, $data, $tagIds) {
            $pending = Task::whereKey($task->id)->whereNull('completed_at')->lockForUpdate()->first();
            abort_if(! $pending, 409, 'Completed tasks cannot be edited.');
            $pending->update($data);
            $pending->tags()->sync($tagIds);
        });

        return redirect()->route('tasks.index')->with('status', 'Task updated.');
    }

    public function complete(Request $request, Task $task): RedirectResponse
    {
        $data = $request->validate(['completion_comment' => ['nullable', 'string', 'max:4000']]);
        $updated = Task::whereKey($task->id)->whereNull('completed_at')->update([
            'completed_at' => CarbonImmutable::now('UTC'),
            'completion_comment' => $data['completion_comment'] ?? null,
            'updated_at' => CarbonImmutable::now('UTC'),
        ]);

        return redirect()->route('tasks.index')->with('status', $updated ? 'Task completed. Time recorded.' : 'This task was already completed; its original completion was preserved.');
    }

    private function taskData(Request $request): array
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'urgent' => ['sometimes', 'boolean'],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['integer', 'distinct', 'exists:tags,id'],
        ]);

        return [
            'body' => $data['body'],
            'urgent' => $request->boolean('urgent'),
            'due_at' => $this->utcDue($data['due_at'] ?? null),
            'tag_ids' => $data['tag_ids'] ?? [],
        ];
    }

    private function utcDue(?string $due): ?CarbonImmutable
    {
        return $due === null || $due === '' ? null :
            CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $due, config('tracker.timezone'))->utc();
    }
}
