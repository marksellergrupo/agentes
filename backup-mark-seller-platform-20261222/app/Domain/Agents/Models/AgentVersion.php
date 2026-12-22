<?php

namespace App\Domain\Agents\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Versão imutável da ficha de um agente. Cada execução regista a versão usada,
 * para se saber sempre com que instruções foi produzida uma entrega.
 */
class AgentVersion extends Model
{
    use LogsActivity;

    protected $fillable = ['agent_id', 'version', 'model', 'allowed_tools', 'output_schema', 'definition', 'hash', 'source', 'created_by'];

    protected function casts(): array
    {
        return [
            'allowed_tools' => 'array',
            'output_schema' => 'array',
            'definition' => 'array',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allows(string $tool): bool
    {
        return in_array($tool, $this->allowed_tools ?? [], true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['agent_id', 'version', 'source', 'hash']);
    }
}
