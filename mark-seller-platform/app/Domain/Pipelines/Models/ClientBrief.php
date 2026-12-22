<?php

namespace App\Domain\Pipelines\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Scopes\ClientScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Dossiê do cliente: o que a agência sabe sobre a empresa (nicho, concorrentes, personas, posicionamento).
 * Versionado; a versão mais recente acompanha todas as tarefas enviadas aos agentes.
 */
class ClientBrief extends Model
{
    use LogsActivity;

    protected $fillable = ['client_id', 'version', 'content', 'data', 'pipeline_run_id', 'task_id'];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('client_id'));
    }

    protected function casts(): array
    {
        return ['data' => 'array', 'version' => 'integer'];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['version'])->dontSubmitEmptyLogs();
    }
}
