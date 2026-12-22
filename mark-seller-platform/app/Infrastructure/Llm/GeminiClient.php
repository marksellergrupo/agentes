<?php

namespace App\Infrastructure\Llm;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Motor 'gemini': chamada à Gemini API da Google (generateContent).
 *
 * O runtime dos agentes fala no formato da Claude API (ver LlmClient). Este motor traduz
 * nos dois sentidos:
 *   - delegar_tarefa  -> function calling do Gemini (functionDeclarations)
 *   - web_search      -> pesquisa Google do Gemini (google_search)
 *   - resposta        -> blocos 'text' / 'tool_use', stopReason e usage como na Claude API
 *
 * A pesquisa Google só é activada quando o agente não tem ferramentas de delegação:
 * os coordenadores pesquisam através dos especialistas.
 */
final class GeminiClient implements LlmClient
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /** Motivos de paragem que significam bloqueio por políticas de segurança. */
    private const BLOQUEIOS = ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'IMAGE_SAFETY', 'LANGUAGE'];

    public function __construct(
        private string $apiKey,
        private string $defaultModel,
        private int $maxOutputTokens = 32000,
        private int $timeoutSeconds = 300,
    ) {
    }

    public function engine(): string
    {
        return 'gemini';
    }

    public function create(string $model, string $system, array $messages, array $tools, string $effort): object
    {
        if (trim($this->apiKey) === '') {
            \Illuminate\Support\Facades\Log::warning('Motor de IA sem chave: defina GEMINI_API_KEY no .env.');
            throw new RuntimeException('O motor de IA não está configurado. Contacte o suporte da Mark Seller.');
        }

        // As fichas podem indicar um modelo Claude; neste motor usa-se sempre um modelo Gemini.
        $model = str_starts_with($model, 'gemini') ? $model : $this->defaultModel;

        $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
            ->acceptJson()
            ->timeout($this->timeoutSeconds)
            // Limite de pedidos ou servidor ocupado: tenta de novo, com pausa crescente.
            ->retry(3, fn (int $tentativa) => 3000 * $tentativa, fn ($e) => $this->deveRepetir($e), throw: false)
            ->post(sprintf(self::URL, rawurlencode($model)), $this->pedido($model, $system, $messages, $tools, $effort));

        if ($response->failed()) {
            throw new RuntimeException($this->mensagemDeErro($response));
        }

        return $this->converter((array) $response->json());
    }

    /** Corpo do pedido generateContent. */
    public function pedido(string $model, string $system, array $messages, array $tools, string $effort): array
    {
        $corpo = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $this->conteudos($messages),
            'generationConfig' => ['maxOutputTokens' => $this->maxOutputTokens] + $this->raciocinio($model, $effort),
        ];

        $funcoes = [];
        $pesquisa = false;
        foreach ($tools as $t) {
            if (($t['name'] ?? '') === 'web_search') {
                $pesquisa = true;
            } elseif (isset($t['inputSchema'])) {
                $funcoes[] = [
                    'name' => $t['name'],
                    'description' => $t['description'] ?? '',
                    'parameters' => $this->limparEsquema($t['inputSchema']),
                ];
            }
        }

        if ($funcoes !== []) {
            $corpo['tools'] = [['functionDeclarations' => $funcoes]];
        } elseif ($pesquisa) {
            $corpo['tools'] = [['google_search' => (object) []]];
        }

        return $corpo;
    }

    /**
     * Converte a conversa (formato Claude API) em `contents` do Gemini.
     *
     * @param  list<array{role: string, content: mixed}>  $messages
     */
    private function conteudos(array $messages): array
    {
        $nomes = []; // id da chamada -> nome da função, para as respostas das ferramentas
        $conteudos = [];

        foreach ($messages as $m) {
            $papel = $m['role'] === 'assistant' ? 'model' : 'user';

            if (is_string($m['content'])) {
                $conteudos[] = ['role' => $papel, 'parts' => [['text' => $m['content']]]];

                continue;
            }

            $partes = [];
            foreach ($m['content'] as $bloco) {
                $b = (array) $bloco;

                switch ($b['type'] ?? '') {
                    case 'text':
                        if ((string) $b['text'] === '') {
                            break;
                        }
                        $parte = ['text' => (string) $b['text']];
                        if (! empty($b['signature'])) {
                            $parte['thoughtSignature'] = $b['signature'];
                        }
                        $partes[] = $parte;
                        break;

                    case 'tool_use':
                        $nomes[$b['id']] = $b['name'];
                        $chamada = ['name' => $b['name'], 'args' => (object) (array) $b['input']];
                        if (! empty($b['geminiId'])) {
                            $chamada['id'] = $b['geminiId'];
                        }
                        $parte = ['functionCall' => $chamada];
                        // Os modelos com raciocínio exigem que a assinatura volte com a chamada.
                        if (! empty($b['signature'])) {
                            $parte['thoughtSignature'] = $b['signature'];
                        }
                        $partes[] = $parte;
                        break;

                    case 'tool_result':
                        $id = $b['toolUseID'] ?? '';
                        $resposta = [
                            'name' => $nomes[$id] ?? 'ferramenta',
                            'response' => ! empty($b['isError'])
                                ? ['erro' => (string) $b['content']]
                                : ['resultado' => (string) $b['content']],
                        ];
                        if (str_starts_with($id, 'gmid_')) {
                            $resposta['id'] = substr($id, 5);
                        }
                        $partes[] = ['functionResponse' => $resposta];
                        break;
                }
            }

            if ($partes !== []) {
                $conteudos[] = ['role' => $papel, 'parts' => $partes];
            }
        }

        return $conteudos;
    }

    /** Esforço de raciocínio da plataforma -> configuração de "thinking" do Gemini. */
    private function raciocinio(string $model, string $effort): array
    {
        if (str_starts_with($model, 'gemini-2.5')) {
            $orcamento = match ($effort) {
                'low' => 1024,
                'medium' => 4096,
                'high' => 8192,
                default => -1, // dinâmico
            };

            return ['thinkingConfig' => ['thinkingBudget' => $orcamento]];
        }

        if (preg_match('/^gemini-[3-9]/', $model)) {
            return ['thinkingConfig' => ['thinkingLevel' => in_array($effort, ['low', 'medium'], true) ? 'low' : 'high']];
        }

        return [];
    }

    /** O Gemini aceita um subconjunto do JSON Schema: retira o que não suporta. */
    private function limparEsquema(array $esquema): array
    {
        unset($esquema['additionalProperties'], $esquema['strict'], $esquema['$schema']);

        foreach (['properties'] as $chave) {
            if (isset($esquema[$chave]) && is_array($esquema[$chave])) {
                foreach ($esquema[$chave] as $nome => $sub) {
                    $esquema[$chave][$nome] = is_array($sub) ? $this->limparEsquema($sub) : $sub;
                }
            }
        }
        if (isset($esquema['items']) && is_array($esquema['items'])) {
            $esquema['items'] = $this->limparEsquema($esquema['items']);
        }

        return $esquema;
    }

    /** Converte a resposta do Gemini para a forma de uma mensagem da Claude API. */
    public function converter(array $json): object
    {
        $usage = $this->uso($json['usageMetadata'] ?? []);

        $bloqueio = $json['promptFeedback']['blockReason'] ?? null;
        $candidato = $json['candidates'][0] ?? null;

        if ($candidato === null) {
            return $this->recusa(strtolower((string) ($bloqueio ?? 'sem_resposta')), $usage);
        }

        $motivo = (string) ($candidato['finishReason'] ?? 'STOP');
        if (in_array($motivo, self::BLOQUEIOS, true)) {
            return $this->recusa(strtolower($motivo), $usage);
        }
        if ($motivo === 'MALFORMED_FUNCTION_CALL') {
            throw new RuntimeException('O motor de IA gerou uma resposta inválida. Repita o pedido.');
        }

        $conteudo = [];
        $temChamadas = false;
        foreach ($candidato['content']['parts'] ?? [] as $parte) {
            if (! empty($parte['thought'])) {
                continue; // raciocínio interno: não faz parte da resposta
            }

            if (isset($parte['functionCall'])) {
                $temChamadas = true;
                $apiId = $parte['functionCall']['id'] ?? null;
                $conteudo[] = (object) [
                    'type' => 'tool_use',
                    'id' => $apiId ? 'gmid_'.$apiId : 'gm_'.bin2hex(random_bytes(6)),
                    'geminiId' => $apiId,
                    'name' => (string) $parte['functionCall']['name'],
                    'input' => (array) ($parte['functionCall']['args'] ?? []),
                    'signature' => $parte['thoughtSignature'] ?? null,
                ];
            } elseif (isset($parte['text'])) {
                $conteudo[] = (object) [
                    'type' => 'text',
                    'text' => (string) $parte['text'],
                    'signature' => $parte['thoughtSignature'] ?? null,
                ];
            }
        }

        // Fontes da pesquisa Google, no fim do texto.
        $fontes = $this->fontes($candidato['groundingMetadata'] ?? []);
        if ($fontes !== '' && ! $temChamadas) {
            $conteudo[] = (object) ['type' => 'text', 'text' => $fontes, 'signature' => null];
        }

        return (object) [
            'stopReason' => match (true) {
                $temChamadas => 'tool_use',
                $motivo === 'MAX_TOKENS' => 'max_tokens',
                default => 'end_turn',
            },
            'stopDetails' => null,
            'content' => $conteudo,
            'usage' => $usage,
        ];
    }

    private function uso(array $u): object
    {
        $prompt = (int) ($u['promptTokenCount'] ?? 0) + (int) ($u['toolUsePromptTokenCount'] ?? 0);
        $cache = (int) ($u['cachedContentTokenCount'] ?? 0);

        return (object) [
            // Como na Claude API: inputTokens não inclui o que veio da cache.
            'inputTokens' => max(0, $prompt - $cache),
            // O raciocínio é cobrado como saída.
            'outputTokens' => (int) ($u['candidatesTokenCount'] ?? 0) + (int) ($u['thoughtsTokenCount'] ?? 0),
            'cacheReadInputTokens' => $cache,
            'cacheCreationInputTokens' => 0,
        ];
    }

    private function recusa(string $categoria, object $usage): object
    {
        return (object) [
            'stopReason' => 'refusal',
            'stopDetails' => (object) ['category' => $categoria],
            'content' => [],
            'usage' => $usage,
        ];
    }

    private function fontes(array $grounding): string
    {
        $linhas = [];
        foreach ($grounding['groundingChunks'] ?? [] as $chunk) {
            $uri = $chunk['web']['uri'] ?? null;
            if ($uri && ! isset($linhas[$uri])) {
                $titulo = trim((string) ($chunk['web']['title'] ?? '')) ?: $uri;
                $linhas[$uri] = "- [{$titulo}]({$uri})";
            }
        }

        return $linhas === [] ? '' : "\n\n**Fontes consultadas:**\n".implode("\n", $linhas);
    }

    private function deveRepetir(mixed $e): bool
    {
        $status = $e?->response?->status();

        return in_array($status, [429, 500, 502, 503, 504], true) || $e instanceof \Illuminate\Http\Client\ConnectionException;
    }

    private function mensagemDeErro(Response $response): string
    {
        $detalhe = $response->json('error.message') ?? mb_substr($response->body(), 0, 300);

        // O detalhe técnico fica só no registo (storage/logs); quem usa a plataforma vê uma mensagem simples.
        \Illuminate\Support\Facades\Log::warning('Motor de IA falhou', ['status' => $response->status(), 'erro' => mb_substr((string) $detalhe, 0, 1000)]);

        return match ($response->status()) {
            400 => str_contains((string) $detalhe, 'API key')
                ? 'O motor de IA não está disponível neste momento. Contacte o suporte da Mark Seller.'
                : 'O motor de IA recusou este pedido. Reformule-o e tente de novo.',
            401, 403, 404 => 'O motor de IA não está disponível neste momento. Contacte o suporte da Mark Seller.',
            429 => 'O motor de IA está ocupado. Tente daqui a alguns minutos.',
            default => 'Não foi possível concluir o pedido agora. Tente de novo daqui a pouco.',
        };
    }
}
