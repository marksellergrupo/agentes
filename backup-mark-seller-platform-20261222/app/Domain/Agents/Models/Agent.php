<?php

namespace App\Domain\Agents\Models;

use App\Domain\Tasks\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um agente é uma ficha, não código: a definição vive em agent_versions
 * (importada de agents/*.yaml com `php artisan agents:sync`).
 */
class Agent extends Model
{
    protected $fillable = ['code', 'slug', 'name', 'area_code', 'phase', 'priority', 'active', 'current_version_id'];

    protected function casts(): array
    {
        return [
            'phase' => 'integer',
            'priority' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<AgentArea, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(AgentArea::class, 'area_code', 'code');
    }

    /** @return BelongsTo<AgentVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(AgentVersion::class, 'current_version_id');
    }

    /** @return HasMany<AgentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(AgentVersion::class)->orderByDesc('version');
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function label(): string
    {
        return "{$this->code} {$this->name}";
    }
}
