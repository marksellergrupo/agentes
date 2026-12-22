<?php

namespace App\Domain\Clients\Models;

use App\Domain\Clients\Scopes\ClientScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientContact extends Model
{
    protected $fillable = ['client_id', 'name', 'role', 'email', 'phone'];

    protected static function booted(): void
    {
        static::addGlobalScope(new ClientScope('client_id'));
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
