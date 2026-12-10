<?php

declare(strict_types=1);

/*
 * Linha de comandos dos agentes Mark Seller.
 *
 *   php bin/marksuite.php listar [--prioritarios]
 *   php bin/marksuite.php ficha 02.5
 *   php bin/marksuite.php pedido "Texto do pedido"          (entra pelo Director-Geral)
 *   php bin/marksuite.php agente 04.5 "Texto da tarefa"     (fala directamente com um agente)
 *   php bin/marksuite.php pedido --ficheiro briefing.txt
 */

use Anthropic\Core\Exceptions\APIStatusException;
use MarkSeller\Agentes\Prompts;

require __DIR__ . '/../bootstrap.php';

$args = array_slice($argv, 1);
$comando = array_shift($args) ?? 'ajuda';

$s = marksuite(static fn (string $evento) => fwrite(STDERR, $evento . PHP_EOL));
$catalogo = $s['catalogo'];

$lerTexto = static function (array $args): string {
    if (($args[0] ?? null) === '--ficheiro') {
        $f = $args[1] ?? '';
        if (!is_file($f)) {
            fwrite(STDERR, "Ficheiro não encontrado: {$f}\n");
            exit(1);
        }
        return trim((string) file_get_contents($f));
    }
    return trim(implode(' ', $args));
};

$correr = static function (string $agente, string $texto) use ($s): void {
    if ($texto === '') {
        fwrite(STDERR, "Indique o texto do pedido.\n");
        exit(1);
    }
    if ($s['executor'] === null) {
        fwrite(STDERR, "O SDK da Anthropic não está instalado. Execute primeiro: composer install\n");
        exit(1);
    }
    $pedido = "Data de hoje: " . date('Y-m-d') . "\n\n" . $texto;

    try {
        $resultado = $s['executor']->executar($agente, $pedido);
    } catch (APIStatusException $e) {
        fwrite(STDERR, "Erro da Claude API ({$e->getType()}): {$e->getMessage()}\n");
        exit(1);
    } catch (\RuntimeException $e) {
        fwrite(STDERR, "Erro: {$e->getMessage()}\n");
        exit(1);
    }

    $ficheiro = $s['registo']->guardar($texto, $resultado);

    echo $resultado['resposta'], PHP_EOL, PHP_EOL;
    fwrite(STDERR, sprintf(
        "— %d pedidos à API · %d delegações · ~US$ %s · guardado em %s\n",
        $resultado['uso']['pedidos_api'],
        count($resultado['delegacoes']),
        $resultado['custo_estimado_usd'],
        $ficheiro,
    ));
};

switch ($comando) {
    case 'listar':
        $soPrioritarios = in_array('--prioritarios', $args, true);
        $areaActual = null;
        foreach ($catalogo->todos() as $id => $a) {
            if ($soPrioritarios && empty($a['prioritario'])) {
                continue;
            }
            if ($a['area'] !== $areaActual) {
                $areaActual = $a['area'];
                echo PHP_EOL, "{$areaActual} | {$catalogo->area($areaActual)['nome']}", PHP_EOL;
            }
            $marcas = (empty($a['prioritario']) ? '' : ' ★') . (empty($a['coordena']) ? '' : ' [coordena]') . (empty($a['pesquisa_web']) ? '' : ' [web]');
            echo "  {$id}  {$a['nome']}{$marcas}", PHP_EOL;
        }
        echo PHP_EOL, "★ prioritário · [coordena] pode delegar · [web] pesquisa na internet", PHP_EOL;
        break;

    case 'ficha':
        $id = $args[0] ?? '';
        if (!$catalogo->existe($id)) {
            fwrite(STDERR, "Agente desconhecido: {$id}\n");
            exit(1);
        }
        echo (new Prompts($catalogo))->sistema($id, $catalogo->subordinados($id) !== []), PHP_EOL;
        break;

    case 'pedido':
        $correr('01.1', $lerTexto($args));
        break;

    case 'agente':
        $id = array_shift($args) ?? '';
        if (!$catalogo->existe($id)) {
            fwrite(STDERR, "Agente desconhecido: {$id}. Use: php bin/marksuite.php listar\n");
            exit(1);
        }
        $correr($id, $lerTexto($args));
        break;

    default:
        echo <<<TXT
        Agentes Mark Seller — modelo {$s['config']['modelo']} · motor {$s['config']['motor']}

          php bin/marksuite.php listar [--prioritarios]   Lista os 51 agentes
          php bin/marksuite.php ficha <id>                Mostra o prompt completo de um agente
          php bin/marksuite.php pedido "<texto>"          Pedido ao Director-Geral (distribui pelas áreas)
          php bin/marksuite.php agente <id> "<texto>"     Tarefa directa a um agente
          (em vez do texto pode usar: --ficheiro caminho.txt)

        TXT;
}
