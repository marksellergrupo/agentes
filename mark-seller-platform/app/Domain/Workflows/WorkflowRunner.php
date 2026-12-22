<?php

namespace App\Domain\Workflows;

use App\Domain\Orchestration\AgentRunner;
use App\Domain\Tasks\Models\Task;
use App\Domain\Tasks\Models\TaskRun;
use App\Domain\Workflows\Enums\SocialPostStatus;
use App\Domain\Workflows\Models\SocialPost;
use App\Domain\Workflows\Models\TaskAsset;
use App\Infrastructure\Images\ImageGenerator;
use App\Infrastructure\Llm\LlmClient;
use App\Infrastructure\Llm\TokenBudget;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Corre um fluxo: os agentes trabalham em sequência e cada um recebe o pedido da empresa
 * e tudo o que os anteriores entregaram. Ex.: Design (arte) -> Copy (legenda) -> Redes (publicação).
 *
 * Os passos com gera_imagem produzem a arte real (Gemini); o passo com cria_post deixa
 * o post pronto para a empresa aprovar e publicar.
 */
class WorkflowRunner
{
    public function __construct(
        private AgentRunner $agents,
        private ImageGenerator $images,
        private LlmClient $llm,
    ) {
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return config('workflows', []);
    }

    /** @return array<string, mixed>|null */
    public static function get(?string $key): ?array
    {
        return $key === null ? null : (self::all()[$key] ?? null);
    }

    /** @return list<string> Códigos dos agentes que o fluxo usa (para as regras do pacote). */
    public static function agentCodes(string $key): array
    {
        $f = self::get($key) ?? [];

        return array_values(array_unique(array_merge([$f['responsavel'] ?? null], array_column($f['passos'] ?? [], 'agente'))));
    }

    /** @return array{text: string, run: TaskRun, budget: TokenBudget} */
    public function run(Task $root, ?string $feedback = null): array
    {
        $fluxo = self::get($root->workflow) ?? throw new \InvalidArgumentException("Fluxo desconhecido: {$root->workflow}");
        $budget = $this->agents->begin();
        $inicio = hrtime(true);

        $pedido = $this->pedido($root);
        $feitos = [];      // [['titulo', 'agente', 'nome', 'texto']]
        $asset = null;
        $post = null;

        foreach ($fluxo['passos'] as $i => $passo) {
            $contexto = $pedido;
            if ($feitos !== []) {
                $contexto .= "\n\n# Trabalho já feito pela equipa (usa-o como base; mantém a coerência)\n";
                foreach ($feitos as $f) {
                    $contexto .= "\n## {$f['titulo']}, por {$f['nome']} ({$f['agente']})\n{$f['texto']}\n";
                }
            }
            $contexto .= "\n\nÉs o passo ".($i + 1).' de '.count($fluxo['passos'])." do fluxo \"{$fluxo['nome']}\".";

            [$texto, $passoTask] = $this->agents->runStep($root, $passo['agente'], [
                'objectivo' => $passo['objectivo'],
                'contexto' => $contexto,
                'entrega' => $passo['entrega'],
                'prazo' => $root->due,
            ], $feedback);

            $notaImagem = null;
            if (! empty($passo['gera_imagem'])) {
                [$asset, $notaImagem] = $this->gerarArte($root, $passoTask, $texto, $fluxo['formato_imagem'] ?? '1:1', $budget);
            }

            if (! empty($passo['cria_post'])) {
                $post = $this->guardarPost($root, $texto, $feitos, $asset);
            }

            $feitos[] = [
                'titulo' => $passo['titulo'],
                'agente' => $passo['agente'],
                'nome' => $passoTask->agent->name,
                'texto' => $this->limpar($texto).($notaImagem ? "\n\n_{$notaImagem}_" : ''),
            ];
        }

        $texto = $this->resumo($fluxo, $feitos, $post);

        $run = TaskRun::create([
            'task_id' => $root->id,
            'agent_version_id' => $root->agent->current_version_id,
            'engine' => $this->llm->engine(),
            'model' => 'fluxo:'.$root->workflow,
            'input' => $pedido,
            'output' => $texto,
            'status' => 'concluida',
            'stop_reason' => 'end_turn',
            'api_calls' => $budget->apiCalls,
            'input_tokens' => $budget->inputTokens,
            'output_tokens' => $budget->outputTokens,
            'cost_usd' => $budget->cost(),
            'duration_ms' => (int) ((hrtime(true) - $inicio) / 1_000_000),
        ]);

        return ['text' => $texto, 'run' => $run, 'budget' => $budget];
    }

    /**
     * Gera (ou volta a gerar) a arte de um pedido de fluxo já feito, a partir da entrega do passo
     * de design, sem voltar a correr os agentes. Útil quando a imagem falhou (ex.: quota da Gemini).
     */
    public function regenerateArt(Task $root): TaskAsset
    {
        $fluxo = self::get($root->workflow) ?? throw new \InvalidArgumentException('Este pedido não é de um fluxo.');
        $codigos = collect($fluxo['passos'])->filter(fn ($p) => ! empty($p['gera_imagem']))->pluck('agente')->all();
        if ($codigos === []) {
            throw new \InvalidArgumentException('Este fluxo não tem arte.');
        }

        $passo = $root->descendants()->with(['agent', 'latestDeliverable'])->get()
            ->filter(fn (Task $t) => in_array($t->agent->code, $codigos, true) && $t->latestDeliverable)
            ->last() ?? throw new \RuntimeException('Não encontrei a entrega do design neste pedido.');

        $budget = TokenBudget::fromConfig();
        [$asset, $nota] = $this->gerarArte($root, $passo, $passo->latestDeliverable->content, $fluxo['formato_imagem'] ?? '1:1', $budget);
        if ($asset === null) {
            throw new \RuntimeException((string) $nota);
        }

        $root->forceFill(['cost_usd' => (float) $root->cost_usd + $budget->extraUsd])->save();
        SocialPost::where('task_id', $root->id)
            ->whereIn('status', [SocialPostStatus::Rascunho->value, SocialPostStatus::Falhou->value])
            ->update(['asset_id' => $asset->id]);

        return $asset;
    }

    private function pedido(Task $t): string
    {
        $linhas = ["# Pedido da empresa\n{$t->objective}"];
        if (filled($t->context)) {
            $linhas[] = "Contexto dado pela empresa: {$t->context}";
        }
        if (filled($t->expected_deliverable)) {
            $linhas[] = "O que a empresa quer receber: {$t->expected_deliverable}";
        }

        return implode("\n\n", $linhas);
    }

    /** @return array{0: ?TaskAsset, 1: ?string} */
    private function gerarArte(Task $root, Task $passo, string $texto, string $formato, TokenBudget $budget): array
    {
        if (! $this->images->available()) {
            return [null, 'A imagem não foi gerada: falta configurar a GEMINI_API_KEY. A descrição acima pode ser usada por um designer.'];
        }

        $prompt = $this->bloco($texto, 'imagem') ?? Str::limit(strip_tags($texto), 1500);

        try {
            $img = $this->images->generate($prompt, $formato);
        } catch (Throwable $e) {
            report($e);

            return [null, 'A imagem não foi gerada: '.$e->getMessage()];
        }

        $budget->extraUsd += $this->images->pricePerImage();
        $budget->images++;

        $ext = str_contains($img['mime'], 'jpeg') ? 'jpg' : 'png';
        $path = 'artes/'.($root->client_id ?? 'interno').'/'.Str::uuid().'.'.$ext;
        Storage::disk('local')->put($path, $img['bytes']);

        $asset = TaskAsset::create([
            'task_id' => $root->id,
            'source_task_id' => $passo->id,
            'kind' => 'imagem',
            'disk' => 'local',
            'path' => $path,
            'mime' => $img['mime'],
            'prompt' => $prompt,
            'version' => (int) TaskAsset::where('task_id', $root->id)->max('version') + 1,
        ]);

        return [$asset, 'Arte gerada e anexada ao pedido.'];
    }

    /** @param list<array<string, string>> $feitos */
    private function guardarPost(Task $root, string $texto, array $feitos, ?TaskAsset $asset): SocialPost
    {
        $dados = json_decode((string) $this->bloco($texto, 'json'), true);
        $dados = is_array($dados) ? $dados : [];

        // Sem JSON válido: usa a legenda do passo anterior.
        $legenda = trim((string) ($dados['legenda'] ?? '')) ?: ($feitos !== [] ? end($feitos)['texto'] : $this->limpar($texto));

        return SocialPost::updateOrCreate(['task_id' => $root->id], [
            'client_id' => $root->client_id,
            'asset_id' => $asset?->id ?? SocialPost::where('task_id', $root->id)->value('asset_id'),
            'caption' => $legenda,
            'hashtags' => array_values(array_filter(array_map(fn ($h) => ltrim(trim((string) $h), '#'), (array) ($dados['hashtags'] ?? [])))),
            'platforms' => array_values(array_map('strtolower', (array) ($dados['redes'] ?? ['instagram', 'facebook']))),
            'suggested_time' => $dados['horario'] ?? null,
            'status' => SocialPostStatus::Rascunho,
            'error' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $fluxo
     * @param  list<array<string, string>>  $feitos
     */
    private function resumo(array $fluxo, array $feitos, ?SocialPost $post): string
    {
        $md = "# {$fluxo['nome']}\n\n";

        if ($post) {
            $md .= "## Post pronto a publicar\n\n".$post->fullText()."\n\n";
            if ($post->suggested_time) {
                $md .= "**Melhor horário sugerido:** {$post->suggested_time}  \n";
            }
            if ($post->platforms) {
                $md .= '**Redes sugeridas:** '.implode(', ', array_map('ucfirst', $post->platforms))."\n\n";
            }
            $md .= "---\n\n";
        }

        $md .= "## Como a equipa trabalhou\n\n";
        foreach ($feitos as $n => $f) {
            $md .= '### '.($n + 1).". {$f['titulo']} · {$f['nome']}\n\n{$f['texto']}\n\n";
        }

        return trim($md);
    }

    /** Conteúdo de um bloco ```nome ... ``` (o último, se houver vários). */
    private function bloco(string $texto, string $nome): ?string
    {
        if (preg_match_all('/```'.$nome.'\s*\n?(.*?)```/si', $texto, $m) && $m[1] !== []) {
            return trim(end($m[1]));
        }

        return null;
    }

    /** Tira os blocos técnicos (```imagem, ```json) do texto que as pessoas lêem. */
    private function limpar(string $texto): string
    {
        return trim(preg_replace('/```(imagem|json)\s*.*?```/si', '', $texto));
    }
}
