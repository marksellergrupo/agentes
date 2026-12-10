<?php

declare(strict_types=1);

/*
 * Configuração da infraestrutura de agentes.
 * Todos os agentes usam o mesmo modelo: Claude Sonnet 5.5.
 */
return [
    'modelo' => getenv('MARKSUITE_MODELO') ?: 'claude-sonnet-5-5',

    // Motor de execução:
    //   'api'         -> Claude API com ANTHROPIC_API_KEY (produção; exige créditos na Console)
    //   'claude-code' -> Claude Code instalado nesta máquina, com a sessão do Claude (só testes locais)
    'motor' => getenv('MARKSUITE_MOTOR') ?: 'api',
    // Caminho do claude.exe (opcional; por omissão usa o da extensão do VS Code).
    'claude_code_bin' => getenv('MARKSUITE_CLAUDE_BIN') ?: '',

    // Esforço de raciocínio (low | medium | high | xhigh | max).
    // Coordenadores planeiam e consolidam: high. Especialistas: medium.
    'esforco_coordenador' => 'high',
    'esforco_especialista' => 'medium',

    // Limite de tokens de saída por resposta (pedidos não-streaming).
    'max_tokens' => 16000,

    // Hierarquia: Director-Geral (0) -> Director de área (1) -> especialista (2).
    // Agentes neste nível ou abaixo deixam de poder delegar.
    'profundidade_maxima' => 2,

    // Protecção de custos: máximo de delegações num único pedido (toda a árvore).
    'max_delegacoes_por_pedido' => 12,

    // Máximo de voltas do ciclo de ferramentas por agente.
    'max_iteracoes' => 15,

    // Pesquisa web (ferramenta do servidor da Anthropic) para agentes com 'pesquisa_web' => true.
    'pesquisa_web_max_usos' => 5,

    // Repetição automática no servidor quando o modelo recusa por engano
    // (fallbacks "default", beta server-side-fallback-2026-07-01).
    'fallback_servidor' => true,

    // Preço por milhão de tokens (USD) do Sonnet 5.5, só para estimativa nos registos.
    'preco_entrada_mtok' => 2.00,
    'preco_saida_mtok' => 10.00,

    'pasta_registos' => __DIR__ . '/../storage/execucoes',
];
