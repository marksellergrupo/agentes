<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Assinatura de uma empresa (uma por empresa). O histórico fica nos pagamentos e no registo de actividade.
 */
class Subscription extends Model
{
    use LogsActivity;

    protected $fillable = ['client_id', 'plan_id', 'status', 'current_period_start', 'current_period_end', 'cancelled_at'];

    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Pode fazer pedidos agora: período experimental ou activa, e dentro do período pago. */
    public function isUsable(): bool
    {
        return in_array($this->status, [SubscriptionStatus::Experimental, SubscriptionStatus::Activa], true)
            && $this->current_period_end !== null
            && $this->current_period_end->isFuture();
    }

    /** Estado real: uma assinatura com o período acabado conta como expirada, mesmo antes de o sistema a marcar. */
    public function effectiveStatus(): SubscriptionStatus
    {
        if (in_array($this->status, [SubscriptionStatus::Experimental, SubscriptionStatus::Activa], true) && ! $this->isUsable()) {
            return SubscriptionStatus::Expirada;
        }

        return $this->status;
    }

    public function daysLeft(): ?int
    {
        return $this->isUsable() ? (int) ceil(now()->diffInDays($this->current_period_end)) : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
