<?php

declare(strict_types=1);

namespace MarkSeller\Agentes;

use RuntimeException;

/**
 * Motor de TESTES LOCAIS: executa cada volta do agente através do Claude Code (`claude -p`),
 * com a sessão do Claude já iniciada nesta máquina, em vez dos créditos da Claude API.
 *
 * A delegação é feita com saída estruturada (--json-schema): o coordenador responde
 * {"accao": "delegar"|"responder", "delegacoes": [...], "resposta": "..."} e o motor
 * converte isso em blocos tool_use, tal como a Claude API devolveria. Assim o Executor
 * funciona igual nos dois motores.
 *
 * Para produção use o motor 'api' (ClienteClaude).
 */
final class MotorClaudeCode implements MotorModelo
{
    private const FERRAMENTA_DELEGAR = 'delegar_tarefa';

    public function __construct(private array $config)
    {
    }

    public function modelo(): string
    {
        return $this->config['modelo'];
    }

    public function criar(string $sistema, array $mensagens, array $ferramentas, string $esforco): object
    {
        $delegar = null;
        $pesquisaWeb = false;
        foreach ($ferramentas as $f) {
            if (($f['name'] ?? '') === self::FERRAMENTA_DELEGAR) {
                $delegar = $f;
            }
            if (($f['type'] ?? '') === 'web_search_20260318') {
                $pesquisaWeb = true;
            }
        }

        if ($delegar !== null) {
            $sistema .= "\n\n" . $this->protocoloDelegacao();
        }

        $args = [
            $this->binario(),
            '-p',
            '--model', $this->config['modelo'],
            '--effort', $esforco,
            '--output-format', 'json',
            '--no-session-persistence',
            '--setting-sources', '',
            '--strict-mcp-config',
            '--tools', $pesquisaWeb ? 'WebSearch' : '',
        ];
        if ($pesquisaWeb) {
            array_push($args, '--allowedTools', 'WebSearch');
        }
        if ($delegar !== null) {
            array_push($args, '--json-schema', json_encode($this->esquema($delegar), JSON_UNESCAPED_UNICODE));
        }

        $ficheiroSistema = tempnam(sys_get_temp_dir(), 'mks');
        file_put_contents($ficheiroSistema, $sistema);
        array_push($args, '--system-prompt-file', $ficheiroSistema);

        try {
            $saida = $this->executar($args, $this->transcricao($mensagens));
        } finally {
            @unlink($ficheiroSistema);
        }

        $json = json_decode($saida, true);
        if (!is_array($json)) {
            throw new RuntimeException('Resposta inválida do Claude Code: ' . mb_substr($saida, 0, 500));
        }
        if (!empty($json['is_error'])) {
            throw new RuntimeException('Claude Code devolveu erro: ' . ($json['result'] ?? $json['subtype'] ?? 'desconhecido'));
        }

        return $this->converter($json, $delegar !== null);
    }

    /** Converte o resultado do Claude Code numa resposta com a forma da Claude API. */
    private function converter(array $json, bool $comDelegacao): object
    {
        $u = $json['usage'] ?? [];
        $uso = (object) [
            'inputTokens' => (int) ($u['input_tokens'] ?? 0),
            'outputTokens' => (int) ($u['output_tokens'] ?? 0),
            'cacheReadInputTokens' => (int) ($u['cache_read_input_tokens'] ?? 0),
            'cacheCreationInputTokens' => (int) ($u['cache_creation_input_tokens'] ?? 0),
        ];

        $conteudo = [];
        $stop = 'end_turn';

        if ($comDelegacao) {
            $s = $json['structured_output'] ?? json_decode((string) ($json['result'] ?? ''), true);
            if (!is_array($s)) {
                throw new RuntimeException('O coordenador não devolveu a resposta estruturada esperada.');
            }

            if (($s['accao'] ?? '') === 'delegar' && !empty($s['delegacoes'])) {
                if (trim((string) ($s['resposta'] ?? '')) !== '') {
                    $conteudo[] = (object) ['type' => 'text', 'text' => (string) $s['resposta']];
                }
                foreach ($s['delegacoes'] as $d) {
                    $conteudo[] = (object) [
                        'type' => 'tool_use',
                        'id' => 'cc_' . bin2hex(random_bytes(6)),
                        'name' => self::FERRAMENTA_DELEGAR,
                        'input' => $d,
                    ];
                }
                $stop = 'tool_use';
            } else {
                $conteudo[] = (object) ['type' => 'text', 'text' => (string) ($s['resposta'] ?? '')];
            }
        } else {
            $conteudo[] = (object) ['type' => 'text', 'text' => (string) ($json['result'] ?? '')];
        }

        return (object) [
            'stopReason' => $stop,
            'stopDetails' => null,
            'content' => $conteudo,
            'usage' => $uso,
        ];
    }

    /**
     * O Claude Code recebe uma única mensagem por chamada: a conversa do agente
     * (pedido, delegações já feitas e respectivas entregas) é transcrita em texto.
     */
    private function transcricao(array $mensagens): string
    {
        if (count($mensagens) === 1 && is_string($mensagens[0]['content'])) {
            return $mensagens[0]['content'];
        }

        $partes = [];
        foreach ($mensagens as $m) {
            if (is_string($m['content'])) {
                $partes[] = ($m['role'] === 'user' ? "## Pedido recebido\n" : "## A tua resposta anterior\n") . $m['content'];
                continue;
            }
            foreach ($m['content'] as $b) {
                $b = (array) $b;
                switch ($b['type'] ?? '') {
                    case 'text':
                        if (trim((string) $b['text']) !== '') {
                            $partes[] = "## A tua nota anterior\n" . $b['text'];
                        }
                        break;
                    case 'tool_use':
                        $i = (array) $b['input'];
                        $partes[] = "## Delegaste ao agente {$i['agente_id']}\nObjectivo: {$i['objectivo']}\nEntrega pedida: {$i['entrega']}";
                        break;
                    case 'tool_result':
                        $partes[] = (!empty($b['isError']) ? "## Erro na delegação\n" : "## Entrega recebida\n") . $b['content'];
                        break;
                }
            }
        }

        $partes[] = "## Próximo passo\nCom base no que está acima, decide: delegar mais alguma tarefa (só se for mesmo necessário) ou responder com o resultado final consolidado.";

        return implode("\n\n", $partes);
    }

    private function protocoloDelegacao(): string
    {
        return <<<'TXT'
            # Como delegar neste ambiente
            Responde sempre com o objecto JSON pedido:
            - Para delegar: "accao": "delegar", com uma ou mais tarefas em "delegacoes" (cada uma com agente_id, objectivo, contexto, entrega, prazo). Em "resposta" põe só uma nota curta sobre o que estás a pedir.
            - Para concluir: "accao": "responder", "delegacoes": [] e, em "resposta", o resultado final completo em Markdown, no formato indicado acima.
            Depois de delegares, receberás as entregas e voltarás a decidir.
            TXT;
    }

    /** Esquema de saída estruturada para coordenadores, a partir da ferramenta delegar_tarefa. */
    private function esquema(array $ferramenta): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'accao' => ['type' => 'string', 'enum' => ['delegar', 'responder']],
                'delegacoes' => ['type' => 'array', 'items' => $ferramenta['inputSchema']],
                'resposta' => ['type' => 'string'],
            ],
            'required' => ['accao', 'delegacoes', 'resposta'],
            'additionalProperties' => false,
        ];
    }

    /** @param list<string> $args */
    private function executar(array $args, string $entrada): string
    {
        // Sem ANTHROPIC_API_KEY: o Claude Code usa a sessão do Claude e não a conta da API.
        $ambiente = getenv();
        unset($ambiente['ANTHROPIC_API_KEY'], $ambiente['ANTHROPIC_AUTH_TOKEN'], $ambiente['CLAUDECODE']);

        // Pasta neutra, para não carregar CLAUDE.md nem definições de nenhum projecto.
        $pasta = sys_get_temp_dir();

        $proc = proc_open($args, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $pasta, $ambiente);
        if (!is_resource($proc)) {
            throw new RuntimeException('Não foi possível iniciar o Claude Code em ' . $args[0]);
        }

        fwrite($pipes[0], $entrada);
        fclose($pipes[0]);
        $saida = stream_get_contents($pipes[1]);
        $erros = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $codigo = proc_close($proc);

        if ($codigo !== 0 && trim((string) $saida) === '') {
            throw new RuntimeException("Claude Code terminou com código {$codigo}: " . mb_substr((string) $erros, 0, 800));
        }

        return (string) $saida;
    }

    private function binario(): string
    {
        $configurado = $this->config['claude_code_bin'] ?? '';
        if ($configurado !== '' && is_file($configurado)) {
            return $configurado;
        }

        // Binário que vem com a extensão do VS Code (versão mais recente).
        $base = (getenv('USERPROFILE') ?: getenv('HOME')) . '/.vscode/extensions';
        $candidatos = glob($base . '/anthropic.claude-code-*/resources/native-binary/claude{.exe,}', GLOB_BRACE) ?: [];
        if ($candidatos !== []) {
            natsort($candidatos);
            return end($candidatos);
        }

        throw new RuntimeException('Claude Code não encontrado. Defina MARKSUITE_CLAUDE_BIN no .env com o caminho para claude.exe.');
    }
}
