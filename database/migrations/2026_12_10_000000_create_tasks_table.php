<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->text('body');
            $table->text('context')->nullable();
            $table->boolean('urgent')->default(false);
            $table->dateTime('due_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->text('completion_comment')->nullable();
            $table->timestamps();
            $table->index(['completed_at', 'urgent', 'due_at', 'created_at'], 'tasks_queue_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
