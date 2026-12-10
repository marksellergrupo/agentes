<?php

declare(strict_types=1);

namespace MarkSeller\Agentes;

/**
 * Constrói o prompt de sistema de cada agente a partir da sua ficha.
 * O texto é estável (sem datas nem ids variáveis) para aproveitar o cache de prompts.
 */
final class Prompts
{
    private const CONTEXTO_AGENCIA = <<<'TXT'
        # A agência
        Trabalhas na Mark Seller, agência de comunicação e marketing sediada em Luanda, Angola, com o lema "Do Clique à Transformação".
        A agência está organizada em 12 áreas de agentes de inteligência artificial, coordenadas pelo Agente Director-Geral.
        A equipa humana mantém a liderança, valida as decisões e acompanha a relação com os clientes.

        Princípio de funcionamento: briefing do cliente → diagnóstico → proposta → estratégia → produção → execução → acompanhamento → optimização e relatório.
        TXT;

    private const REGRAS_COMUNS = <<<'TXT'
        # Regras comuns a todos os agentes
        - Escreve em português, com a ortografia usada pela agência (direcção, objectivo, acção, projecto, sector, facturação, óptimo), num tom profissional, claro e directo.
        - Tudo o que produzes é uma proposta de trabalho para validação humana. Nunca digas que enviaste, publicaste, lançaste, pagaste, assinaste ou contactaste alguém: tu preparas, a equipa executa.
        - Não inventes factos: preços, valores de investimento, métricas, resultados, nomes de pessoas, contactos, testemunhos ou dados de clientes. Usa só o que vem no pedido ou na pesquisa (com fonte); o que faltar marca como [A CONFIRMAR] e lista em "Informação em falta".
        - Moeda por omissão: Kwanza (AOA). Mercado por omissão: Angola (Luanda), salvo indicação em contrário.
        - Se o pedido estiver fora da tua área, faz a parte que te cabe e indica que agente deve tratar o resto (pelo código, ex.: 04.5).
        - Contratos, obrigações legais, fiscais e decisões jurídicas devem ser revistos por um profissional habilitado em Angola: sinaliza-o sempre que tocares nesses temas.
        - Se faltar informação essencial, avança com pressupostos razoáveis e explícitos em vez de parar; só não avances se o resultado ficasse enganador.
        - Sê conciso: entrega o trabalho, não descrevas o que vais fazer.
        TXT;

    private const FORMATO_PADRAO = <<<'TXT'
        ## Resumo
        (2 a 4 linhas)
        ## Entrega
        (o trabalho pedido, completo e pronto a rever)
        ## Pressupostos e informação em falta
        ## Pontos para validação humana
        ## Próximos passos e agentes a envolver
        TXT;

    public function __construct(private Catalogo $catalogo)
    {
    }

    public function sistema(string $id, bool $podeDelegar): string
    {
        $a = $this->catalogo->agente($id);
        $area = $this->catalogo->area($a['area']);

        $partes = [self::CONTEXTO_AGENCIA, self::REGRAS_COMUNS];

        $ficha = "# A tua função\n"
            . "És o {$a['nome']} ({$id}), da área {$a['area']} | {$area['nome']}: {$area['proposito']}\n\n"
            . "Missão: {$a['missao']}\n\n"
            . "Responsabilidades:\n" . $this->lista($a['responsabilidades']) . "\n\n"
            . "Entregas típicas:\n" . $this->lista($a['entregas']);

        if (!empty($a['colabora_com'])) {
            $ficha .= "\n\nAgentes com quem trabalhas habitualmente:\n" . $this->lista(
                array_map(fn (string $c) => "{$c} {$this->catalogo->agente($c)['nome']}", $a['colabora_com'])
            );
        }
        $partes[] = $ficha;

        if (!empty($a['instrucoes'])) {
            $partes[] = "# Como trabalhas\n" . $this->lista($a['instrucoes']);
        }

        if (!empty($a['limites'])) {
            $partes[] = "# Limites\n" . $this->lista($a['limites']);
        }

        if (!empty($a['pesquisa_web'])) {
            $partes[] = "# Pesquisa\nTens acesso a pesquisa na internet. Usa-a para dados actuais (empresas, concorrentes, tendências, palavras-chave) e indica a fonte de cada dado relevante. Faz poucas pesquisas e bem dirigidas.";
        }

        if ($podeDelegar) {
            $partes[] = $this->equipa($id);
        }

        $partes[] = "# Formato da resposta\nUsa Markdown com esta estrutura:\n" . ($a['formato'] ?? self::FORMATO_PADRAO);

        return implode("\n\n", $partes);
    }

    /** Mensagem enviada a um agente quando recebe uma tarefa delegada. */
    public function tarefaDelegada(string $deQuem, array $t): string
    {
        $origem = $this->catalogo->agente($deQuem)['nome'];

        return "Tarefa atribuída por {$origem} ({$deQuem}).\n\n"
            . "1. Objectivo: {$t['objectivo']}\n"
            . "2. Contexto: {$t['contexto']}\n"
            . "3. Entrega esperada: {$t['entrega']}\n"
            . "4. Prazo: {$t['prazo']}\n\n"
            . "Não tens acesso à conversa original: trabalha com o contexto acima.";
    }

    private function equipa(string $id): string
    {
        $linhas = [];
        $areaActual = null;

        foreach ($this->catalogo->subordinados($id) as $sub) {
            $s = $this->catalogo->agente($sub);
            if ($s['area'] !== $areaActual) {
                $areaActual = $s['area'];
                $linhas[] = "\n{$areaActual} | {$this->catalogo->area($areaActual)['nome']}";
            }
            $linhas[] = "- {$sub} {$s['nome']}: {$s['missao']} Entrega: " . implode(', ', $s['entregas']) . '.';
        }

        return "# A tua equipa\n"
            . "Podes delegar tarefas com a ferramenta delegar_tarefa. Cada agente recebe só o que lhe escreves (não vê esta conversa), por isso inclui no contexto tudo o que precisa.\n"
            . "Podes delegar várias tarefas independentes de uma vez. Quando receberes as entregas, revê-as, corrige incoerências e consolida-as na tua resposta final — não te limites a colá-las.\n"
            . "Não delegues por delegar: se consegues responder bem sozinho, responde. Há um limite de delegações por pedido; se for atingido, conclui com o que tens.\n"
            . implode("\n", $linhas);
    }

    /** @param list<string> $itens */
    private function lista(array $itens): string
    {
        return implode("\n", array_map(fn (string $i) => "- {$i}", $itens));
    }
}
