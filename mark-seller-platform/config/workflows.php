<?php

/*
 * Fluxos: receitas de trabalho em que vários agentes trabalham em sequência,
 * cada um a partir do que os anteriores entregaram. Ex.: Design -> Copy -> Redes sociais.
 *
 * Cada passo:
 *   agente      código da ficha (agents/*.yaml)
 *   titulo      nome curto do passo (aparece no progresso)
 *   objectivo   o que o agente tem de fazer
 *   entrega     o que deve entregar e em que forma
 *   gera_imagem true: a entrega termina com um bloco ```imagem; a plataforma gera a arte com a Gemini
 *   cria_post   true: a entrega termina com um bloco ```json; a plataforma cria o post para aprovar e publicar
 *
 * "responsavel" é o agente que responde pelo pedido (aparece na lista de pedidos).
 */

$blocoImagem = 'No fim, um bloco ```imagem com a descrição completa para o gerador de imagens: em inglês, '
    .'detalhada (composição, assunto, estilo fotográfico ou ilustração, cores da marca, luz, enquadramento). '
    .'Se a imagem levar texto, no máximo 6 palavras, em português, entre aspas, e diz onde fica. Nada de logótipos inventados.';

return [
    'post_redes_sociais' => [
        'nome' => 'Post para redes sociais',
        'descricao' => 'O Design Gráfico cria a arte, o Copywriting escreve a legenda e o Gestor de Redes Sociais prepara a publicação. No fim aprova e publica.',
        'icone' => 'heroicon-o-photo',
        'responsavel' => '07.1',
        'formato_imagem' => '4:5',
        'publica' => true,
        'passos' => [
            [
                'agente' => '06.2',
                'titulo' => 'Arte',
                'objectivo' => 'Criar a arte (imagem) para um post nas redes sociais, de acordo com o pedido da empresa.',
                'entrega' => 'Conceito da arte em 3 a 5 linhas: o que se vê, cores, texto curto na imagem (se houver) e porque funciona para o objectivo. '.$blocoImagem,
                'gera_imagem' => true,
            ],
            [
                'agente' => '04.5',
                'titulo' => 'Legenda',
                'objectivo' => 'Escrever a legenda do post, a combinar com a arte criada pelo Design Gráfico.',
                'entrega' => 'A legenda pronta a publicar, em português de Angola: gancho forte na primeira linha, corpo curto, chamada para a acção clara. Sem hashtags (o Gestor de Redes Sociais trata delas). Se fizer sentido, uma variante alternativa mais curta.',
            ],
            [
                'agente' => '07.1',
                'titulo' => 'Publicação',
                'objectivo' => 'Preparar a publicação: rever a legenda face à arte e ao objectivo, escolher hashtags, redes e melhor horário.',
                'entrega' => 'Uma revisão breve (2 a 4 linhas) e, no fim, um bloco ```json exactamente com esta forma: '
                    .'{"legenda": "texto final da legenda", "hashtags": ["sem o símbolo #", "..."], "redes": ["instagram", "facebook"], "horario": "ex.: quinta-feira às 19h00"}. '
                    .'Entre 5 e 12 hashtags relevantes para Angola. Redes possíveis: instagram, facebook, tiktok, linkedin, twitter.',
                'cria_post' => true,
            ],
        ],
    ],

    'anuncio_meta' => [
        'nome' => 'Anúncio para Facebook e Instagram',
        'descricao' => 'Criativos para Anúncios faz a imagem, o Copywriting escreve os textos e o especialista de Meta Ads prepara a segmentação e o orçamento.',
        'icone' => 'heroicon-o-megaphone',
        'responsavel' => '05.3',
        'formato_imagem' => '1:1',
        'publica' => false,
        'passos' => [
            [
                'agente' => '05.6',
                'titulo' => 'Criativo',
                'objectivo' => 'Criar o criativo (imagem) de um anúncio para Facebook e Instagram, de acordo com o pedido da empresa.',
                'entrega' => 'Conceito do criativo em 3 a 5 linhas e porque deve converter. '.$blocoImagem,
                'gera_imagem' => true,
            ],
            [
                'agente' => '04.5',
                'titulo' => 'Textos do anúncio',
                'objectivo' => 'Escrever os textos do anúncio, a combinar com o criativo.',
                'entrega' => 'Texto principal (2 variantes), título (3 variantes, até 40 caracteres), descrição curta e o botão de chamada para a acção recomendado.',
            ],
            [
                'agente' => '05.3',
                'titulo' => 'Configuração',
                'objectivo' => 'Preparar a configuração da campanha no Gestor de Anúncios da Meta para este criativo e estes textos.',
                'entrega' => 'Objectivo da campanha, público (localização, idade, interesses), posicionamentos, orçamento diário sugerido em Kz e em USD, duração, e o que medir nos primeiros 3 dias. Nada é lançado: fica para validação.',
            ],
        ],
    ],
];
