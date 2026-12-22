<?php

namespace App\Domain\Approvals\Models;

use App\Domain\Approvals\ApprovalDecision;
use App\Domain\Clients\Scopes\ClientScope;
use App\Domain\Tasks\Models\Deliverable;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Decisão humana sobre uma entrega. O aprovador é sempre um utilizador. */
class Approval extends Model
{
    use LogsActivity;

    protected $fillable = ['task_id', 'deliverable_id', 'approver_id', 'decision', 'comment'];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('relation:task'));
    }

    protected function casts(): array
    {
        return ['decision' => ApprovalDecision::class];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<Deliverable, $this> */
    public function deliverable(): BelongsTo
    {
        return $this->belongsTo(Deliverable::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['decision', 'comment', 'approver_id', 'deliverable_id']);
    }
}
