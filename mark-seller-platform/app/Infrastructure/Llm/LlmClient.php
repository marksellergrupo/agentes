<?php

namespace App\Infrastructure\Llm;

/**
 * Interface própria para o modelo de linguagem: permite trocar de fornecedor ou de motor
 * sem mexer no runtime dos agentes.
 *
 * A resposta segue a forma de uma mensagem da Claude API:
 *   ->stopReason ('end_turn' | 'tool_use' | 'max_tokens' | 'pause_turn' | 'refusal')
 *   ->content    (blocos com ->type 'text' | 'tool_use' …)
 *   ->usage      (->inputTokens, ->outputTokens, ->cacheReadInputTokens, ->cacheCreationInputTokens)
 *   ->stopDetails (null ou ->category)
 */
interface LlmClient
{
    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     */
    public function create(string $model, string $system, array $messages, array $tools, string $effort): object;

    /** Nome do motor, para registo nas execuções ('api', 'gemini', 'claude-code', 'fake'). */
    public function engine(): string;
}
