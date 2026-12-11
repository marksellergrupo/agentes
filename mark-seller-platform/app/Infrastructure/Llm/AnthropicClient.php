<?php

namespace App\Infrastructure\Llm;

use Anthropic\Client;

/**
 * Motor 'api': chamada à Claude API (Messages API).
 */
final class AnthropicClient implements LlmClient
{
    public function __construct(private Client $client)
    {
    }

    public function create(string $model, string $system, array $messages, array $tools, string $effort): object
    {
        $params = [
            'model' => $model,
            'maxTokens' => config('agents.max_tokens'),
            'system' => [['type' => 'text', 'text' => $system]],
            'messages' => $messages,
            'outputConfig' => ['effort' => $effort],
            // Cache automático do prefixo (sistema + histórico) entre voltas do ciclo.
            'cacheControl' => ['type' => 'ephemeral'],
        ];

        if ($tools !== []) {
            $params['tools'] = $tools;
        }

        if (config('agents.server_fallback')) {
            // Se o modelo recusar por engano, o servidor repete no modelo recomendado.
            $params['fallbacks'] = 'default';
            $params['betas'] = ['server-side-fallback-2026-07-01'];
        }

        return $this->client->beta->messages->create(...$params);
    }

    public function engine(): string
    {
        return 'api';
    }
}
