<?php

namespace App\Domain\Clients\Models;

use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\Scopes\ClientScope;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'sector', 'location', 'tone_of_voice', 'brand_assets', 'notes', 'status'];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('id'));
    }

    protected static function newFactory(): ClientFactory
    {
        return ClientFactory::new();
    }

    protected function casts(): array
    {
        return ['status' => ClientStatus::class];
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<ClientContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** Perfil do cliente que acompanha cada tarefa enviada aos agentes. */
    public function perfilParaAgentes(): string
    {
        $linhas = ["# Cliente: {$this->name}"];
        foreach ([
            'Sector' => $this->sector,
            'Localização' => $this->location,
            'Tom de voz' => $this->tone_of_voice,
            'Activos de marca' => $this->brand_assets,
            'Notas da equipa' => $this->notes,
        ] as $rotulo => $valor) {
            if (filled($valor)) {
                $linhas[] = "- {$rotulo}: {$valor}";
            }
        }

        return implode("\n", $linhas);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
