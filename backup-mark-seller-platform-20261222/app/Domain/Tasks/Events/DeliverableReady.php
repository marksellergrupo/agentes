<?php

namespace App\Domain\Tasks\Events;

use App\Domain\Tasks\Models\Deliverable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Uma entrega está pronta e entrou na fila de validação humana. */
class DeliverableReady
{
    use Dispatchable, SerializesModels;

    public function __construct(public Deliverable $deliverable)
    {
    }
}
