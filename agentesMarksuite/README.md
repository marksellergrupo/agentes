# Agentes Mark Seller

Estrutura de agentes de IA da Mark Seller, baseada em `Estrutura_Agentes_Mark_Seller.pdf`:
12 áreas e 51 agentes. Todos usam o mesmo modelo, **Claude Sonnet 5.5** (`claude-sonnet-5-5`), através da Claude API (Messages API), e o código corre no vosso próprio servidor.

## Como funciona

```
Pedido ──► 01.1 Director-Geral ──delegar_tarefa──► 02.1 Director Comercial ──► 02.2 … 02.6
                     │                         ├─► 04.1 Director de Marketing ──► 04.2 … 04.6
                     │                         ├─► 05.1 Director de Tráfego ──► 05.2 … 05.8
                     │                         ├─► 06.1 Director Criativo ──► 06.2 … 06.4
                     │                         ├─► 07.1 / 08.1 (directores de área)
                     │                         └─► 03.x, 09.x, 10.x, 11.x, 12.x (directamente)
                     ▼
        Resposta consolidada + decisões humanas necessárias
```

- **Director-Geral (nível 0)**: organiza o pedido com o "Modelo para distribuir uma tarefa" (objectivo, contexto, responsável, colaboradores, entrega, prazo, validação) e delega.
- **Directores de área (nível 1)**: recebem a tarefa e podem delegar na sua equipa.
- **Especialistas (nível 2)**: produzem a entrega.
- Os agentes **não enviam, não publicam nem lançam nada**: tudo fica guardado em `storage/execucoes/` como *pendente de validação humana*.
- Agentes de prospecção, inteligência de mercado, diagnóstico, público e Google Ads podem **pesquisar na internet** (com as fontes indicadas).

Os 10 agentes prioritários (★) têm uma ficha completa, com instruções, limites e formato de resposta próprio. Os outros 41 usam a ficha do PDF e o formato padrão, e podem ser detalhados mais tarde em [config/agentes.php](config/agentes.php).

## Instalação

Requisitos: PHP 8.1+ (o do XAMPP serve: `C:\xampp\php\php.exe`) e o [Composer](https://getcomposer.org/download/).

```bash
cd C:\Users\MARKSELLER\agentesMarksuite
composer install
copy .env.example .env
```

Credenciais da Claude API (conta da Claude Console, que é diferente da conta claude.ai):
- `ant auth login` (início de sessão pelo browser, sem chave), **ou**
- preencher `ANTHROPIC_API_KEY` no `.env`.

## Motor de execução: API ou testes locais

| `MARKSUITE_MOTOR` | Como corre | Quando usar |
|---|---|---|
| `api` | Claude API com `ANTHROPIC_API_KEY` (créditos da Console) | Produção, painel, servidor |
| `claude-code` | Claude Code desta máquina (`claude -p`), com a sessão do Claude já iniciada | Testes locais, sem créditos da API |

O motor `claude-code` usa o mesmo modelo (`claude-sonnet-5-5`), as mesmas fichas e a mesma delegação. A diferença é que a delegação é feita com uma resposta JSON estruturada em vez da ferramenta da API. Serve **apenas para testes locais**: para produção e para a API HTTP do painel use o motor `api`. Para mudar de motor, altere uma linha no `.env`.

## Utilização (linha de comandos)

```bash
php bin/marksuite.php listar                 # os 51 agentes
php bin/marksuite.php listar --prioritarios  # os 10 prioritários
php bin/marksuite.php ficha 05.1             # mostra o prompt completo de um agente

# Pedido completo, que entra pelo Director-Geral e é distribuído pelas áreas:
php bin/marksuite.php pedido "Cliente Mark Decor: captar empresas interessadas na aplicação de resina epóxi em Luanda. Queremos plano de campanha, três propostas de anúncios, orientação visual e sequência inicial de atendimento no WhatsApp."

# Tarefa directa a um agente:
php bin/marksuite.php agente 04.5 "3 anúncios Meta para a Mark Decor, resina epóxi para armazéns em Luanda, CTA para WhatsApp"

# Briefing longo a partir de um ficheiro:
php bin/marksuite.php pedido --ficheiro briefing.txt
```

## Utilização (API HTTP para o painel)

Coloque a pasta onde o Apache a sirva (ou use `php -S localhost:8090 -t public`) e defina `MARKSUITE_API_TOKEN` no `.env`.

```http
GET  /api.php?accao=agentes
X-Marksuite-Token: <token>

POST /api.php
X-Marksuite-Token: <token>
Content-Type: application/json

{ "agente": "01.1", "pedido": "..." }
```

A resposta traz `resposta` (Markdown), `delegacoes` (o trabalho de cada agente), `uso` (tokens) e `custo_estimado_usd`.
Um pedido ao Director-Geral pode demorar alguns minutos, porque faz várias chamadas encadeadas.

## Configuração ([config/config.php](config/config.php))

| Parâmetro | Por omissão | Para quê |
|---|---|---|
| `modelo` | `claude-sonnet-5-5` | Modelo de todos os agentes (ou `MARKSUITE_MODELO` no `.env`) |
| `esforco_coordenador` / `esforco_especialista` | `high` / `medium` | Profundidade de raciocínio. Mais esforço dá mais qualidade, mas também mais custo e mais tempo |
| `max_delegacoes_por_pedido` | 12 | Protecção de custos: limite de delegações em toda a árvore |
| `profundidade_maxima` | 2 | Director-Geral → director de área → especialista |
| `fallback_servidor` | `true` | Se o modelo recusar um pedido por engano, o servidor repete-o automaticamente noutro modelo |

## Estrutura

```
config/agentes.php    Fichas das 12 áreas e dos 51 agentes (editar aqui para afinar)
config/config.php     Modelo, esforço, limites
src/Catalogo.php      Leitura das fichas e hierarquia (quem coordena quem)
src/Prompts.php       Construção do prompt de cada agente (regras comuns + ficha)
src/Executor.php      Ciclo de cada agente, delegação, pesquisa web, contagem de tokens
src/MotorModelo.php   Interface comum aos motores
src/ClienteClaude.php Motor 'api': chamada à Claude API
src/MotorClaudeCode.php Motor 'claude-code': testes locais via Claude Code
src/Registo.php       Gravação das execuções para validação humana
bin/marksuite.php     Linha de comandos
public/api.php        API HTTP para o painel
```

## Para acrescentar ou afinar um agente

Edite a entrada em `config/agentes.php`. Os campos `instrucoes`, `limites` e `formato` são opcionais; use os 10 prioritários como modelo. `coordena => 'area:NN'` permite que o agente delegue na sua área, e `pesquisa_web => true` dá-lhe acesso à internet.
