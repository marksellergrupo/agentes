<?php

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\PaymentMethod;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Scopes\ClientScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Pagamento de um período de um pacote. A empresa envia o comprovativo;
 * a Mark Seller confirma e a assinatura fica activa.
 */
class Payment extends Model
{
    use LogsActivity;

    protected $fillable = [
        'client_id', 'plan_id', 'reference', 'amount', 'currency', 'period_days', 'method', 'status',
        'proof_path', 'payer_note', 'admin_note', 'submitted_by', 'decided_by', 'decided_at',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope);
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function formattedAmount(): string
    {
        return number_format((float) $this->amount, 0, ',', ' ').' Kz';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'admin_note', 'decided_by'])->logOnlyDirty();
    }
}
