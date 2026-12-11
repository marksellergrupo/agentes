<?php

namespace App\Domain\Tasks\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Auditoria de cada chamada a ferramenta feita por um agente. */
class ToolCall extends Model
{
    protected $fillable = ['task_run_id', 'tool', 'parameters', 'result', 'is_error'];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'is_error' => 'boolean',
        ];
    }

    /** @return BelongsTo<TaskRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(TaskRun::class, 'task_run_id');
    }
}
