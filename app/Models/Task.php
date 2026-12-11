<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Task extends Model
{
    protected $fillable = ['body', 'context', 'urgent', 'due_at', 'completed_at', 'completion_comment'];

    protected function casts(): array
    {
        return [
            'urgent' => 'boolean',
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    public function scopePendingOrder(Builder $query): Builder
    {
        return $query->whereNull('completed_at')
            ->orderByDesc('urgent')
            ->orderByRaw('CASE WHEN urgent = 1 AND due_at IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN urgent = 1 THEN due_at ELSE NULL END ASC')
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
