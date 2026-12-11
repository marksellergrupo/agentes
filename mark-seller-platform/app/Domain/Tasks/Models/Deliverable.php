<?php

namespace App\Domain\Tasks\Models;

use App\Domain\Approvals\Models\Approval;
use App\Domain\Clients\Scopes\ClientScope;
use App\Domain\Tasks\Enums\DeliverableStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Entrega produzida por um agente (proposta, texto, relatório…), versionada. */
class Deliverable extends Model
{
    use LogsActivity;

    protected $fillable = ['task_id', 'task_run_id', 'type', 'content', 'file', 'version', 'status'];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('relation:task'));
    }

    protected function casts(): array
    {
        return [
            'status' => DeliverableStatus::class,
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<TaskRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(TaskRun::class, 'task_run_id');
    }

    /** @return HasMany<Approval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'version'])->logOnlyDirty();
    }
}
