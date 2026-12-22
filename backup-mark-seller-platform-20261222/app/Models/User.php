<?php

namespace App\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, LogsActivity, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @var list<int>|null */
    private ?array $clientIdsCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return BelongsToMany<Client, $this> */
    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class);
    }

    public function isDireccao(): bool
    {
        return $this->hasRole(Role::Direccao->value);
    }

    /** Só a direcção e os gestores de conta aprovam entregas. */
    public function canApprove(): bool
    {
        return $this->hasAnyRole([Role::Direccao->value, Role::GestorConta->value]);
    }

    /** @return list<int> */
    public function accessibleClientIds(): array
    {
        // Consulta directa à tabela de ligação: não passa pelo scope de Client (evita recursão).
        return $this->clientIdsCache ??= $this->clients()
            ->withoutGlobalScopes()
            ->pluck('clients.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function canAccessClient(?int $clientId): bool
    {
        if ($this->isDireccao()) {
            return true;
        }

        // Tarefas internas (sem cliente) são só da direcção.
        return $clientId !== null && in_array($clientId, $this->accessibleClientIds(), true);
    }

    /** Membro da equipa da agência (não cliente). */
    public function isStaff(): bool
    {
        return $this->hasAnyRole([Role::Direccao->value, Role::GestorConta->value, Role::Operador->value]);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // O portal do cliente (fase 4) terá o seu próprio painel.
        return $this->isStaff();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'email'])->logOnlyDirty();
    }
}
