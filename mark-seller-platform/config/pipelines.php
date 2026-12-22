<?php

/*
 * Pipelines: trabalho da agência feito por vários agentes, com dependências entre passos.
 * Um passo começa quando todos os passos de que depende estão concluídos; passos sem
 * dependência entre si correm em paralelo (cada um é um job na fila).
 *
 * Cada passo:
 *   agente      código da ficha (agents/*.yaml); corre sem delegar (custo controlado)
 *   titulo      nome curto (aparece no portal)
 *   depende_de  chaves dos passos anteriores cuja entrega este passo recebe
 *   objectivo   o que o agente tem de fazer
 *   entrega     o que deve entregar e em que forma
 *   checkpoint  true: no modo "supervisionado" a empresa aprova antes de seguir;
 *               no modo "automatico" segue sozinho
 *   gera_dossie true: a entrega passa a ser o dossiê do cliente (lido por todos os agentes daqui em diante)
 *
 * Nenhum passo publica, envia, gasta verba ou contacta alguém.
 */

$semInventar = 'Usa a pesquisa na internet quando a tiveres e indica a fonte de cada dado. O que não conseguires confirmar marca como [A CONFIRMAR].';

return [
    // O onboarding começa sozinho quando a empresa se regista (ou quando o pacote fica activo).
    'auto_onboarding' => (bool) env('PIPELINE_AUTO_ONBOARDING', true),

    // Tecto de custo de IA de um pipeline inteiro (USD). Ao atingi-lo, o pipeline pára.
    'max_cost_usd' => (float) env('PIPELINE_MAX_COST_USD', 8.0),

    'onboarding' => [
        'nome' => 'Diagnóstico e estratégia inicial',
        'descricao' => 'Assim que a empresa se regista, a agência estuda o mercado e o público, define o posicionamento, monta o dossiê do cliente e propõe o plano de marketing e de mídia.',
        'passos' => [
            [
                'chave' => 'mercado',
                'agente' => '01.3',
                'titulo' => 'Pesquisa de mercado e nicho',
                'depende_de' => [],
                'objectivo' => 'Identificar o nicho exacto em que a empresa actua e analisar o mercado e os concorrentes, para orientar toda a estratégia da agência.',
                'entrega' => 'Nicho e subnicho (com justificação); dimensão e tendências do mercado na localização da empresa; '
                    .'3 a 6 concorrentes reais (nome, presença digital, o que comunicam, pontos fortes e fracos, anúncios visíveis); '
                    .'oportunidades e ameaças; sazonalidade relevante. '.$semInventar,
            ],
            [
                'chave' => 'publico',
                'agente' => '05.2',
                'titulo' => 'Público-alvo e personas',
                'depende_de' => [],
                'objectivo' => 'Definir o público-alvo da empresa e as personas que as campanhas vão atingir.',
                'entrega' => '2 a 3 personas (perfil, dores, desejos, objecções, onde estão online, o que as faz comprar); '
                    .'segmentação sugerida para anúncios (idade, localização, interesses, comportamentos); '
                    .'jornada de compra resumida. '.$semInventar,
            ],
            [
                'chave' => 'posicionamento',
                'agente' => '04.2',
                'titulo' => 'Posicionamento e mensagem',
                'depende_de' => ['mercado', 'publico'],
                'objectivo' => 'Definir o posicionamento da marca face aos concorrentes e às personas.',
                'entrega' => 'Proposta de valor numa frase; diferenciais (só os que o briefing ou a pesquisa sustentam); '
                    .'mensagens-chave por persona; tom de voz (se a empresa não o definiu); 3 ângulos criativos para campanhas.',
            ],
            [
                'chave' => 'dossie',
                'agente' => '01.2',
                'titulo' => 'Dossiê do cliente',
                'depende_de' => ['mercado', 'publico', 'posicionamento'],
                'checkpoint' => true,
                'gera_dossie' => true,
                'objectivo' => 'Consolidar o diagnóstico num dossiê do cliente: a referência única que todos os agentes da agência vão usar daqui em diante.',
                'entrega' => 'Um dossiê em Markdown, curto e factual (máximo de 900 palavras), com: nicho, mercado e concorrentes, personas, '
                    .'posicionamento e mensagens, canais prioritários, objectivo principal e metas iniciais, riscos e informação em falta. '
                    .'No fim, um bloco ```json com esta forma: {"nicho": "", "subnicho": "", "proposta_valor": "", "personas": [""], '
                    .'"concorrentes": [""], "diferenciais": [""], "tom_de_voz": "", "canais_prioritarios": [""], "objectivo_principal": "", '
                    .'"informacao_em_falta": [""]}.',
            ],
            [
                'chave' => 'estrategia',
                'agente' => '04.3',
                'titulo' => 'Plano de marketing (30 dias)',
                'depende_de' => ['dossie'],
                'objectivo' => 'Propor o plano de marketing dos primeiros 30 dias, alinhado com o dossiê e com o objectivo principal da empresa.',
                'entrega' => 'Objectivo e KPIs do mês; funil (atracção, conversão, retenção) com as acções de cada etapa; '
                    .'temas e linhas editoriais; campanhas a criar (nome, objectivo, persona, ângulo, canal); cronograma semana a semana.',
            ],
            [
                'chave' => 'plano_midia',
                'agente' => '05.1',
                'titulo' => 'Plano de mídia paga',
                'depende_de' => ['dossie', 'estrategia'],
                'checkpoint' => true,
                'objectivo' => 'Propor o plano de mídia paga para as campanhas do plano de marketing, dentro da verba mensal indicada pela empresa.',
                'entrega' => 'Plataformas (Meta, Google, TikTok, LinkedIn) e porquê; estrutura de campanhas e conjuntos; divisão da verba em Kz '
                    .'(se a empresa não indicou verba, propõe um mínimo para testar e marca-o [A CONFIRMAR]); públicos; métricas-alvo '
                    .'(CPL, CPA, CTR) como estimativas explícitas; plano de testes A/B. As campanhas serão criadas PAUSADAS e só a empresa as activa: '
                    .'nada é lançado nem gasto sem essa activação.',
            ],
        ],
    ],
];
