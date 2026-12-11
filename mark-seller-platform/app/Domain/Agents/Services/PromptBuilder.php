<?php

namespace App\Domain\Agents\Services;

/**
 * Constrói o prompt de sistema de cada agente a partir da sua ficha.
 * O texto é estável (sem datas, ids nem dados do cliente) para aproveitar o cache de prompts:
 * o perfil do cliente vai na mensagem da tarefa, não no prompt de sistema.
 */
class PromptBuilder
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

    public function __construct(private AgentRegistry $registry)
    {
    }

    public function system(string $code, bool $canDelegate): string
    {
        $a = $this->registry->definition($code);
        $area = $this->registry->area($a['area']);

        $partes = [self::CONTEXTO_AGENCIA, self::REGRAS_COMUNS];

        $ficha = "# A tua função\n"
            ."És o {$a['name']} ({$code}), da área {$a['area']} | {$area->name}: {$area->purpose}\n\n"
            ."Missão: {$a['mission']}\n\n"
            ."Responsabilidades:\n".$this->lista($a['responsibilities'] ?? [])."\n\n"
            ."Entregas típicas:\n".$this->lista($a['deliverables'] ?? []);

        $colaboradores = array_filter($a['collaborators'] ?? [], fn (string $c) => $this->registry->exists($c));
        if ($colaboradores !== []) {
            $ficha .= "\n\nAgentes com quem trabalhas habitualmente:\n".$this->lista(
                array_map(fn (string $c) => "{$c} {$this->registry->agent($c)->name}", $colaboradores)
            );
        }
        $partes[] = $ficha;

        if (! empty($a['instructions'])) {
            $partes[] = "# Como trabalhas\n".$this->lista($a['instructions']);
        }

        if (! empty($a['limits'])) {
            $partes[] = "# Limites\n".$this->lista($a['limits']);
        }

        if (in_array('web_search', $a['tools'] ?? [], true)) {
            $partes[] = "# Pesquisa\nTens acesso a pesquisa na internet. Usa-a para dados actuais (empresas, concorrentes, tendências, palavras-chave) e indica a fonte de cada dado relevante. Faz poucas pesquisas e bem dirigidas.";
        }

        if ($canDelegate) {
            $partes[] = $this->equipa($code);
        }

        $partes[] = "# Formato da resposta\nUsa Markdown com esta estrutura:\n".($a['output_format'] ?? self::FORMATO_PADRAO);

        return implode("\n\n", $partes);
    }

    /**
     * Mensagem de uma tarefa, no modelo de 7 campos, com o perfil do cliente.
     *
     * @param  array{objectivo: string, contexto?: ?string, entrega?: ?string, prazo?: ?string, validacao?: ?string}  $t
     */
    public function taskMessage(array $t, ?string $perfilCliente, ?string $deQuem = null, ?string $feedback = null): string
    {
        $linhas = [];

        if ($deQuem !== null) {
            $origem = $this->registry->agent($deQuem)->name;
            $linhas[] = "Tarefa atribuída por {$origem} ({$deQuem}).";
            $linhas[] = '';
        }

        if ($perfilCliente !== null) {
            $linhas[] = $perfilCliente;
            $linhas[] = '';
        }

        $linhas[] = "1. Objectivo: {$t['objectivo']}";
        if (filled($t['contexto'] ?? null)) {
            $linhas[] = "2. Contexto: {$t['contexto']}";
        }
        if (filled($t['entrega'] ?? null)) {
            $linhas[] = "3. Entrega esperada: {$t['entrega']}";
        }
        $linhas[] = '4. Prazo: '.(filled($t['prazo'] ?? null) ? $t['prazo'] : 'não definido');
        if (filled($t['validacao'] ?? null)) {
            $linhas[] = "5. Validação: {$t['validacao']}";
        }

        if ($deQuem !== null) {
            $linhas[] = '';
            $linhas[] = 'Não tens acesso à conversa original: trabalha com o contexto acima.';
        }

        if ($feedback !== null) {
            $linhas[] = '';
            $linhas[] = "# Revisão pedida pela equipa\nUma pessoa da equipa reviu a versão anterior desta entrega e pediu alterações. Entrega a versão revista completa, não só as diferenças.\n\n{$feedback}";
        }

        return implode("\n", $linhas);
    }

    private function equipa(string $code): string
    {
        $linhas = [];
        $areaActual = null;

        foreach ($this->registry->subordinates($code) as $sub) {
            $s = $this->registry->definition($sub);
            if ($s['area'] !== $areaActual) {
                $areaActual = $s['area'];
                $linhas[] = "\n{$areaActual} | {$this->registry->area($areaActual)->name}";
            }
            $linhas[] = "- {$sub} {$s['name']}: {$s['mission']} Entrega: ".implode(', ', $s['deliverables'] ?? []).'.';
        }

        return "# A tua equipa\n"
            ."Podes delegar tarefas com a ferramenta delegar_tarefa. Cada agente recebe só o que lhe escreves (não vê esta conversa), por isso inclui no contexto tudo o que precisa.\n"
            ."Podes delegar várias tarefas independentes de uma vez. Quando receberes as entregas, revê-as, corrige incoerências e consolida-as na tua resposta final — não te limites a colá-las.\n"
            ."Não delegues por delegar: se consegues responder bem sozinho, responde. Há um limite de delegações por pedido; se for atingido, conclui com o que tens.\n"
            .implode("\n", $linhas);
    }

    /** @param list<string> $itens */
    private function lista(array $itens): string
    {
        return implode("\n", array_map(fn (string $i) => "- {$i}", $itens));
    }
}
