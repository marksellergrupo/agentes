<?php

declare(strict_types=1);

namespace MarkSeller\Agentes;

use Anthropic\Core\Exceptions\APIStatusException;
use Throwable;

/**
 * Executa um agente. Coordenadores (Director-Geral e directores de área) recebem a
 * ferramenta delegar_tarefa e podem chamar outros agentes; especialistas respondem directamente.
 *
 *   Director-Geral (nível 0) -> Director de área (nível 1) -> especialista (nível 2)
 */
final class Executor
{
    private const FERRAMENTA_DELEGAR = 'delegar_tarefa';

    private int $delegacoes = 0;

    /** @var list<array<string, mixed>> */
    private array $arvore = [];

    /** @var array<string, int> */
    private array $uso = [];

    /** @var callable(string): void */
    private $observador;

    public function __construct(
        private Catalogo $catalogo,
        private Prompts $prompts,
        private MotorModelo $claude,
        private array $config,
        ?callable $observador = null,
    ) {
        $this->observador = $observador ?? static function (string $evento): void {
        };
    }

    /**
     * @return array{agente: string, nome: string, modelo: string, resposta: string,
     *               delegacoes: list<array<string, mixed>>, uso: array<string, int>, custo_estimado_usd: float}
     */
    public function executar(string $agenteId, string $pedido): array
    {
        $this->delegacoes = 0;
        $this->arvore = [];
        $this->uso = ['pedidos_api' => 0, 'tokens_entrada' => 0, 'tokens_saida' => 0, 'cache_leitura' => 0, 'cache_escrita' => 0];

        $resposta = $this->correr($agenteId, $pedido, 0);

        return [
            'agente' => $agenteId,
            'nome' => $this->catalogo->agente($agenteId)['nome'],
            'modelo' => $this->claude->modelo(),
            'resposta' => $resposta,
            'delegacoes' => $this->arvore,
            'uso' => $this->uso,
            'custo_estimado_usd' => $this->custoEstimado(),
        ];
    }

    private function correr(string $id, string $mensagem, int $nivel): string
    {
        $ficha = $this->catalogo->agente($id);
        $subordinados = $nivel < $this->config['profundidade_maxima'] ? $this->catalogo->subordinados($id) : [];
        $podeDelegar = $subordinados !== [];

        $ferramentas = [];
        if ($podeDelegar) {
            $ferramentas[] = $this->ferramentaDelegar($subordinados);
        }
        if (!empty($ficha['pesquisa_web'])) {
            $ferramentas[] = [
                'type' => 'web_search_20260318',
                'name' => 'web_search',
                'maxUses' => $this->config['pesquisa_web_max_usos'],
                'userLocation' => ['type' => 'approximate', 'country' => 'AO', 'city' => 'Luanda'],
            ];
        }

        $sistema = $this->prompts->sistema($id, $podeDelegar);
        $esforco = $podeDelegar ? $this->config['esforco_coordenador'] : $this->config['esforco_especialista'];
        $mensagens = [['role' => 'user', 'content' => $mensagem]];

        ($this->observador)(str_repeat('  ', $nivel) . "▶ {$id} {$ficha['nome']} a trabalhar…");

        $resposta = null;
        for ($i = 0; $i < $this->config['max_iteracoes']; $i++) {
            $resposta = $this->claude->criar($sistema, $mensagens, $ferramentas, $esforco);
            $this->contarUso($resposta);

            if ($resposta->stopReason === 'refusal') {
                $categoria = $resposta->stopDetails?->category ?? 'sem categoria';
                return "[O modelo recusou este pedido (categoria: {$categoria}). Reformule o pedido ou trate-o manualmente.]";
            }

            $mensagens[] = ['role' => 'assistant', 'content' => $resposta->content];

            // Pesquisa web longa: o servidor pausa e espera que reenviemos para continuar.
            if ($resposta->stopReason === 'pause_turn') {
                continue;
            }

            if ($resposta->stopReason !== 'tool_use') {
                break;
            }

            $resultados = [];
            foreach ($resposta->content as $bloco) {
                if ($bloco->type === 'tool_use') {
                    $resultados[] = $this->tratarFerramenta($id, $nivel, $bloco->id, $bloco->name, (array) $bloco->input, $subordinados);
                }
            }
            // Todos os resultados numa única mensagem de utilizador.
            $mensagens[] = ['role' => 'user', 'content' => $resultados];
        }

        $texto = $this->extrairTexto($resposta);

        if ($resposta?->stopReason === 'max_tokens') {
            $texto .= "\n\n[Aviso: resposta cortada por atingir o limite de tokens.]";
        } elseif ($resposta?->stopReason === 'tool_use') {
            $texto .= "\n\n[Aviso: atingido o limite de iterações do agente antes de concluir.]";
        }

        ($this->observador)(str_repeat('  ', $nivel) . "✔ {$id} concluído");

        return $texto;
    }

    /**
     * @param array<string, mixed> $entrada
     * @param list<string> $subordinados
     * @return array<string, mixed>
     */
    private function tratarFerramenta(string $id, int $nivel, string $toolUseId, string $nome, array $entrada, array $subordinados): array
    {
        $erro = fn (string $msg) => ['type' => 'tool_result', 'toolUseID' => $toolUseId, 'content' => $msg, 'isError' => true];

        if ($nome !== self::FERRAMENTA_DELEGAR) {
            return $erro("Ferramenta desconhecida: {$nome}");
        }

        foreach (['agente_id', 'objectivo', 'contexto', 'entrega', 'prazo'] as $campo) {
            if (!isset($entrada[$campo]) || !is_string($entrada[$campo])) {
                return $erro("Campo em falta ou inválido: {$campo}");
            }
        }

        $destino = $entrada['agente_id'];
        if (!in_array($destino, $subordinados, true)) {
            return $erro("O agente {$destino} não faz parte da tua equipa. Escolhe um dos agentes listados.");
        }

        if ($this->delegacoes >= $this->config['max_delegacoes_por_pedido']) {
            return $erro('Limite de delegações deste pedido atingido. Conclui com a informação que já tens e indica o que ficou por fazer.');
        }
        $this->delegacoes++;

        $registo = [
            'de' => $id,
            'para' => $destino,
            'nivel' => $nivel + 1,
            'objectivo' => $entrada['objectivo'],
            'entrega' => $entrada['entrega'],
        ];

        try {
            $entrega = $this->correr($destino, $this->prompts->tarefaDelegada($id, $entrada), $nivel + 1);
        } catch (APIStatusException $e) {
            $this->arvore[] = $registo + ['estado' => 'erro', 'erro' => $e->getMessage()];
            return $erro("Falha ao contactar o agente {$destino}: {$e->getMessage()}");
        } catch (Throwable $e) {
            $this->arvore[] = $registo + ['estado' => 'erro', 'erro' => $e->getMessage()];
            return $erro("Erro interno ao executar o agente {$destino}.");
        }

        $this->arvore[] = $registo + ['estado' => 'concluido', 'resultado' => $entrega];

        $nomeDestino = $this->catalogo->agente($destino)['nome'];

        return [
            'type' => 'tool_result',
            'toolUseID' => $toolUseId,
            'content' => "Entrega de {$nomeDestino} ({$destino}):\n\n{$entrega}",
        ];
    }

    /** @param list<string> $subordinados */
    private function ferramentaDelegar(array $subordinados): array
    {
        return [
            'name' => self::FERRAMENTA_DELEGAR,
            'description' => 'Atribui uma tarefa a um agente da tua equipa e devolve a entrega produzida por ele. '
                . 'Usa-a quando a tarefa exige o trabalho especializado desse agente. O agente não vê a tua conversa: '
                . 'o campo contexto tem de conter toda a informação necessária (cliente, sector, localização, objectivos, dados, restrições, '
                . 'e entregas de outros agentes de que dependa). Podes chamar a ferramenta várias vezes na mesma resposta para tarefas independentes.',
            'strict' => true,
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'agente_id' => [
                        'type' => 'string',
                        'enum' => $subordinados,
                        'description' => 'Código do agente que recebe a tarefa (ex.: 02.5).',
                    ],
                    'objectivo' => ['type' => 'string', 'description' => 'O que se pretende alcançar com esta tarefa.'],
                    'contexto' => ['type' => 'string', 'description' => 'Toda a informação de que o agente precisa: cliente, desafio, dados fornecidos, restrições.'],
                    'entrega' => ['type' => 'string', 'description' => 'O que o agente deve apresentar e em que forma.'],
                    'prazo' => ['type' => 'string', 'description' => 'Prazo pedido, ou "não definido".'],
                ],
                'required' => ['agente_id', 'objectivo', 'contexto', 'entrega', 'prazo'],
                'additionalProperties' => false,
            ],
        ];
    }

    private function extrairTexto(?object $resposta): string
    {
        if ($resposta === null) {
            return '';
        }

        $partes = [];
        foreach ($resposta->content as $bloco) {
            if ($bloco->type === 'text') {
                $partes[] = $bloco->text;
            }
        }

        return trim(implode('', $partes));
    }

    private function contarUso(object $resposta): void
    {
        $u = $resposta->usage;
        $this->uso['pedidos_api']++;
        $this->uso['tokens_entrada'] += (int) $u->inputTokens;
        $this->uso['tokens_saida'] += (int) $u->outputTokens;
        $this->uso['cache_leitura'] += (int) ($u->cacheReadInputTokens ?? 0);
        $this->uso['cache_escrita'] += (int) ($u->cacheCreationInputTokens ?? 0);
    }

    /** Estimativa simples (preços base; o cache reduz o custo real das leituras). */
    private function custoEstimado(): float
    {
        $entrada = $this->uso['tokens_entrada'] + $this->uso['cache_escrita'] * 1.25 + $this->uso['cache_leitura'] * 0.05;

        return round(
            $entrada / 1_000_000 * $this->config['preco_entrada_mtok']
            + $this->uso['tokens_saida'] / 1_000_000 * $this->config['preco_saida_mtok'],
            4,
        );
    }
}
