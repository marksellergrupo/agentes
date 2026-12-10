<?php

declare(strict_types=1);

namespace MarkSeller\Agentes;

/**
 * Motor que executa uma volta de um agente.
 *
 * A resposta segue a forma de uma mensagem da Claude API:
 *   ->stopReason ('end_turn' | 'tool_use' | 'max_tokens' | 'pause_turn' | 'refusal')
 *   ->content    (blocos com ->type 'text' | 'tool_use' …)
 *   ->usage      (->inputTokens, ->outputTokens, ->cacheReadInputTokens, ->cacheCreationInputTokens)
 *   ->stopDetails (null ou ->category)
 *
 * Implementações: ClienteClaude (Claude API, produção) e MotorClaudeCode (testes locais).
 */
interface MotorModelo
{
    /**
     * @param list<array<string, mixed>> $mensagens
     * @param list<array<string, mixed>> $ferramentas
     */
    public function criar(string $sistema, array $mensagens, array $ferramentas, string $esforco): object;

    public function modelo(): string;
}
