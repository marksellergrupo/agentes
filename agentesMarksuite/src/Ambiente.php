<?php

declare(strict_types=1);

namespace MarkSeller\Agentes;

/**
 * Carrega o ficheiro .env (KEY=VALUE) para o ambiente do processo,
 * sem sobrepor variáveis já definidas no sistema.
 */
final class Ambiente
{
    public static function carregar(string $ficheiro): void
    {
        if (!is_file($ficheiro)) {
            return;
        }

        foreach (file($ficheiro, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linha) {
            $linha = trim($linha);
            if ($linha === '' || str_starts_with($linha, '#') || !str_contains($linha, '=')) {
                continue;
            }

            [$chave, $valor] = array_map('trim', explode('=', $linha, 2));
            $valor = trim($valor, "\"'");

            if ($chave === '' || $valor === '' || getenv($chave) !== false) {
                continue;
            }

            putenv("{$chave}={$valor}");
            $_ENV[$chave] = $valor;
            $_SERVER[$chave] = $valor;
        }
    }
}
