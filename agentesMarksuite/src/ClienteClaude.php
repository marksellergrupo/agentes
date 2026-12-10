<?php

declare(strict_types=1);

namespace MarkSeller\Agentes;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;

/**
 * Único ponto de chamada à Claude API. Todos os agentes passam por aqui,
 * com o mesmo modelo (Claude Sonnet 5.5 por omissão).
 */
final class ClienteClaude implements MotorModelo
{
    public function __construct(
        private Client $client,
        private array $config,
    ) {
    }

    public static function criarPadrao(array $config): self
    {
        // Lê ANTHROPIC_API_KEY do ambiente, ou um perfil de `ant auth login`.
        return new self(new Client(), $config);
    }

    /**
     * @param list<array<string, mixed>> $mensagens
     * @param list<array<string, mixed>> $ferramentas
     */
    public function criar(string $sistema, array $mensagens, array $ferramentas, string $esforco): BetaMessage
    {
        $params = [
            'model' => $this->config['modelo'],
            'maxTokens' => $this->config['max_tokens'],
            'system' => [['type' => 'text', 'text' => $sistema]],
            'messages' => $mensagens,
            'outputConfig' => ['effort' => $esforco],
            // Cache automático do prefixo (sistema + histórico) entre voltas do ciclo.
            'cacheControl' => ['type' => 'ephemeral'],
        ];

        if ($ferramentas !== []) {
            $params['tools'] = $ferramentas;
        }

        if ($this->config['fallback_servidor']) {
            // Se o modelo recusar por engano, o servidor repete no modelo recomendado.
            $params['fallbacks'] = 'default';
            $params['betas'] = ['server-side-fallback-2026-07-01'];
        }

        return $this->client->beta->messages->create(...$params);
    }

    public function modelo(): string
    {
        return $this->config['modelo'];
    }
}
