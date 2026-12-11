<?php

namespace App\Domain\Tasks\Models;

use App\Domain\Agents\Models\AgentVersion;
use App\Domain\Clients\Scopes\ClientScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Uma execução de um agente sobre uma tarefa (entrada, saída, tokens, custo, duração). */
class TaskRun extends Model
{
    protected $fillable = [
        'task_id', 'agent_version_id', 'engine', 'model', 'input', 'output', 'status', 'stop_reason',
        'api_calls', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens',
        'cost_usd', 'duration_ms', 'error',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('relation:task'));
    }

    protected function casts(): array
    {
        return ['cost_usd' => 'decimal:4'];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<AgentVersion, $this> */
    public function agentVersion(): BelongsTo
    {
        return $this->belongsTo(AgentVersion::class);
    }

    /** @return HasMany<ToolCall, $this> */
    public function toolCalls(): HasMany
    {
        return $this->hasMany(ToolCall::class);
    }
}
