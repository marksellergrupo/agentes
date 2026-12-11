<?php

namespace App\Domain\Approvals\Events;

use App\Domain\Approvals\Models\Approval;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Uma pessoa aprovou uma entrega. É o ponto onde, em fases seguintes,
 * se liga a etapa seguinte do fluxo ou uma acção externa (ExecuteApprovedAction).
 */
class TaskApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(public Approval $approval)
    {
    }
}
