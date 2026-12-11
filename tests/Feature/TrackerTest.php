<?php

namespace Tests\Feature;

use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class TrackerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tracker.password_hash' => Hash::make('a-test-password-only')]);
    }

    private function unlocked(): static
    {
        return $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))]);
    }

    public function test_all_task_endpoints_require_login(): void
    {
        $task = Task::create(['body' => 'Private']);
        $this->get('/')->assertRedirect('/login');
        $this->get('/archive')->assertRedirect('/login');
        $this->post('/tasks', ['body' => 'Hidden'])->assertRedirect('/login');
        $this->patch('/tasks/'.$task->id, ['body' => 'Changed'])->assertRedirect('/login');
        $this->post('/tasks/'.$task->id.'/complete')->assertRedirect('/login');
        $this->post('/interpret', ['context' => 'Private'])->assertRedirect('/login');
        $this->postJson('/interpret', ['context' => 'Private'])->assertUnauthorized()
            ->assertJsonPath('message', 'Your session has expired. Please log in again.');
        $this->assertDatabaseCount('tasks', 1);
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_login_logout_password_rotation_and_missing_setup(): void
    {
        $this->post('/login', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/login', ['password' => 'a-test-password-only'])->assertRedirect('/')
            ->assertSessionHas('tracker_auth');
        $this->get('/')->assertOk()->assertSee('One thing at a time.');
        config(['tracker.password_hash' => Hash::make('replacement-password')]);
        $this->get('/')->assertRedirect('/login');
        $this->unlocked()->post('/logout')->assertRedirect('/login')->assertSessionMissing('tracker_auth');
        config(['tracker.password_hash' => '']);
        $this->post('/login', ['password' => 'anything'])->assertSessionHasErrors('password');
    }

    public function test_login_is_rate_limited(): void
    {
        RateLimiter::clear('tracker-login:127.0.0.1');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['password' => 'wrong'])->assertSessionHasErrors('password');
        }
        $this->post('/login', ['password' => 'a-test-password-only'])
            ->assertSessionHasErrors(['password' => 'Too many attempts. Try again in 60 seconds.']);
        RateLimiter::clear('tracker-login:127.0.0.1');
    }

    public function test_session_cookie_and_private_response_headers(): void
    {
        config(['session.expire_on_close' => true, 'session.secure' => true]);
        $response = $this->get('/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $cookies = $response->headers->getCookies();
        $cookie = collect($cookies)->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertNotNull($cookie);
        $this->assertSame(0, $cookie->getExpiresTime());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_urgent_deadlines_then_undated_urgent_then_normal_fifo(): void
    {
        $first = Task::create(['body' => 'First normal', 'due_at' => '2030-01-10 00:00:00']);
        $second = Task::create(['body' => 'Second normal', 'due_at' => '2020-01-01 00:00:00']);
        $undated = Task::create(['body' => 'Urgent undated', 'urgent' => true]);
        $later = Task::create(['body' => 'Urgent later', 'urgent' => true, 'due_at' => '2030-01-01 00:00:00']);
        $earlier = Task::create(['body' => 'Urgent overdue', 'urgent' => true, 'due_at' => '2020-01-01 00:00:00']);
        Task::create(['body' => 'Done', 'completed_at' => now()]);
        $this->assertSame([$earlier->id, $later->id, $undated->id, $first->id, $second->id], Task::pendingOrder()->pluck('id')->all());
        $this->unlocked()->get('/')->assertOk()->assertSeeInOrder(['Urgent overdue', 'Urgent later', 'Urgent undated', 'First normal', 'Second normal']);
    }

    public function test_create_edit_due_date_and_input_validation(): void
    {
        $this->unlocked()->post('/tasks', [
            'body' => 'Ship report', 'due_at' => '2026-12-10T18:00', 'urgent' => '1',
            'completed_at' => '2000-01-01', 'context' => 'Untrusted context',
        ])->assertRedirect('/');
        $task = Task::firstOrFail();
        $this->assertSame('2026-12-10 10:00:00', $task->due_at->format('Y-m-d H:i:s'));
        $this->assertTrue($task->urgent);
        $this->assertNull($task->completed_at);
        $this->assertNull($task->context);
        $this->patch('/tasks/'.$task->id, ['body' => 'Revised', 'due_at' => ''])->assertRedirect('/');
        $this->assertFalse($task->fresh()->urgent);
        $this->assertNull($task->fresh()->due_at);
        $this->post('/tasks', ['body' => ' ', 'due_at' => '2026-02-30T18:00'])->assertSessionHasErrors(['body', 'due_at']);
        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_completion_records_utc_time_comment_and_cannot_be_overwritten(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 10:25:30', 'UTC'));
        $task = Task::create(['body' => 'Fix notification']);
        $this->unlocked()->post('/tasks/'.$task->id.'/complete', [
            'completion_comment' => 'Fixed the payload', 'completed_at' => '1999-01-01',
        ])->assertRedirect('/');
        $this->assertSame('2026-12-10 10:25:30', $task->fresh()->completed_at->format('Y-m-d H:i:s'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-11 12:00:00', 'UTC'));
        $this->post('/tasks/'.$task->id.'/complete', ['completion_comment' => 'Overwrite'])->assertRedirect('/');
        $this->assertSame('Fixed the payload', $task->fresh()->completion_comment);
        $this->assertSame('2026-12-10 10:25:30', $task->fresh()->completed_at->format('Y-m-d H:i:s'));
        $this->patch('/tasks/'.$task->id, ['body' => 'Overwrite'])->assertStatus(409);
        $this->get('/archive')->assertSee('Fixed the payload')->assertSee('10 Dec 2026, 18:25:30');
        CarbonImmutable::setTestNow();
    }

    public function test_completion_without_comment_and_escaped_history(): void
    {
        $task = Task::create(['body' => '<script>alert(1)</script>']);
        $this->unlocked()->post('/tasks/'.$task->id.'/complete')->assertRedirect('/');
        $this->assertNull($task->fresh()->completion_comment);
        $this->get('/')->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_task_id_is_visible_before_and_after_completion(): void
    {
        $task = Task::create(['body' => 'Task with an ID']);
        $idBadge = '<span class="badge task-id">ID #'.$task->id.'</span>';

        $this->unlocked()->get('/')->assertSee($idBadge, false);
        $this->post('/tasks/'.$task->id.'/complete')->assertRedirect('/');
        $this->get('/')->assertSee($idBadge, false);
        $this->get('/archive')->assertSee($idBadge, false);
    }

    public function test_saving_an_unchanged_pending_task_is_not_a_conflict(): void
    {
        $this->freezeTime();
        $task = Task::create(['body' => 'Unchanged task', 'urgent' => false]);
        $this->unlocked()->patch('/tasks/'.$task->id, ['body' => 'Unchanged task'])->assertRedirect('/');
        $this->assertSame('Unchanged task', $task->fresh()->body);
    }

    public function test_password_setup_command_stores_only_hash(): void
    {
        $directory = storage_path('framework/testing/password-'.bin2hex(random_bytes(8)));
        mkdir($directory, 0755, true);
        $path = $directory.DIRECTORY_SEPARATOR.'.env';
        file_put_contents($path, "TRACKER_PASSWORD_HASH=\n");
        $this->app->useEnvironmentPath($directory);
        try {
            $this->artisan('tracker:password')
                ->expectsQuestion('New password (at least 8 characters)', 'eight123')
                ->expectsQuestion('Confirm password', 'eight123')
                ->assertSuccessful();
            $env = file_get_contents($path);
            $this->assertStringNotContainsString('eight123', $env);
            preg_match("/^TRACKER_PASSWORD_HASH='([^']+)'/m", $env, $matches);
            $this->assertTrue(Hash::check('eight123', $matches[1]));
        } finally {
            unlink($path);
            rmdir($directory);
        }

    }

    public function test_password_setup_rejects_fewer_than_eight_characters(): void
    {
        $this->artisan('tracker:password')
            ->expectsQuestion('New password (at least 8 characters)', 'seven12')
            ->expectsOutput('Use at least 8 characters and no more than 72 bytes.')
            ->assertFailed();
    }

    public function test_main_page_only_shows_completions_from_today_in_utc_plus_eight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 23:59:59', 'Asia/Singapore'));
        Task::create(['body' => 'Yesterday completion', 'completed_at' => '2026-12-09 15:59:59']);
        $midnight = Task::create(['body' => 'Local midnight completion', 'completed_at' => '2026-12-09 16:00:00']);
        $afternoon = Task::create(['body' => 'Afternoon completion', 'completed_at' => '2026-12-10 08:30:00']);
        $lastSecond = Task::create(['body' => 'Last second completion', 'completed_at' => '2026-12-10 15:59:59']);
        Task::create(['body' => 'Tomorrow completion', 'completed_at' => '2026-12-10 16:00:00']);
        $pending = Task::create(['body' => 'Still pending']);

        $this->unlocked()->get('/')->assertOk()
            ->assertViewHas('completed', fn ($completed) => $completed->pluck('id')->all() === [$lastSecond->id, $afternoon->id, $midnight->id])
            ->assertViewHas('tasks', fn ($tasks) => $tasks->pluck('id')->all() === [$pending->id])
            ->assertSee('Done today')->assertSee('View full archive')
            ->assertDontSee('Yesterday completion')->assertDontSee('Tomorrow completion');
    }

    public function test_archive_preserves_older_tasks_comments_and_pagination(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
        Task::create([
            'body' => '<script>Older completion</script>',
            'completed_at' => '2026-12-01 10:00:00',
            'completion_comment' => '<b>Older note</b>',
        ]);
        for ($i = 0; $i < 16; $i++) {
            Task::create(['body' => 'Archive entry '.$i, 'completed_at' => now()->subMinutes($i)]);
        }
        Task::create(['body' => 'Pending archive exclusion']);

        $this->unlocked()->get('/archive')->assertOk()
            ->assertViewHas('completed', fn ($completed) => $completed->total() === 17 && $completed->count() === 15)
            ->assertSeeInOrder(['Archive entry 0', 'Archive entry 1', 'Archive entry 2'])
            ->assertDontSee('Older completion')->assertDontSee('Pending archive exclusion');
        $this->get('/archive?history_page=2')->assertOk()
            ->assertViewHas('completed', fn ($completed) => $completed->count() === 2)
            ->assertSee('Archive entry 15')
            ->assertSee('&lt;script&gt;Older completion&lt;/script&gt;', false)
            ->assertSee('&lt;b&gt;Older note&lt;/b&gt;', false)
            ->assertSee('01 Dec 2026, 18:00:00');
    }

    public function test_archive_search_matches_partial_text_typos_and_cantonese(): void
    {
        $report = Task::create([
            'body' => 'Report generation',
            'completed_at' => now(),
            'completion_comment' => 'Fixed notification payload',
        ]);
        $cantonese = Task::create(['body' => '交份報告', 'completion_comment' => '已修復通知', 'completed_at' => now()]);
        Task::create(['body' => 'UI broken', 'completed_at' => now()]);
        Task::create(['body' => 'Report pending']);

        foreach (['repo', 'reprot', 'NOTIFICATON', 'report payload'] as $search) {
            $this->unlocked()->get('/archive?'.http_build_query(['q' => $search]))->assertOk()
                ->assertViewHas('completed', fn ($completed) => $completed->pluck('id')->all() === [$report->id]);
        }
        $this->get('/archive?'.http_build_query(['q' => '報告 通知']))->assertOk()
            ->assertViewHas('completed', fn ($completed) => $completed->pluck('id')->all() === [$cantonese->id]);
        $this->get('/archive?q=report+missing')->assertOk()
            ->assertViewHas('completed', fn ($completed) => $completed->total() === 0)
            ->assertSee('No completed tasks match this search.');
        $this->get('/archive?q=report+UI')->assertOk()
            ->assertViewHas('completed', fn ($completed) => $completed->total() === 0);
    }

    public function test_archive_search_keeps_filters_when_paginating_and_validates_input(): void
    {
        for ($i = 0; $i < 16; $i++) {
            Task::create(['body' => 'Searchable report '.$i, 'completed_at' => now()->subMinutes($i)]);
        }
        Task::create(['body' => 'Unrelated task', 'completed_at' => now()]);

        $this->unlocked()->get('/archive?q=reprot')->assertOk()
            ->assertViewHas('completed', fn ($completed) => $completed->total() === 16 && $completed->count() === 15)
            ->assertSee('q=reprot', false);
        $this->get('/archive?q=reprot&history_page=2')->assertOk()
            ->assertViewHas('completed', fn ($completed) => $completed->count() === 1)
            ->assertSee('Searchable report 15')->assertDontSee('Unrelated task');
        $this->get('/archive?'.http_build_query(['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
        $this->get('/archive?q[]=report')->assertSessionHasErrors('q');
        $this->get('/archive?q=!!!')->assertSessionHasErrors('q');
        $this->get('/archive?history_page=-1')->assertSessionHasErrors('history_page');
    }
}
