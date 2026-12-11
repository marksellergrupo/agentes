<?php

use App\Domain\Tasks\Enums\TaskStatus;
use App\Infrastructure\Llm\TokenBudget;

it('só permite as transições de estado previstas', function () {
    expect(TaskStatus::Pendente->podeIrPara(TaskStatus::EmExecucao))->toBeTrue()
        ->and(TaskStatus::EmExecucao->podeIrPara(TaskStatus::AguardaAprovacao))->toBeTrue()
        ->and(TaskStatus::AguardaAprovacao->podeIrPara(TaskStatus::Aprovada))->toBeTrue()
        ->and(TaskStatus::Pendente->podeIrPara(TaskStatus::Aprovada))->toBeFalse()
        ->and(TaskStatus::Aprovada->transicoesPermitidas())->toBe([]);
});

it('recusa transições inválidas', function () {
    TaskStatus::Pendente->garantirTransicao(TaskStatus::Aprovada);
})->throws(LogicException::class);

it('o orçamento conta tokens e custo e bloqueia ao passar o limite', function () {
    $b = new TokenBudget(maxDelegations: 2, maxCostUsd: 0.01, priceInputMtok: 2.0, priceOutputMtok: 10.0);

    $b->add(['api_calls' => 1, 'input_tokens' => 1000, 'output_tokens' => 500, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0]);
    expect($b->cost())->toBe(0.007)->and($b->blockDelegationReason())->toBeNull();

    $b->add(['api_calls' => 1, 'input_tokens' => 1000, 'output_tokens' => 500, 'cache_read_tokens' => 0, 'cache_write_tokens' => 0]);
    expect($b->blockDelegationReason())->toContain('Orçamento');

    $b2 = new TokenBudget(1, 100, 2, 10);
    $b2->delegations = 1;
    expect($b2->blockDelegationReason())->toContain('Limite de delegações');
});
