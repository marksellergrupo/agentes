<?php

namespace App\Infrastructure\Images;

/** Gera imagens a partir de uma descrição (artes para redes sociais e anúncios). */
interface ImageGenerator
{
    /** Está configurado (tem chave)? Sem chave, os fluxos continuam mas sem imagem. */
    public function available(): bool;

    /**
     * @param  string  $aspectRatio  ex.: '1:1', '4:5', '9:16', '16:9'
     * @return array{bytes: string, mime: string}
     */
    public function generate(string $prompt, string $aspectRatio = '4:5'): array;

    /** Custo estimado por imagem, em USD. */
    public function pricePerImage(): float;
}
