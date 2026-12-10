<?php

declare(strict_types=1);

/*
 * API HTTP dos agentes (usada pela página public/index.html e, mais tarde, pelo painel Angular).
 *
 *   GET  api.php?accao=agentes                  -> áreas, agentes, modelo e motor
 *   GET  api.php?accao=historico                -> últimas execuções guardadas
 *   GET  api.php?accao=execucao&id=<registo>    -> uma execução completa
 *   POST api.php  {"agente": "01.1", "pedido": "...", "stream": true}
 *        stream=false -> uma resposta JSON no fim
 *        stream=true  -> NDJSON: {"evento":"progresso",...} durante o trabalho e {"evento":"resultado",...} no fim
 *
 * Cabeçalho obrigatório: X-Marksuite-Token: <MARKSUITE_API_TOKEN do .env>
 * Um pedido ao Director-Geral pode demorar vários minutos (várias chamadas encadeadas).
 */

use Anthropic\Core\Exceptions\APIStatusException;

require __DIR__ . '/../bootstrap.php';

$json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

$origem = getenv('MARKSUITE_CORS_ORIGEM') ?: '';
if ($origem !== '') {
    header("Access-Control-Allow-Origin: {$origem}");
    header('Access-Control-Allow-Headers: Content-Type, X-Marksuite-Token');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$responder = static function (int $codigo, array $corpo) use ($json): never {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($corpo, $json);
    exit;
};

$tokenEsperado = getenv('MARKSUITE_API_TOKEN') ?: '';
$tokenRecebido = $_SERVER['HTTP_X_MARKSUITE_TOKEN'] ?? '';
if ($tokenEsperado === '' || $tokenEsperado === 'troque-este-token' || !hash_equals($tokenEsperado, $tokenRecebido)) {
    $responder(401, ['erro' => 'Não autorizado. Configure MARKSUITE_API_TOKEN no .env e envie-o em X-Marksuite-Token.']);
}

$config = require __DIR__ . '/../config/config.php';
$accao = $_GET['accao'] ?? '';

/* ─────────── Consultas ─────────── */

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($accao === 'agentes') {
        $s = marksuite();
        $agentes = array_map(static fn (array $a) => [
            'id' => $a['id'],
            'nome' => $a['nome'],
            'area' => $a['area'],
            'missao' => $a['missao'],
            'entregas' => $a['entregas'],
            'prioritario' => !empty($a['prioritario']),
            'coordena' => !empty($a['coordena']),
            'pesquisa_web' => !empty($a['pesquisa_web']),
        ], array_values($s['catalogo']->todos()));

        $responder(200, [
            'modelo' => $config['modelo'],
            'motor' => $config['motor'],
            'areas' => $s['catalogo']->areas(),
            'agentes' => $agentes,
        ]);
    }

    if ($accao === 'historico') {
        $ficheiros = glob($config['pasta_registos'] . '/*.json') ?: [];
        rsort($ficheiros);
        $lista = [];
        foreach (array_slice($ficheiros, 0, 30) as $f) {
            $d = json_decode((string) file_get_contents($f), true) ?: [];
            $lista[] = [
                'id' => basename($f, '.json'),
                'data' => $d['data'] ?? '',
                'agente' => $d['agente'] ?? '',
                'nome' => $d['nome'] ?? '',
                'pedido' => mb_substr((string) ($d['pedido'] ?? ''), 0, 160),
                'delegacoes' => count($d['delegacoes'] ?? []),
            ];
        }
        $responder(200, ['execucoes' => $lista]);
    }

    if ($accao === 'execucao') {
        $id = basename((string) ($_GET['id'] ?? ''));
        $f = $config['pasta_registos'] . "/{$id}.json";
        if ($id === '' || !preg_match('/^[\w.-]+$/', $id) || !is_file($f)) {
            $responder(404, ['erro' => 'Execução não encontrada.']);
        }
        $responder(200, json_decode((string) file_get_contents($f), true) ?: []);
    }

    $responder(400, ['erro' => 'Acção desconhecida. Use accao=agentes, historico ou execucao.']);
}

/* ─────────── Execução ─────────── */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $responder(405, ['erro' => 'Método não suportado.']);
}

$entrada = json_decode((string) file_get_contents('php://input'), true);
$agente = is_array($entrada) ? (string) ($entrada['agente'] ?? '01.1') : '';
$pedido = is_array($entrada) ? trim((string) ($entrada['pedido'] ?? '')) : '';
$stream = is_array($entrada) && !empty($entrada['stream']);

if ($pedido === '' || mb_strlen($pedido) > 50000) {
    $responder(422, ['erro' => 'O campo "pedido" é obrigatório (máx. 50 000 caracteres).']);
}

set_time_limit(0);
ignore_user_abort(true);

$emitir = null;
if ($stream) {
    header('Content-Type: application/x-ndjson; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    $emitir = static function (array $evento) use ($json): void {
        echo json_encode($evento, $json), "\n";
        flush();
    };
}

$observador = $emitir === null ? null : static fn (string $texto) => $emitir(['evento' => 'progresso', 'texto' => $texto]);
$s = marksuite($observador);

$falhar = static function (int $codigo, array $corpo) use ($emitir, $responder): never {
    if ($emitir !== null) {
        $emitir(['evento' => 'erro'] + $corpo);
        exit;
    }
    $responder($codigo, $corpo);
};

if (!$s['catalogo']->existe($agente)) {
    $falhar(422, ['erro' => "Agente desconhecido: {$agente}"]);
}
if ($s['executor'] === null) {
    $falhar(503, ['erro' => 'O SDK da Anthropic não está instalado no servidor (falta composer install).']);
}

try {
    $resultado = $s['executor']->executar($agente, 'Data de hoje: ' . date('Y-m-d') . "\n\n" . $pedido);
} catch (APIStatusException $e) {
    $falhar(502, ['erro' => "Falha na Claude API: {$e->getMessage()}", 'tipo' => $e->getType()]);
} catch (RuntimeException $e) {
    $falhar(502, ['erro' => $e->getMessage()]);
}

$ficheiro = $s['registo']->guardar($pedido, $resultado);
$final = $resultado + ['registo' => basename($ficheiro, '.md'), 'estado' => 'pendente_validacao', 'motor' => $config['motor']];

if ($emitir !== null) {
    $emitir(['evento' => 'resultado'] + $final);
    exit;
}

$responder(200, $final);
