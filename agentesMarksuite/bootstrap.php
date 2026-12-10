<?php

declare(strict_types=1);

use MarkSeller\Agentes\Ambiente;
use MarkSeller\Agentes\Catalogo;
use MarkSeller\Agentes\ClienteClaude;
use MarkSeller\Agentes\Executor;
use MarkSeller\Agentes\MotorClaudeCode;
use MarkSeller\Agentes\Prompts;
use MarkSeller\Agentes\Registo;

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_file($autoload)) {
    require $autoload;
} else {
    // Sem `composer install`: carrega só as classes do projecto (listar/ficha funcionam, chamadas à API não).
    spl_autoload_register(static function (string $classe): void {
        $prefixo = 'MarkSeller\\Agentes\\';
        if (str_starts_with($classe, $prefixo)) {
            require __DIR__ . '/src/' . str_replace('\\', '/', substr($classe, strlen($prefixo))) . '.php';
        }
    });
}

Ambiente::carregar(__DIR__ . '/.env');

date_default_timezone_set('Africa/Luanda');

/**
 * Monta os serviços partilhados pela linha de comandos e pela API HTTP.
 *
 * 'executor' é null quando o motor 'api' é escolhido mas o SDK da Anthropic não está instalado.
 *
 * @return array{config: array, catalogo: Catalogo, executor: ?Executor, registo: Registo}
 */
function marksuite(?callable $observador = null): array
{
    $config = require __DIR__ . '/config/config.php';
    $catalogo = Catalogo::carregar(__DIR__ . '/config/agentes.php');

    $motor = match ($config['motor']) {
        'claude-code' => new MotorClaudeCode($config),
        'api' => class_exists(\Anthropic\Client::class) ? ClienteClaude::criarPadrao($config) : null,
        default => throw new InvalidArgumentException("MARKSUITE_MOTOR inválido: {$config['motor']} (use 'api' ou 'claude-code')"),
    };

    $executor = $motor === null ? null : new Executor($catalogo, new Prompts($catalogo), $motor, $config, $observador);

    return [
        'config' => $config,
        'catalogo' => $catalogo,
        'executor' => $executor,
        'registo' => new Registo($config['pasta_registos']),
    ];
}
