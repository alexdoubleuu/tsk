<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Services\TaskInterpreter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class TaskController extends Controller
{
    public function index(Request $request): View
    {
        return view('tasks', [
            'tasks' => Task::pendingOrder()->paginate(30, ['*'], 'pending_page')->withQueryString(),
            'completed' => Task::whereNotNull('completed_at')->orderByDesc('completed_at')->orderByDesc('id')->paginate(15, ['*'], 'history_page')->withQueryString(),
            'draft' => $request->session()->get('draft'),
        ]);
    }

    public function interpret(Request $request, TaskInterpreter $interpreter): RedirectResponse
    {
        $data = $request->validate(['context' => ['required', 'string', 'max:4000']]);

        try {
            $draft = $interpreter->interpret($data['context']);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['context' => $exception->getMessage()]);
        }

        $request->session()->put('draft', $draft);

        return redirect()->route('tasks.index')->with('status', 'Interpretation ready. Review the fields below before saving.');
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
        Task::create($data);
        $request->session()->forget('draft');

        return redirect()->route('tasks.index')->with('status', 'Task added.');
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        $updated = Task::whereKey($task->id)->whereNull('completed_at')->update($this->taskData($request));
        abort_if(! $updated && ! Task::whereKey($task->id)->whereNull('completed_at')->exists(), 409, 'Completed tasks cannot be edited.');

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
        ]);

        return [
            'body' => $data['body'],
            'urgent' => $request->boolean('urgent'),
            'due_at' => empty($data['due_at']) ? null :
                CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['due_at'], config('tracker.timezone'))->utc(),
        ];
    }
}
