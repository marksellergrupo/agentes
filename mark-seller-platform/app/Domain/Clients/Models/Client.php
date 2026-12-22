<?php

namespace App\Domain\Clients\Models;

use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Clients\ClientStatus;
use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Scopes\ClientScope;
use App\Domain\Tasks\Models\Task;
use App\Models\User;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = ['name', 'slug', 'sector', 'location', 'nif', 'email', 'phone', 'zernio_profile_id', 'tone_of_voice', 'brand_assets', 'notes', 'status'];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('id'));

        // Endereço do portal da empresa: /app/{slug}
        static::creating(function (Client $client) {
            $client->slug ??= static::uniqueSlug($client->name);
        });
    }

    public static function uniqueSlug(string $nome): string
    {
        $base = Str::slug($nome) ?: 'empresa';
        $slug = $base;
        for ($i = 2; static::withoutGlobalScopes()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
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

    /** Todas as pessoas ligadas à empresa (da empresa e gestores Mark Seller), com o papel. */
    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /** Pessoas da própria empresa (administradores e membros). */
    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->users()->wherePivotIn('role', CompanyRole::daEmpresa());
    }

    /** Gestores da equipa Mark Seller atribuídos à empresa. */
    /** @return BelongsToMany<User, $this> */
    public function managers(): BelongsToMany
    {
        return $this->users()->wherePivot('role', CompanyRole::Gestor->value)->withPivotValue('role', CompanyRole::Gestor->value);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Perfil do cliente que acompanha cada tarefa enviada aos agentes. */
    public function perfilParaAgentes(): string
    {
        $linhas = ["# Cliente: {$this->name}"];
        foreach ([
            'Sector' => $this->sector,
            'Localização' => $this->location,
            'Contacto' => collect([$this->phone, $this->email])->filter()->implode(' · '),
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
