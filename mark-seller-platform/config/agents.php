<?php

/*
 * Configuração do motor de agentes da Mark Seller.
 */
return [
    // Credencial da Claude API (Console da Anthropic), só para o motor 'api'.
    'anthropic_api_key' => env('ANTHROPIC_API_KEY'),

    // Pasta das fichas YAML (fonte de verdade, versionada no Git).
    'path' => base_path('agents'),

    // Modelo por omissão de todos os agentes (a ficha pode indicar outro em `model`).
    'model' => env('AGENTS_MODEL', 'claude-sonnet-5-5'),

    // Motor de execução:
    //   'api'         -> Claude API com ANTHROPIC_API_KEY (produção; exige créditos na Console)
    //   'claude-code' -> Claude Code desta máquina (`claude -p`), com a sessão do Claude (só testes locais)
    'engine' => env('AGENTS_ENGINE', 'api'),
    'claude_code_bin' => env('AGENTS_CLAUDE_BIN', ''),

    // Esforço de raciocínio (low | medium | high | xhigh | max).
    'effort_coordinator' => env('AGENTS_EFFORT_COORDINATOR', 'high'),
    'effort_specialist' => env('AGENTS_EFFORT_SPECIALIST', 'medium'),

    // Limite de tokens de saída por resposta.
    'max_tokens' => 16000,

    // Hierarquia: Director-Geral (0) -> director de área (1) -> especialista (2).
    'max_depth' => 2,

    // Protecções de custo (TokenBudget), por pedido (toda a árvore de delegações).
    'max_delegations_per_request' => (int) env('AGENTS_MAX_DELEGATIONS', 12),
    'max_iterations' => 15,
    'max_cost_usd_per_request' => (float) env('AGENTS_MAX_COST_USD', 5.0),

    // Pesquisa web (ferramenta do servidor da Anthropic) para agentes com `web_search`.
    'web_search_max_uses' => 5,

    // Repetição automática no servidor quando o modelo recusa por engano.
    'server_fallback' => true,

    // Preço por milhão de tokens (USD), só para estimativa.
    'price_input_mtok' => 2.00,
    'price_output_mtok' => 10.00,

    // Tempo máximo de um pedido completo na fila (segundos).
    'job_timeout' => 1800,
];
