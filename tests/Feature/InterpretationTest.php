<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Task;
use App\Services\TaskInterpreter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class InterpretationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tracker.deepseek_key' => 'test-key-not-real', 'tracker.password_hash' => Hash::make('test-password')]);
        Http::preventStrayRequests();
    }

    private function fakeTask(array $data, string $finish = 'stop'): void
    {
        $data += ['tag_ids' => []];
        Http::fake(['api.deepseek.com/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode($data)], 'finish_reason' => $finish]],
        ])]);
    }

    public function test_interpretation_selects_only_existing_tags_and_renders_them(): void
    {
        $work = Tag::create(['name' => 'Work', 'color' => 'blue']);
        Tag::create(['name' => 'Personal', 'color' => 'pink']);
        $this->fakeTask(['body' => 'Send report', 'urgent' => false, 'due_at' => null, 'tag_ids' => [$work->id]]);

        $response = $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->postJson('/interpret', ['context' => 'Send work report'])->assertCreated();
        $task = Task::firstOrFail();
        $this->assertSame([$work->id], $task->tags->modelKeys());
        $this->assertStringContainsString('class="tag tag-blue">Work</span>', $response->json('html'));
        Http::assertSent(fn (Request $request) => str_contains($request['messages'][0]['content'], '"name":"Work"')
            && str_contains($request['messages'][0]['content'], '"name":"Personal"'));

    }

    public function test_interpretation_rejects_unknown_tag_ids_without_creating_a_task(): void
    {
        $this->fakeTask(['body' => 'Invented tag', 'urgent' => false, 'due_at' => null, 'tag_ids' => [9999]]);
        $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->postJson('/interpret', ['context' => 'Another task'])->assertUnprocessable();
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_interpretation_rejects_missing_tag_list(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['body' => 'Task', 'urgent' => false, 'due_at' => null])], 'finish_reason' => 'stop']],
        ])]);
        $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->postJson('/interpret', ['context' => 'Task'])->assertUnprocessable();
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_interpretation_is_saved_and_returns_the_updated_task_list(): void
    {
        $this->fakeTask(['body' => 'Report generation', 'urgent' => true, 'due_at' => '2026-12-10 18:00']);
        $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->postJson('/interpret', ['context' => 'report generation'])
            ->assertCreated()->assertJsonPath('message', 'Task added. You can edit it if needed.')
            ->assertJsonFragment(['message' => 'Task added. You can edit it if needed.'])
            ->assertSee('Report generation');
        $task = Task::firstOrFail();
        $this->assertSame('report generation', $task->context);
        $this->assertSame('Report generation', $task->body);
        $this->assertTrue($task->urgent);
        $this->assertSame('2026-12-10 10:00:00', $task->due_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('tasks', 1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.deepseek.com/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer test-key-not-real')
            && $request['response_format']['type'] === 'json_object'
            && $request['messages'][1]['content'] === 'report generation');
    }

    public function test_interpretation_without_javascript_saves_and_preserves_a_previous_draft(): void
    {
        $this->fakeTask(['body' => 'New task', 'urgent' => false, 'due_at' => null]);
        $this->withSession([
            'tracker_auth' => hash('sha256', config('tracker.password_hash')),
            'draft' => ['body' => 'Old unsaved draft', 'context' => 'Original draft'],
        ])->post('/interpret', ['context' => 'New context'])
            ->assertRedirect('/')->assertSessionHas('draft.body', 'Old unsaved draft');
        $this->assertDatabaseHas('tasks', ['body' => 'New task', 'context' => 'New context']);
        $this->get('/')->assertSee('Old unsaved draft')->assertSee('UNSAVED PREVIOUS DRAFT');
    }

    public function test_json_interpretation_reports_task_on_another_page(): void
    {
        for ($i = 0; $i < 30; $i++) {
            Task::create(['body' => 'Earlier task '.$i]);
        }
        $this->fakeTask(['body' => 'Last task', 'urgent' => false, 'due_at' => null]);
        $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->postJson('/interpret', ['context' => 'Last task'])
            ->assertCreated()->assertJsonPath('message', 'Task added. It is on another page of the task list.')
            ->assertJsonMissing(['body' => 'Last task']);
        $this->assertDatabaseHas('tasks', ['body' => 'Last task']);
    }

    public function test_json_interpretation_preserves_queue_pagination_links(): void
    {
        for ($i = 0; $i < 31; $i++) {
            Task::create(['body' => 'Earlier task '.$i]);
        }
        $this->fakeTask(['body' => 'New task', 'urgent' => false, 'due_at' => null]);
        $response = $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->postJson('/interpret?pending_page=2&history_page=3', ['context' => 'New task'])
            ->assertCreated()->assertJsonPath('message', 'Task added. You can edit it if needed.');
        $html = $response->json('html');
        $this->assertStringContainsString('New task', $html);
        $this->assertMatchesRegularExpression('/href="[^"]+\?history_page=3&amp;pending_page=1"/', $html);
        $this->assertStringNotContainsString('/interpret?', $html);
    }

    public function test_json_interpretation_failure_does_not_create_task(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response(['error' => 'private'], 429)]);
        $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->postJson('/interpret', ['context' => 'mobile notification broken'])
            ->assertUnprocessable()->assertJsonValidationErrors('context');
        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_interpreted_text_is_escaped_in_the_updated_queue(): void
    {
        $this->fakeTask(['body' => '<script>alert(1)</script>', 'urgent' => false, 'due_at' => null]);
        $response = $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->postJson('/interpret', ['context' => 'Task'])->assertCreated();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $response->json('html'));
        $this->assertStringNotContainsString('<script>alert(1)</script>', $response->json('html'));
    }

    public function test_bang_is_urgent_and_eod_is_1800_even_after_work_hours(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 20:00:00', 'Asia/Singapore'));
        $this->fakeTask(['body' => 'UI broken fix', 'urgent' => false, 'due_at' => '2026-12-10 23:59']);
        $data = app(TaskInterpreter::class)->interpret('! UI broken fix eod');
        $this->assertTrue($data['urgent']);
        $this->assertSame('2026-12-10T18:00', $data['due_at']);
        config(['tracker.eod_time' => '17:30']);
        $this->assertSame('2026-12-10T17:30', app(TaskInterpreter::class)->interpret('! UI broken fix eod')['due_at']);
        CarbonImmutable::setTestNow();
    }

    public function test_deadline_alone_is_not_urgent(): void
    {
        $this->fakeTask(['body' => 'Deploy response rate API to OpenShift', 'urgent' => false, 'due_at' => '2026-12-10 18:00']);
        $this->assertFalse(app(TaskInterpreter::class)->interpret('response rate api deploy to openshift by eod')['urgent']);
    }

    public function test_cantonese_is_preserved(): void
    {
        $this->fakeTask(['body' => '交份報告', 'urgent' => true, 'due_at' => '2026-12-11 15:00']);
        $data = app(TaskInterpreter::class)->interpret('聽日下午三點前交份報告，好急');
        $this->assertSame('交份報告', $data['body']);
        $this->assertSame('2026-12-11T15:00', $data['due_at']);
        $this->assertTrue($data['urgent']);
    }

    public static function invalidResponses(): array
    {
        return [
            'empty body' => [['body' => '', 'urgent' => false, 'due_at' => null], 'stop'],
            'wrong boolean' => [['body' => 'Task', 'urgent' => 'yes', 'due_at' => null], 'stop'],
            'invalid date' => [['body' => 'Task', 'urgent' => true, 'due_at' => '2026-02-30 12:00'], 'stop'],
            'missing date field' => [['body' => 'Task', 'urgent' => true], 'stop'],
            'truncated' => [['body' => 'Task', 'urgent' => true, 'due_at' => null], 'length'],
            'invalid tags' => [['body' => 'Task', 'urgent' => true, 'due_at' => null, 'tag_ids' => '1'], 'stop'],
        ];
    }

    #[DataProvider('invalidResponses')]
    public function test_invalid_and_truncated_ai_responses_are_rejected(array $data, string $finish): void
    {
        $this->fakeTask($data, $finish);
        $this->expectException(RuntimeException::class);
        app(TaskInterpreter::class)->interpret('Task');
    }

    public function test_api_failure_preserves_input_and_manual_entry_works(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response(['error' => 'private provider payload'], 429)]);
        $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->from('/')->post('/interpret', ['context' => 'mobile notification broken'])
            ->assertRedirect('/')->assertSessionHasErrors('context')
            ->assertSessionHas('_old_input.context', 'mobile notification broken');
        $this->assertDatabaseCount('tasks', 0);
        $this->post('/tasks', ['body' => 'mobile notification broken'])->assertRedirect('/');
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_missing_api_key_does_not_send_a_request(): void
    {
        config(['tracker.deepseek_key' => '']);
        try {
            app(TaskInterpreter::class)->interpret('Private task');
            $this->fail('Missing API key was accepted');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('not configured', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_connection_failure_is_explicit_and_discard_removes_draft(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::failedConnection()]);
        try {
            app(TaskInterpreter::class)->interpret('Task');
            $this->fail('Connection failure was ignored');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('could not be reached', $exception->getMessage());
        }
        $this->withSession([
            'tracker_auth' => hash('sha256', config('tracker.password_hash')),
            'draft' => ['body' => 'Draft'],
        ])->post('/draft/discard')->assertRedirect('/')->assertSessionMissing('draft');
    }
}
