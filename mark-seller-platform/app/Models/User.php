<?php

namespace App\Models;

use App\Domain\Clients\CompanyRole;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

/**
 * Dois tipos de pessoa:
 *  - equipa Mark Seller: papel global (Spatie) direccao ou gestor_conta; entra em /admin;
 *  - pessoas das empresas clientes: sem papel global; o papel está em cada empresa
 *    (client_user.role = administrador | membro); entram em /app/{empresa}.
 */
class User extends Authenticatable implements FilamentUser, HasTenants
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

    /** @var array<int, string>|null  client_id => papel */
    private ?array $rolesCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Todas as empresas a que a pessoa está ligada (como membro, administrador ou gestor). */
    /** @return BelongsToMany<Client, $this> */
    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class)->withPivot('role')->withTimestamps();
    }

    /** Empresas de que a pessoa faz parte (portal /app). */
    /** @return BelongsToMany<Client, $this> */
    public function companies(): BelongsToMany
    {
        return $this->clients()->wherePivotIn('role', CompanyRole::daEmpresa());
    }

    /** Empresas atribuídas a um gestor da equipa Mark Seller (painel /admin). */
    /** @return BelongsToMany<Client, $this> */
    public function managedClients(): BelongsToMany
    {
        return $this->clients()->wherePivot('role', CompanyRole::Gestor->value)->withPivotValue('role', CompanyRole::Gestor->value);
    }

    // ── Equipa Mark Seller ──

    public function isDireccao(): bool
    {
        return $this->hasRole(Role::Direccao->value);
    }

    /** Membro da equipa Mark Seller (entra no /admin). */
    public function isStaff(): bool
    {
        return $this->hasAnyRole([Role::Direccao->value, Role::GestorConta->value]);
    }

    // ── Acesso por empresa ──

    /** @return array<int, string>  client_id => papel na empresa */
    private function clientRoles(): array
    {
        // Consulta directa à tabela de ligação: não passa pelo scope de Client (evita recursão).
        return $this->rolesCache ??= $this->clients()
            ->withoutGlobalScopes()
            ->get(['clients.id'])
            ->mapWithKeys(fn (Client $c) => [(int) $c->id => (string) $c->pivot->role])
            ->all();
    }

    /** Esquece a cache de acessos (depois de criar uma empresa ou mudar papéis). */
    public function refreshAccess(): static
    {
        $this->rolesCache = null;
        $this->unsetRelation('clients');

        return $this;
    }

    /** @return list<int> */
    public function accessibleClientIds(): array
    {
        return array_keys($this->clientRoles());
    }

    public function roleIn(?int $clientId): ?CompanyRole
    {
        $papel = $clientId === null ? null : ($this->clientRoles()[$clientId] ?? null);

        return $papel === null ? null : CompanyRole::tryFrom($papel);
    }

    public function canAccessClient(?int $clientId): bool
    {
        if ($this->isDireccao()) {
            return true;
        }

        // Pedidos internos (sem empresa) são só da direcção.
        return $clientId !== null && array_key_exists($clientId, $this->clientRoles());
    }

    /**
     * Quem aprova as entregas de uma empresa: a direcção, o gestor Mark Seller atribuído
     * e o administrador da própria empresa. Os membros fazem pedidos mas não aprovam.
     */
    public function canApproveFor(?int $clientId): bool
    {
        if ($this->isDireccao()) {
            return true;
        }

        return match ($this->roleIn($clientId)) {
            CompanyRole::Administrador => true,
            CompanyRole::Gestor => $this->hasRole(Role::GestorConta->value),
            default => false,
        };
    }

    /** Pode aprovar em pelo menos uma empresa (para a página dos agentes mostrar os botões). */
    public function canApprove(): bool
    {
        if ($this->isStaff()) {
            return true;
        }

        return in_array(CompanyRole::Administrador->value, $this->clientRoles(), true);
    }

    /** Gerir a equipa, o perfil e a assinatura da empresa. */
    public function canManageCompany(?int $clientId): bool
    {
        return $this->isDireccao() || $this->roleIn($clientId) === CompanyRole::Administrador;
    }

    /** Pessoa de uma empresa cliente (o pacote aplica-se aos seus pedidos). */
    public function isCompanyMember(?int $clientId): bool
    {
        return in_array($this->roleIn($clientId), [CompanyRole::Administrador, CompanyRole::Membro], true);
    }

    // ── Filament ──

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->isStaff(),
            default => true, // portal das empresas: quem ainda não tem empresa é levado a criá-la
        };
    }

    public function getTenants(Panel $panel): array|Collection
    {
        return $this->companies()->withoutGlobalScopes()->orderBy('name')->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Client && $this->isCompanyMember($tenant->id);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'email'])->logOnlyDirty();
    }
}
