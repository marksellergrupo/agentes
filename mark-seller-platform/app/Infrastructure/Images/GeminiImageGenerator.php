<?php

namespace App\Infrastructure\Images;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Imagens com a Gemini API ("Nano Banana"), com a mesma GEMINI_API_KEY dos agentes.
 * Modelo em GEMINI_IMAGE_MODEL (por omissão gemini-3.1-flash-image).
 */
class GeminiImageGenerator implements ImageGenerator
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function __construct(
        private string $apiKey,
        private string $model,
        private float $price = 0.04,
    ) {
    }

    public function available(): bool
    {
        return $this->apiKey !== '';
    }

    public function pricePerImage(): float
    {
        return $this->price;
    }

    public function generate(string $prompt, string $aspectRatio = '4:5'): array
    {
        if (! $this->available()) {
            throw new RuntimeException('Falta a GEMINI_API_KEY para gerar imagens.');
        }

        $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
            ->timeout(180)
            ->retry(2, 3000, fn ($e) => $e instanceof \Illuminate\Http\Client\RequestException
                && in_array($e->response?->status(), [429, 500, 502, 503, 504], true), throw: false)
            ->post(sprintf(self::URL, $this->model), [
                'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => [
                    'responseModalities' => ['IMAGE'],
                    'imageConfig' => ['aspectRatio' => $aspectRatio],
                ],
            ]);

        if ($response->failed()) {
            $msg = (string) ($response->json('error.message') ?? $response->body());
            // O detalhe técnico fica só no registo (storage/logs); quem usa a plataforma vê uma mensagem simples.
            \Illuminate\Support\Facades\Log::warning('Geração de imagem falhou', ['status' => $response->status(), 'modelo' => $this->model, 'erro' => mb_substr($msg, 0, 1000)]);
            throw new RuntimeException(match ($response->status()) {
                400 => 'O serviço de imagens recusou esta descrição da arte. Reformule o pedido e tente de novo.',
                401, 403, 404 => 'O serviço de imagens não está disponível neste momento. Contacte o suporte da Mark Seller.',
                429 => str_contains($msg, 'free_tier') || str_contains($msg, 'Free Tier')
                    ? 'A geração de imagens ainda não está activa na plataforma. Assim que for activada, use "Gerar a arte".'
                    : 'O serviço de imagens está ocupado. Tente daqui a alguns minutos.',
                default => 'Não foi possível gerar a imagem agora. Tente de novo daqui a pouco.',
            });
        }

        foreach ($response->json('candidates.0.content.parts') ?? [] as $part) {
            $dados = $part['inlineData'] ?? $part['inline_data'] ?? null;
            if ($dados && ! empty($dados['data'])) {
                return ['bytes' => base64_decode($dados['data']), 'mime' => $dados['mimeType'] ?? $dados['mime_type'] ?? 'image/png'];
            }
        }

        $motivo = $response->json('candidates.0.finishReason') ?? $response->json('promptFeedback.blockReason');
        throw new RuntimeException('O serviço de imagens não devolveu nenhuma imagem'.($motivo ? " (motivo: {$motivo})" : '').'. Reformule a descrição da arte.');
    }
}
