<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TagTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tracker.password_hash' => Hash::make('test-password')]);
    }

    private function unlocked(): static
    {
        return $this->withSession(['tracker_auth' => hash('sha256', config('tracker.password_hash'))]);
    }

    public function test_tag_management_requires_authentication(): void
    {
        $tag = Tag::create(['name' => 'Work', 'color' => 'blue']);
        $this->get('/tags')->assertRedirect('/login');
        $this->post('/tags', ['name' => 'Other', 'color' => 'red'])->assertRedirect('/login');
        $this->patch('/tags/'.$tag->id, ['name' => 'Changed', 'color' => 'red'])->assertRedirect('/login');
        $this->delete('/tags/'.$tag->id)->assertRedirect('/login');
        $this->assertDatabaseHas('tags', ['id' => $tag->id, 'name' => 'Work']);
    }

    public function test_tags_can_be_created_edited_and_deleted_without_deleting_tasks(): void
    {
        $this->unlocked()->post('/tags', ['name' => ' Work ', 'color' => 'blue'])->assertRedirect('/tags');
        $tag = Tag::firstOrFail();
        $task = Task::create(['body' => 'Keep me']);
        $task->tags()->attach($tag);

        $this->get('/tags')->assertOk()->assertSee('Work');
        $this->patch('/tags/'.$tag->id, ['name' => 'Office', 'color' => 'purple'])->assertRedirect('/tags');
        $this->get('/')->assertSee('<span class="tag tag-purple">Office</span>', false);
        $this->delete('/tags/'.$tag->id)->assertRedirect('/tags');
        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
        $this->assertDatabaseCount('tag_task', 0);
    }

    public function test_tag_names_and_colors_are_validated(): void
    {
        Tag::create(['name' => 'Work', 'color' => 'blue']);
        $this->unlocked()->from('/tags')->post('/tags', ['name' => 'Work', 'color' => 'blue'])
            ->assertSessionHasErrors('name');
        $this->from('/tags')->post('/tags', ['form_key' => 'new-tag', 'name' => ['bad'], 'color' => 'not-a-color'])
            ->assertSessionHasErrors(['name', 'color']);
        $this->get('/tags')->assertOk();
        $this->assertDatabaseCount('tags', 1);
    }

    public function test_manual_tags_can_be_changed_and_survive_completion(): void
    {
        $work = Tag::create(['name' => 'Work', 'color' => 'blue']);
        $home = Tag::create(['name' => 'Home', 'color' => 'green']);
        $this->unlocked()->post('/tasks', ['body' => 'Send report', 'tag_ids' => [$work->id, $home->id]])->assertRedirect('/');
        $task = Task::firstOrFail();
        $this->assertCount(2, $task->tags);
        $this->get('/')->assertSee('<span class="tag tag-blue">Work</span>', false);
        $this->patch('/tasks/'.$task->id, ['body' => 'Send report', 'tag_ids' => [$home->id]])->assertRedirect('/');
        $this->assertSame([$home->id], $task->fresh()->tags->modelKeys());
        $this->patch('/tasks/'.$task->id, ['body' => 'Send report'])->assertRedirect('/');
        $this->assertCount(0, $task->fresh()->tags);
        $this->patch('/tasks/'.$task->id, ['body' => 'Send report', 'tag_ids' => [$home->id]])->assertRedirect('/');
        $this->post('/tasks/'.$task->id.'/complete')->assertRedirect('/');
        $this->get('/')->assertSee('<span class="tag tag-green">Home</span>', false);
        $this->get('/archive')->assertSee('<span class="tag tag-green">Home</span>', false);
    }

    public function test_invalid_task_tags_do_not_save_or_change_the_task(): void
    {
        $tag = Tag::create(['name' => 'Work', 'color' => 'blue']);
        $task = Task::create(['body' => 'Original']);
        $task->tags()->attach($tag);
        $this->unlocked()->from('/')->patch('/tasks/'.$task->id, [
            'body' => 'Changed', 'tag_ids' => [$tag->id, 9999],
        ])->assertSessionHasErrors('tag_ids.1');
        $this->assertSame('Original', $task->fresh()->body);
        $this->assertSame([$tag->id], $task->fresh()->tags->modelKeys());
        $this->from('/')->post('/tasks', ['body' => 'Invalid', 'tag_ids' => 'wrong'])
            ->assertSessionHasErrors('tag_ids');
        $this->get('/')->assertOk();
        $this->assertDatabaseCount('tasks', 1);
    }
}
