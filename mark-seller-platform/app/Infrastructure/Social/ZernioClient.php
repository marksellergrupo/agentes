<?php

namespace App\Infrastructure\Social;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Publicação nas redes sociais através do Zernio (Instagram, Facebook, TikTok, LinkedIn, X…).
 * Cada empresa da plataforma tem um "perfil" no Zernio, onde liga as suas contas.
 * Chave em ZERNIO_API_KEY (painel do Zernio > API keys).
 */
class ZernioClient
{
    /** Redes que a empresa pode ligar a partir do portal. */
    public const PLATAFORMAS = [
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'tiktok' => 'TikTok',
        'linkedin' => 'LinkedIn',
        'twitter' => 'X (Twitter)',
    ];

    public function __construct(private string $apiKey, private string $baseUrl)
    {
    }

    public function configured(): bool
    {
        return $this->apiKey !== '';
    }

    /** Perfil do Zernio de uma empresa (procura pelo id da plataforma; cria se não existir). */
    public function ensureProfile(int $clientId, string $nome, ?string $profileId): string
    {
        if (filled($profileId)) {
            return $profileId;
        }

        $externo = "markseller-empresa-{$clientId}";
        $existentes = $this->check($this->http()->get('/profiles', ['externalId' => $externo]))->json('profiles') ?? [];
        foreach ($existentes as $p) {
            if (($p['externalId'] ?? null) === $externo) {
                return (string) ($p['_id'] ?? $p['id']);
            }
        }

        $criado = $this->check($this->http()->post('/profiles', ['name' => "{$nome} (#{$clientId})", 'externalId' => $externo]));

        return (string) ($criado->json('profile._id') ?? $criado->json('profile.id'));
    }

    /** @return list<array{id: string, platform: string, username: ?string, nome: ?string}> */
    public function accounts(string $profileId): array
    {
        $contas = $this->check($this->http()->get('/accounts', ['profileId' => $profileId]))->json('accounts') ?? [];

        return array_values(array_map(fn (array $a) => [
            'id' => (string) ($a['_id'] ?? $a['id'] ?? $a['accountId']),
            'platform' => (string) $a['platform'],
            'username' => $a['username'] ?? null,
            'nome' => $a['displayName'] ?? $a['name'] ?? null,
        ], array_filter($contas, fn ($a) => ($a['isActive'] ?? true) !== false)));
    }

    /** Endereço para a empresa autorizar a sua conta na rede social (OAuth). */
    public function connectUrl(string $profileId, string $platform, string $voltarPara): string
    {
        return (string) $this->check($this->http()->get("/connect/{$platform}", [
            'profileId' => $profileId,
            'redirect_url' => $voltarPara,
        ]))->json('authUrl');
    }

    /** Envia a imagem para o Zernio e devolve o endereço a usar no post. */
    public function uploadImage(string $bytes, string $mime, string $filename): string
    {
        $pre = $this->check($this->http()->post('/media/presign', [
            'filename' => $filename,
            'contentType' => $mime,
            'size' => strlen($bytes),
        ]));

        $put = Http::timeout(120)->withBody($bytes, $mime)->put((string) $pre->json('uploadUrl'));
        if ($put->failed()) {
            throw new RuntimeException("Falha ao enviar a imagem para o Zernio ({$put->status()}).");
        }

        return (string) $pre->json('publicUrl');
    }

    /**
     * Cria o post: publica já ou agenda.
     *
     * @param  list<array{platform: string, accountId: string}>  $contas
     * @return array<string, mixed>
     */
    public function createPost(string $texto, ?string $imagemUrl, array $contas, ?\DateTimeInterface $agendarPara, string $chave): array
    {
        $corpo = [
            'content' => $texto,
            'platforms' => $contas,
        ];
        if ($imagemUrl) {
            $corpo['mediaItems'] = [['type' => 'image', 'url' => $imagemUrl]];
        }
        if ($agendarPara) {
            $corpo['scheduledFor'] = $agendarPara->format('Y-m-d\TH:i:s');
            $corpo['timezone'] = config('services.zernio.timezone', 'Africa/Luanda');
        } else {
            $corpo['publishNow'] = true;
        }

        return $this->check($this->http()->withHeaders(['Idempotency-Key' => $chave])->post('/posts', $corpo))->json() ?? [];
    }

    private function http(): PendingRequest
    {
        if (! $this->configured()) {
            throw new RuntimeException('A publicação nas redes ainda não está configurada (falta ZERNIO_API_KEY no .env).');
        }

        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout(60);
    }

    private function check(Response $r): Response
    {
        if ($r->successful()) {
            return $r;
        }

        $msg = $r->json('error.message') ?? $r->json('error') ?? $r->json('message') ?? $r->body();
        $msg = is_string($msg) ? $msg : json_encode($msg);

        throw new RuntimeException(match ($r->status()) {
            401 => 'A chave do Zernio é inválida (ZERNIO_API_KEY).',
            403 => "O Zernio recusou o pedido (permissões da chave): {$msg}",
            409 => 'Este post já foi enviado para esta conta nas últimas 24 horas.',
            429 => 'Limite de pedidos do Zernio atingido. Tente daqui a pouco.',
            default => "Erro do Zernio ({$r->status()}): {$msg}",
        });
    }
}
