<?php

namespace Tests\Support;

use App\Infrastructure\Llm\LlmClient;
use Closure;
use RuntimeException;

/**
 * LLM falso para testes: responde por guião, conforme o agente que está a ser executado
 * (identificado pelo código no prompt de sistema, "És o … (04.5)").
 */
class FakeLlm implements LlmClient
{
    /** @var array<string, list<object|Closure>> */
    private array $scripts = [];

    /** @var list<array{agent: string, system: string, messages: array, tools: array}> */
    public array $calls = [];

    public function engine(): string
    {
        return 'fake';
    }

    /** Respostas do agente, por ordem. Cada uma é um objecto de resposta ou um Closure(messages, tools). */
    public function script(string $agentCode, object ...$responses): static
    {
        $this->scripts[$agentCode] = array_merge($this->scripts[$agentCode] ?? [], $responses);

        return $this;
    }

    /** Substitui o guião do agente (descarta as respostas ainda não usadas). */
    public function replace(string $agentCode, object ...$responses): static
    {
        $this->scripts[$agentCode] = $responses;

        return $this;
    }

    public function create(string $model, string $system, array $messages, array $tools, string $effort): object
    {
        if (! preg_match('/^És o .+? \((\d{2}\.\d)\)/m', $system, $m)) {
            throw new RuntimeException('Prompt de sistema sem código de agente.');
        }
        $code = $m[1];
        $this->calls[] = ['agent' => $code, 'system' => $system, 'messages' => $messages, 'tools' => $tools];

        if (empty($this->scripts[$code])) {
            return self::text("Entrega de teste do agente {$code}.");
        }

        $next = array_shift($this->scripts[$code]);

        return $next instanceof Closure ? $next($messages, $tools) : $next;
    }

    /** @return list<string> */
    public function agentsCalled(): array
    {
        return array_column($this->calls, 'agent');
    }

    public static function text(string $text, int $in = 100, int $out = 50): object
    {
        return (object) [
            'stopReason' => 'end_turn',
            'stopDetails' => null,
            'content' => [(object) ['type' => 'text', 'text' => $text]],
            'usage' => self::usage($in, $out),
        ];
    }

    /** Resposta que delega uma ou mais tarefas (tool_use delegar_tarefa). */
    public static function delegate(array ...$tasks): object
    {
        $content = [];
        foreach ($tasks as $t) {
            $content[] = (object) [
                'type' => 'tool_use',
                'id' => 'toolu_'.bin2hex(random_bytes(4)),
                'name' => $t['tool'] ?? 'delegar_tarefa',
                'input' => $t + ['objectivo' => 'Objectivo', 'contexto' => 'Contexto', 'entrega' => 'Entrega', 'prazo' => 'não definido'],
            ];
        }

        return (object) [
            'stopReason' => 'tool_use',
            'stopDetails' => null,
            'content' => $content,
            'usage' => self::usage(200, 80),
        ];
    }

    private static function usage(int $in, int $out): object
    {
        return (object) [
            'inputTokens' => $in,
            'outputTokens' => $out,
            'cacheReadInputTokens' => 0,
            'cacheCreationInputTokens' => 0,
        ];
    }
}
