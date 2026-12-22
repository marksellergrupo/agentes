<?php

namespace App\Domain\Tasks\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Scopes\ClientScope;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Workflows\Models\SocialPost;
use App\Domain\Workflows\Models\TaskAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Tarefa no modelo de 7 campos: objectivo, contexto, responsável (agent_id),
 * colaboradores, entrega esperada, prazo, validação.
 */
class Task extends Model
{
    use LogsActivity;

    protected $fillable = [
        'client_id', 'parent_task_id', 'root_task_id', 'agent_id', 'workflow', 'pipeline_step_id', 'requested_by', 'level',
        'title', 'objective', 'context', 'collaborators', 'expected_deliverable', 'due', 'due_date', 'validation',
        'status', 'error', 'api_calls', 'input_tokens', 'output_tokens', 'cost_usd', 'started_at', 'finished_at',
    ];

    protected $attributes = [
        'status' => 'pendente',
        'level' => 0,
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('client_id'));
    }

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'collaborators' => 'array',
            'due_date' => 'date',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'cost_usd' => 'decimal:4',
            'level' => 'integer',
        ];
    }

    /**
     * Muda o estado respeitando as transições do Enum.
     */
    public function transitionTo(TaskStatus $novo, array $extra = []): void
    {
        $this->status->garantirTransicao($novo);
        $this->forceFill(['status' => $novo] + $extra)->save();
    }

    public function isRoot(): bool
    {
        return $this->parent_task_id === null;
    }

    /** @param Builder<Task> $query */
    public function scopeRoots(Builder $query): void
    {
        $query->whereNull('parent_task_id');
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<Task, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_task_id');
    }

    /** @return HasMany<Task, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Task::class, 'parent_task_id');
    }

    /** @return HasMany<Task, $this> */
    public function descendants(): HasMany
    {
        return $this->hasMany(Task::class, 'root_task_id')->orderBy('id');
    }

    /** @return HasMany<TaskRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(TaskRun::class);
    }

    /** @return HasMany<Deliverable, $this> */
    public function deliverables(): HasMany
    {
        return $this->hasMany(Deliverable::class)->orderByDesc('version');
    }

    /** @return HasOne<Deliverable, $this> */
    public function latestDeliverable(): HasOne
    {
        return $this->hasOne(Deliverable::class)->latestOfMany('version');
    }

    /** @return HasMany<Approval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class)->latest()->latest('id');
    }

    /** @return HasOne<SocialPost, $this> */
    public function socialPost(): HasOne
    {
        return $this->hasOne(SocialPost::class);
    }

    /** @return HasMany<TaskAsset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(TaskAsset::class)->orderByDesc('version');
    }

    /** @return HasOne<TaskAsset, $this> */
    public function latestAsset(): HasOne
    {
        return $this->hasOne(TaskAsset::class)->latestOfMany('version');
    }

    /** Passo de pipeline que esta tarefa executa (trabalho automático da agência), se houver. */
    /** @return BelongsTo<\App\Domain\Pipelines\Models\PipelineStep, $this> */
    public function pipelineStep(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\Pipelines\Models\PipelineStep::class);
    }

    /** Nome do fluxo (ex.: "Post para redes sociais"), ou null num pedido livre. */
    public function workflowName(): ?string
    {
        return config("workflows.{$this->workflow}.nome");
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'title', 'agent_id', 'client_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
