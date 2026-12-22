<?php

namespace App\Domain\Workflows;

use App\Domain\Clients\Models\Client;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Workflows\Enums\SocialPostStatus;
use App\Domain\Workflows\Models\SocialPost;
use App\Infrastructure\Social\ZernioClient;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Liga as redes sociais de cada empresa e publica os posts aprovados (através do Zernio).
 * Nada é publicado sem a entrega estar aprovada por quem pode aprovar.
 */
class SocialPublisher
{
    /**
     * Conta do Zernio da Mark Seller (ZERNIO_API_KEY no .env). Cada empresa tem lá o seu perfil,
     * onde liga as suas próprias redes.
     */
    public function zernio(?Client $client = null): ZernioClient
    {
        return new ZernioClient((string) config('services.zernio.key'), (string) config('services.zernio.url'));
    }

    public function configured(?Client $client = null): bool
    {
        return $this->zernio()->configured();
    }

    /** Endereço para a empresa autorizar uma rede (Instagram, Facebook…). */
    public function connectUrl(Client $client, string $platform, string $voltarPara): string
    {
        if (! array_key_exists($platform, ZernioClient::PLATAFORMAS)) {
            throw new RuntimeException("Rede não suportada: {$platform}");
        }

        return $this->zernio($client)->connectUrl($this->profile($client), $platform, $voltarPara);
    }

    /** @return list<array{id: string, platform: string, username: ?string, nome: ?string}> */
    public function accounts(Client $client): array
    {
        if (! $this->configured($client) || blank($client->zernio_profile_id)) {
            return [];
        }

        return $this->zernio($client)->accounts($client->zernio_profile_id);
    }

    /** @return array<string, string> id da conta => "Instagram · @loja" */
    public function accountOptions(Client $client): array
    {
        $op = [];
        foreach ($this->accounts($client) as $a) {
            $rede = ZernioClient::PLATAFORMAS[$a['platform']] ?? ucfirst($a['platform']);
            $op[$a['id']] = $rede.' · '.($a['username'] ? '@'.ltrim($a['username'], '@') : ($a['nome'] ?? $a['id']));
        }

        return $op;
    }

    /**
     * Publica já ou agenda o post nas contas escolhidas.
     *
     * @param  list<string>  $accountIds
     */
    public function publish(SocialPost $post, User $by, array $accountIds, ?Carbon $quando = null, ?string $legenda = null): SocialPost
    {
        $task = $post->task()->withoutGlobalScopes()->firstOrFail();

        if (! $by->canApproveFor($task->client_id)) {
            throw new AuthorizationException('Só quem aprova as entregas desta empresa pode publicar.');
        }
        if ($task->status !== TaskStatus::Aprovada) {
            throw new RuntimeException('Aprove a entrega antes de publicar.');
        }
        if (in_array($post->status, [SocialPostStatus::Publicado, SocialPostStatus::Agendado], true)) {
            throw new RuntimeException('Este post já foi publicado ou agendado.');
        }
        if ($accountIds === []) {
            throw new RuntimeException('Escolha pelo menos uma conta.');
        }
        if ($quando && $quando->isPast()) {
            throw new RuntimeException('A data de agendamento já passou.');
        }

        $final = filled($legenda) ? trim($legenda) : $post->fullText();
        if (preg_match('/\[\s*A CONFIRMAR/iu', $final)) {
            throw new RuntimeException('O texto ainda tem marcadores [A CONFIRMAR]. Substitua-os pela informação certa antes de publicar.');
        }

        $client = $post->client;
        $disponiveis = collect($this->accounts($client))->keyBy('id');
        $contas = collect($accountIds)
            ->filter(fn ($id) => $disponiveis->has($id))
            ->map(fn ($id) => ['platform' => $disponiveis[$id]['platform'], 'accountId' => $id])
            ->values()->all();
        if ($contas === []) {
            throw new RuntimeException('As contas escolhidas já não estão ligadas. Volte a ligá-las na página Redes sociais.');
        }

        if (filled($legenda)) {
            // A pessoa editou o texto final no momento de publicar: fica tal como escreveu.
            $post->update(['caption' => trim($legenda), 'hashtags' => []]);
        }

        try {
            $zernio = $this->zernio($client);
            $imagem = null;
            if ($post->asset) {
                $imagem = $zernio->uploadImage($post->asset->bytes(), $post->asset->mime, $post->asset->filename());
            }

            $texto = $post->fullText();
            $chave = 'ms-post-'.$post->id.'-'.md5($texto.json_encode($contas).($quando?->toIso8601String() ?? 'agora'));
            $res = $zernio->createPost($texto, $imagem, $contas, $quando, $chave);
        } catch (Throwable $e) {
            $post->update(['status' => SocialPostStatus::Falhou, 'error' => $e->getMessage()]);

            throw new RuntimeException($e->getMessage(), 0, $e);
        }

        $post->update([
            'status' => $quando ? SocialPostStatus::Agendado : SocialPostStatus::Publicado,
            'scheduled_for' => $quando,
            'published_accounts' => $contas,
            'zernio_post_id' => $res['post']['_id'] ?? $res['post']['id'] ?? null,
            'result' => $res,
            'error' => null,
            'published_by' => $by->id,
            'published_at' => $quando ? null : now(),
        ]);

        activity()->performedOn($task)->causedBy($by)
            ->withProperties(['contas' => $contas, 'agendado' => $quando?->toIso8601String()])
            ->log($quando ? 'post agendado' : 'post publicado');

        return $post->refresh();
    }

    private function profile(Client $client): string
    {
        $id = $this->zernio($client)->ensureProfile($client->id, $client->name, $client->zernio_profile_id);
        if ($client->zernio_profile_id !== $id) {
            $client->forceFill(['zernio_profile_id' => $id])->save();
        }

        return $id;
    }
}
