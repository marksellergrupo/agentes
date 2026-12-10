<?php

declare(strict_types=1);

namespace MarkSeller\Agentes;

/**
 * Guarda cada execução em storage/execucoes/ (JSON completo + Markdown para leitura),
 * para a equipa humana rever e validar antes de qualquer envio.
 */
final class Registo
{
    public function __construct(private string $pasta)
    {
        if (!is_dir($this->pasta)) {
            mkdir($this->pasta, 0775, true);
        }
    }

    /** @return string caminho do ficheiro Markdown */
    public function guardar(string $pedido, array $resultado): string
    {
        $base = $this->pasta . '/' . date('Ymd-His') . '-' . str_replace('.', '_', $resultado['agente']) . '-' . bin2hex(random_bytes(3));

        $dados = ['data' => date('c'), 'pedido' => $pedido, 'estado' => 'pendente_validacao'] + $resultado;
        file_put_contents("{$base}.json", json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $md = "# {$resultado['nome']} ({$resultado['agente']})\n\n"
            . "- Data: " . date('Y-m-d H:i') . "\n"
            . "- Modelo: {$resultado['modelo']}\n"
            . "- Estado: **pendente de validação humana**\n"
            . "- Delegações: " . count($resultado['delegacoes']) . "\n"
            . "- Custo estimado: US$ {$resultado['custo_estimado_usd']}\n\n"
            . "## Pedido\n\n{$pedido}\n\n## Resposta\n\n{$resultado['resposta']}\n";

        foreach ($resultado['delegacoes'] as $d) {
            $md .= "\n---\n\n### Delegação {$d['de']} → {$d['para']}\n\n**Objectivo:** {$d['objectivo']}\n\n"
                . ($d['estado'] === 'concluido' ? $d['resultado'] : "Erro: {$d['erro']}") . "\n";
        }

        file_put_contents("{$base}.md", $md);

        return "{$base}.md";
    }
}
