<?php

namespace Tests\Support;

use App\Infrastructure\Images\ImageGenerator;

/** Gerador de imagens falso: devolve um PNG de 1x1 e guarda os pedidos. */
class FakeImageGenerator implements ImageGenerator
{
    /** @var list<array{prompt: string, formato: string}> */
    public array $pedidos = [];

    public function __construct(private bool $disponivel = true)
    {
    }

    public function available(): bool
    {
        return $this->disponivel;
    }

    public function pricePerImage(): float
    {
        return 0.04;
    }

    public function generate(string $prompt, string $aspectRatio = '4:5'): array
    {
        $this->pedidos[] = ['prompt' => $prompt, 'formato' => $aspectRatio];

        return ['bytes' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='), 'mime' => 'image/png'];
    }
}
