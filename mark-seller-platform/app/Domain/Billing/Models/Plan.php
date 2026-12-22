<?php

namespace App\Domain\Billing\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Billing\Enums\AgentTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Pacote vendido às empresas: preço por período e limites de utilização.
 */
class Plan extends Model
{
    use LogsActivity;

    protected $fillable = [
        'name', 'slug', 'tagline', 'description', 'price', 'currency', 'period_days', 'trial_days',
        'monthly_requests', 'max_users', 'agent_tier', 'monthly_cost_cap_usd', 'features',
        'is_public', 'highlighted', 'active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'monthly_cost_cap_usd' => 'decimal:2',
            'agent_tier' => AgentTier::class,
            'features' => 'array',
            'is_public' => 'boolean',
            'highlighted' => 'boolean',
            'active' => 'boolean',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('active', true)->where('is_public', true)->orderBy('sort')->orderBy('price');
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function isFree(): bool
    {
        return (float) $this->price <= 0;
    }

    /** O pacote inclui este agente? Depende do nível do pacote e do tipo de agente. */
    public function includesAgent(Agent $agent): bool
    {
        return $this->agent_tier->rank() >= self::tierOf($agent)->rank();
    }

    /** Nível mínimo de pacote para usar o agente. */
    public static function tierOf(Agent $agent): AgentTier
    {
        $definicao = $agent->currentVersion?->definition ?? [];
        $coordena = $definicao['coordinates'] ?? null;

        return match (true) {
            $coordena === '*' => AgentTier::Completo,
            filled($coordena) => AgentTier::Directores,
            default => AgentTier::Especialistas,
        };
    }

    public function formattedPrice(): string
    {
        if ($this->isFree()) {
            return 'Grátis';
        }

        return number_format((float) $this->price, 0, ',', ' ').' Kz';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
