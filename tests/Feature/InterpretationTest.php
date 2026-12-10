<?php

namespace Tests\Feature;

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
        Http::fake(['api.deepseek.com/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode($data)], 'finish_reason' => $finish]],
        ])]);
    }

    public function test_interpretation_is_reviewed_before_persistence(): void
    {
        $this->fakeTask(['body' => 'Report generation', 'urgent' => false, 'due_at' => null]);
        $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))])
            ->post('/interpret', ['context' => 'report generation'])
            ->assertRedirect('/')->assertSessionHas('draft.body', 'Report generation');
        $this->assertDatabaseCount('tasks', 0);
        $this->get('/')->assertSee('Look right?')->assertSee('Confirm &amp; save task', false);
        $this->post('/tasks', ['body' => 'Corrected report', 'urgent' => false])->assertRedirect('/')
            ->assertSessionMissing('draft');
        $this->assertSame('report generation', Task::first()->context);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.deepseek.com/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer test-key-not-real')
            && $request['response_format']['type'] === 'json_object'
            && $request['messages'][1]['content'] === 'report generation');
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
