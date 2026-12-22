<?php

namespace App\Infrastructure\Llm;

/**
 * Orçamento de um pedido completo (toda a árvore de delegações):
 * conta tokens e custo e diz quando parar de delegar.
 */
final class TokenBudget
{
    public int $apiCalls = 0;

    public int $inputTokens = 0;

    public int $outputTokens = 0;

    public int $cacheRead = 0;

    public int $cacheWrite = 0;

    public int $delegations = 0;

    /** Custos fora dos tokens (ex.: imagens geradas), em USD. */
    public float $extraUsd = 0.0;

    public int $images = 0;

    public function __construct(
        private int $maxDelegations,
        private float $maxCostUsd,
        private float $priceInputMtok,
        private float $priceOutputMtok,
    ) {
    }

    public static function fromConfig(): self
    {
        $gemini = config('agents.engine') === 'gemini';

        return new self(
            (int) config('agents.max_delegations_per_request'),
            (float) config('agents.max_cost_usd_per_request'),
            (float) config($gemini ? 'agents.gemini_price_input_mtok' : 'agents.price_input_mtok'),
            (float) config($gemini ? 'agents.gemini_price_output_mtok' : 'agents.price_output_mtok'),
        );
    }

    /** @return array{api_calls: int, input_tokens: int, output_tokens: int, cache_read_tokens: int, cache_write_tokens: int} */
    public static function usageOf(object $response): array
    {
        $u = $response->usage;

        return [
            'api_calls' => 1,
            'input_tokens' => (int) $u->inputTokens,
            'output_tokens' => (int) $u->outputTokens,
            'cache_read_tokens' => (int) ($u->cacheReadInputTokens ?? 0),
            'cache_write_tokens' => (int) ($u->cacheCreationInputTokens ?? 0),
        ];
    }

    /** @param array{api_calls: int, input_tokens: int, output_tokens: int, cache_read_tokens: int, cache_write_tokens: int} $u */
    public function add(array $u): void
    {
        $this->apiCalls += $u['api_calls'];
        $this->inputTokens += $u['input_tokens'];
        $this->outputTokens += $u['output_tokens'];
        $this->cacheRead += $u['cache_read_tokens'];
        $this->cacheWrite += $u['cache_write_tokens'];
    }

    /** Estimativa simples (preços base; o cache reduz o custo real das leituras). */
    public function cost(?array $u = null): float
    {
        $in = $u ? $u['input_tokens'] : $this->inputTokens;
        $out = $u ? $u['output_tokens'] : $this->outputTokens;
        $read = $u ? $u['cache_read_tokens'] : $this->cacheRead;
        $write = $u ? $u['cache_write_tokens'] : $this->cacheWrite;

        $entrada = $in + $write * 1.25 + $read * 0.05;

        $extra = $u ? 0.0 : $this->extraUsd;

        return round($entrada / 1_000_000 * $this->priceInputMtok + $out / 1_000_000 * $this->priceOutputMtok + $extra, 4);
    }

    /** Devolve o motivo pelo qual não se pode delegar mais, ou null se ainda se pode. */
    public function blockDelegationReason(): ?string
    {
        if ($this->delegations >= $this->maxDelegations) {
            return 'Limite de delegações deste pedido atingido. Conclui com a informação que já tens e indica o que ficou por fazer.';
        }

        if ($this->cost() >= $this->maxCostUsd) {
            return 'Orçamento de custo deste pedido atingido. Conclui com a informação que já tens e indica o que ficou por fazer.';
        }

        return null;
    }
}
