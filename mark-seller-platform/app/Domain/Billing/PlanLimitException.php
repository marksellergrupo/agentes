<?php

namespace App\Domain\Billing;

use RuntimeException;

/** O pacote da empresa não permite a acção (sem assinatura, limite atingido, agente não incluído…). */
class PlanLimitException extends RuntimeException
{
}
