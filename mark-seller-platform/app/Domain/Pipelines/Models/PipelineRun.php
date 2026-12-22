<?php

namespace App\Domain\Pipelines\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Scopes\ClientScope;
use App\Domain\Pipelines\Enums\PipelineStatus;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Uma execução de um pipeline (config/pipelines.php) para uma empresa. */
class PipelineRun extends Model
{
    use LogsActivity;

    protected $fillable = ['client_id', 'pipeline', 'status', 'triggered_by', 'error', 'started_at', 'finished_at'];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('client_id'));
    }

    protected function casts(): array
    {
        return [
            'status' => PipelineStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return (array) config("pipelines.{$this->pipeline}", []);
    }

    public function name(): string
    {
        return $this->definition()['nome'] ?? $this->pipeline;
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function trigger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    /** @return HasMany<PipelineStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(PipelineStep::class)->orderBy('position');
    }

    /** @return HasManyThrough<Task, PipelineStep, $this> */
    public function tasks(): HasManyThrough
    {
        return $this->hasManyThrough(Task::class, PipelineStep::class, 'pipeline_run_id', 'pipeline_step_id');
    }

    /** Custo de IA acumulado (todas as tarefas dos passos). */
    public function costUsd(): float
    {
        return (float) Task::withoutGlobalScopes()
            ->whereIn('pipeline_step_id', $this->steps()->pluck('id'))
            ->sum('cost_usd');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'error'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
