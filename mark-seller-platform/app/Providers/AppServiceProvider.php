<?php

namespace App\Providers;

use Anthropic\Client as AnthropicSdk;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Services\AgentRegistry;
use App\Domain\Approvals\Models\Approval;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Plan;
use App\Domain\Clients\Models\Client;
use App\Domain\Tasks\Models\Task;
use App\Infrastructure\Llm\AnthropicClient;
use App\Infrastructure\Llm\ClaudeCodeClient;
use App\Infrastructure\Llm\GeminiClient;
use App\Infrastructure\Images\GeminiImageGenerator;
use App\Infrastructure\Images\ImageGenerator;
use App\Infrastructure\Social\ZernioClient;
use App\Infrastructure\Llm\LlmClient;
use App\Policies\AgentPolicy;
use App\Policies\ApprovalPolicy;
use App\Policies\ClientPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\PlanPolicy;
use App\Policies\TaskPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Motor do modelo, escolhido no .env (AGENTS_ENGINE).
        $this->app->bind(LlmClient::class, function () {
            return match (config('agents.engine')) {
                // Sem chave no .env, o SDK tenta o perfil de `ant auth login`.
                'api' => new AnthropicClient(new AnthropicSdk(apiKey: config('agents.anthropic_api_key') ?: null)),
                'gemini' => new GeminiClient(
                    (string) config('agents.gemini_api_key'),
                    (string) config('agents.gemini_model'),
                    (int) config('agents.gemini_max_tokens'),
                ),
                'claude-code' => new ClaudeCodeClient((string) config('agents.claude_code_bin')),
                default => throw new InvalidArgumentException('AGENTS_ENGINE inválido: '.config('agents.engine')),
            };
        });

        // Artes dos fluxos (Gemini "Nano Banana") e publicação nas redes (Zernio).
        $this->app->bind(ImageGenerator::class, fn () => new GeminiImageGenerator(
            (string) config('agents.gemini_api_key'),
            (string) config('agents.gemini_image_model'),
            (float) config('agents.gemini_image_price'),
        ));
        $this->app->bind(ZernioClient::class, fn () => new ZernioClient(
            (string) config('services.zernio.key'),
            (string) config('services.zernio.url'),
        ));

        // Um registo por execução (o runner pede-lhe para recarregar no início de cada pedido).
        $this->app->scoped(AgentRegistry::class);
    }

    public function boot(): void
    {
        Gate::policy(Client::class, ClientPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(Agent::class, AgentPolicy::class);
        Gate::policy(Approval::class, ApprovalPolicy::class);
        Gate::policy(Plan::class, PlanPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
    }
}
