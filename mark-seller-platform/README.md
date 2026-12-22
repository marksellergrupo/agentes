# Mark Seller · Plataforma de Agentes de IA (Laravel)

Implementação do documento «Plataforma de Agentes em Laravel». Inclui os 51 agentes em 12 áreas, os pedidos no modelo de 7 campos, a validação humana obrigatória, o isolamento por cliente e a auditoria.

O motor de agentes vem do projecto anterior (`../agentesMarksuite`). Os prompts são idênticos byte a byte. Agora cada delegação fica registada na base de dados.

## Arrancar (desenvolvimento local)

Requisitos: o PHP 8.2+ do XAMPP (`C:\xampp\php\php.exe`, com as extensões `intl`, `zip`, `gd` e `sodium` activas), o MySQL do XAMPP e o Composer.

### Base de dados

Usa o MySQL (MariaDB 10.4) do XAMPP, que nesta máquina está na **porta 3900**. A base é `mark_seller_agentes`, com um utilizador próprio, `mks_agentes`, que só tem acesso a essa base; a palavra-passe está no `.env`. Para criar tudo numa máquina nova (no MySQL, como root):

```sql
CREATE DATABASE mark_seller_agentes CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'mks_agentes'@'127.0.0.1' IDENTIFIED BY '<palavra-passe>';
GRANT ALL PRIVILEGES ON mark_seller_agentes.* TO 'mks_agentes'@'127.0.0.1';
```

Os testes (`vendor/bin/pest`) usam uma base SQLite em memória e nunca tocam nos dados reais. A antiga base SQLite ficou guardada em `database/database-backup-20261211.sqlite`.

```bash
cd C:\Users\MARKSELLER\agentes\mark-seller-platform
php ..\agentesMarksuite\composer.phar install
copy .env.example .env          # e preencher AGENTS_ENGINE e ANTHROPIC_API_KEY ou GEMINI_API_KEY
php artisan key:generate
php artisan migrate --seed      # papéis, 51 agentes, utilizador da direcção, cliente de exemplo
```

A forma mais simples de ligar tudo é dar **duplo clique em `iniciar.bat`**: liga o MySQL (se estiver desligado), o site e a fila dos agentes, e abre o browser. Para desligar, feche as janelas "Mark Seller - Site" e "Mark Seller - Agentes".

Para correr à mão, com o MySQL já ligado, abra dois terminais:

```bash
php artisan serve               # painel em http://localhost:8000/admin
php artisan queue:work --timeout=1800   # processa os pedidos dos agentes
```

Sem o `queue:work` os pedidos ficam "Na fila".

O seeder cria `admin@markseller.local`. Se `ADMIN_PASSWORD` estiver vazio no `.env`, gera uma palavra-passe e mostra-a uma única vez.

## Página dos agentes e API

- **Página dos agentes:** `http://localhost:8000/agentes/` ([public/agentes/index.html](public/agentes/index.html)). É a antiga página do `agentesMarksuite`, agora ligada à plataforma. Usa o mesmo login do admin, e os pedidos feitos aqui aparecem no admin (e vice-versa). Tem também os botões de validação: aprovar, pedir alterações, rejeitar e repetir.
- **Admin:** `http://localhost:8000/admin`.
- **API** ([routes/api.php](routes/api.php)), com token Sanctum. `POST /api/login` devolve o token; as restantes rotas pedem `Authorization: Bearer <token>`.

| Método e rota | Para quê |
|---|---|
| `POST /api/login` · `POST /api/logout` · `GET /api/me` | Sessão |
| `GET /api/agentes` · `GET /api/clientes` | Agentes activos; clientes do utilizador |
| `POST /api/pedidos` `{agente, pedido, cliente_id}` | Cria o pedido e põe-no na fila |
| `GET /api/pedidos` · `GET /api/pedidos/{id}` | Histórico; estado, resposta, delegações, custo |
| `POST /api/pedidos/{id}/decisao` `{decisao: aprovado\|alteracoes\|rejeitado, comentario}` | Validação humana |
| `POST /api/pedidos/{id}/repetir` | Volta a pôr na fila um pedido falhado ou rejeitado |

Os pedidos correm na fila: a página cria o pedido e consulta `GET /api/pedidos/{id}` a cada 2,5 s até ficar pronto. As origens externas autorizadas (ex.: o painel Angular) definem-se em `CORS_ALLOWED_ORIGINS`.

## Motor do modelo

| `AGENTS_ENGINE` | Como corre | Quando usar |
|---|---|---|
| `api` | Claude API com `ANTHROPIC_API_KEY` (créditos da Console) | Produção |
| `gemini` | Gemini API da Google com `GEMINI_API_KEY` (modelo em `GEMINI_MODEL`, por omissão `gemini-3.5-flash-lite`) | Produção, como alternativa ao Claude |
| `claude-code` | Claude Code desta máquina (`claude -p`), com a sessão já iniciada | Testes locais, sem créditos da API |

Com o motor Claude, todos os agentes usam `claude-sonnet-5-5` (`AGENTS_MODEL`); uma ficha pode indicar outro modelo no campo `model`. Com o motor Gemini usa-se sempre `GEMINI_MODEL`.

No motor Gemini, a delegação usa *function calling* e a pesquisa web usa a pesquisa Google (as fontes são juntas ao fim da resposta). A pesquisa só é activada em agentes que não delegam: os coordenadores pesquisam através dos especialistas. Os prompts dos agentes foram afinados para o Claude, por isso convém comparar a qualidade antes de mudar de vez. O custo estimado usa `GEMINI_PRICE_INPUT_MTOK` e `GEMINI_PRICE_OUTPUT_MTOK` (por omissão, preços aproximados de um modelo Gemini "flash"; ajuste conforme o modelo).

Protecções de custo por pedido: `AGENTS_MAX_DELEGATIONS` (12) e `AGENTS_MAX_COST_USD` (5). Existem ainda limites de iterações e de profundidade em [config/agents.php](config/agents.php).

## Como funciona

```
Painel (Filament) ──► CreateTask ──► fila ──► RunAgentTask
                                              │
                                   AgentRunner (runtime)
                     ficha em vigor + perfil do cliente + só as ferramentas da ficha
                                              │ delegar_tarefa
                       01.1 Director-Geral ──► director de área ──► especialista
                       (cada delegação = subtarefa + task_run + tool_call)
                                              │
                       entrega (deliverable) ──► Aguarda aprovação
                                              │
                Aprovar · Pedir alterações (nova versão) · Rejeitar ── sempre uma pessoa
```

- **Agente = ficha.** As fichas são os ficheiros `agents/*.yaml`, um por agente, mais `_areas.yaml`. O comando `php artisan agents:sync` valida-as e importa-as. Cada ficha alterada gera uma versão nova em `agent_versions`, e cada execução guarda a versão que usou. Para validar sem gravar, use `--dry-run`.
- **Ferramentas por agente.** Para já existem duas: `delegate_task` (só para quem tem `coordinates: '*'` ou `'area:NN'`) e `web_search`. Nenhuma tem efeito externo.
- **Humano no circuito.** Nada é enviado, publicado nem lançado. A entrega fica em *Aguarda aprovação* e só uma pessoa com papel de direcção ou de gestor de conta a pode decidir. Se pedir alterações, o agente volta a correr com a versão anterior e os comentários.
- **Isolamento por cliente.** Um global scope em `Client`, `Task`, `TaskRun`, `Deliverable` e `Approval` limita o que cada utilizador vê. A direcção vê tudo. Os restantes papéis só vêem os clientes que lhes foram atribuídos. Os pedidos internos, sem cliente, são só da direcção.
- **Auditoria.** O `spatie/laravel-activitylog` regista as alterações a clientes, pedidos, entregas, aprovações, versões de fichas e utilizadores. Os `task_runs` guardam entrada, saída, tokens, custo e duração, e os `tool_calls` guardam cada delegação.

## Fluxos (agentes em sequência)

Além dos pedidos livres (o agente escolhido decide e delega), há **fluxos**: receitas em que vários agentes
trabalham em sequência e cada um recebe o que os anteriores entregaram. Estão em `config/workflows.php`.

- **Post para redes sociais:** Design Gráfico (06.2) cria a arte → Copywriting (04.5) escreve a legenda →
  Gestor de Redes Sociais (07.1) escolhe hashtags, redes e horário. A imagem é gerada pela Gemini
  (`GEMINI_IMAGE_MODEL`). No fim: **Aprovar e publicar** (ou agendar) nas contas da empresa.
- **Anúncio para Facebook e Instagram:** Criativos (05.6) → Copywriting (04.5) → Meta Ads (05.3).

A publicação usa a conta **Zernio** da Mark Seller (`ZERNIO_API_KEY`). Cada empresa liga as suas redes uma vez no portal, na página
**Redes sociais**. Nada é publicado sem aprovação. Sem chave do Zernio, a empresa descarrega a arte e copia a legenda.

Para criar um fluxo novo basta acrescentar uma entrada em `config/workflows.php` (sem código).

## Agência automática: onboarding (pipelines)

Quando uma empresa se regista (pacote grátis/experimental) ou quando o pagamento de um pacote é confirmado,
a agência começa a trabalhar sozinha, uma única vez por empresa. Os passos estão em `config/pipelines.php` (sem código):

```
01.3 Pesquisa de mercado e nicho ─┐
05.2 Público-alvo e personas ─────┼─► 04.2 Posicionamento ─► 01.2 Dossiê do cliente ─► 04.3 Plano de marketing ─► 05.1 Plano de mídia
                                  (em paralelo)                   (ponto de controlo)                              (ponto de controlo)
```

- **Motor:** [PipelineRunner](app/Domain/Pipelines/PipelineRunner.php). Cada passo é uma tarefa raiz normal (aparece em Pedidos, com custo e auditoria) e corre na fila; o seguinte só começa quando as dependências entregam.
- **Dossiê do cliente** (`client_briefs`, versionado): a entrega do passo 01.2. Acompanha **todos** os pedidos seguintes da empresa, junto com o perfil.
- **Autonomia** (`clients.autonomy`): `automatico` segue sozinho; `supervisionado` pára nos pontos de controlo até o administrador da empresa (ou a Mark Seller) aprovar. Pedir alterações refaz só esse passo.
- **Falhas:** um passo que falha pára o pipeline; "Repetir" na tarefa retoma a partir desse passo.
- **Custos:** os passos não delegam; não contam para os pedidos do pacote, mas contam para o tecto mensal de custo do pacote. Há ainda um tecto por pipeline (`PIPELINE_MAX_COST_USD`, 8 USD).
- **Nada tem efeito externo:** o plano de mídia prevê campanhas criadas **pausadas**; activar é sempre decisão da empresa (etapa 3).
- **Onde ver:** portal → **A sua agência** (progresso, entregas, dossiê, botão "Refazer diagnóstico"); admin → cliente → **Diagnóstico automático**.
- `PIPELINE_AUTO_ONBOARDING=false` desliga o arranque automático (os testes usam-no).

## Papéis

| Papel | Pode |
|---|---|
| Direcção | Tudo: todos os clientes, aprovar, gerir utilizadores, activar/desactivar agentes |
| Gestor de conta | Ver e gerir os seus clientes, criar pedidos, aprovar entregas dos seus clientes |
| Operador | Criar e acompanhar pedidos nos seus clientes (não aprova) |
| Cliente | Reservado para o portal do cliente (fase 4); não entra no painel |

## Estrutura

```
agents/                      51 fichas .yaml + _areas.yaml (fonte de verdade)
app/Domain/Agents/           Agent, AgentVersion, AgentArea · AgentRegistry, PromptBuilder, AgentSynchronizer
app/Domain/Tasks/            Task, TaskRun, ToolCall, Deliverable · TaskStatus (transições) · CreateTask, RetryTask
app/Domain/Orchestration/    AgentRunner (runtime, delegação, limites)
app/Domain/Approvals/        Approval · DecideDeliverable · TaskApproved
app/Domain/Clients/          Client, ClientContact · ClientScope (isolamento) · Role
app/Infrastructure/Llm/      LlmClient (interface) · AnthropicClient · ClaudeCodeClient · TokenBudget
app/Jobs/RunAgentTask.php    Corre um pedido na fila (1 tentativa: repetir duplicaria o custo)
app/Policies/                TaskPolicy (decide/retry), ClientPolicy, AgentPolicy, ApprovalPolicy, UserPolicy
app/Filament/                Pedidos, Validações, Clientes, Agentes, Utilizadores, indicadores
tests/                       Pest: fluxo, aprovações, limites de ferramentas, isolamento, sync, painel
```

## Testes

```bash
php vendor/bin/pest
```

Os testes usam um LLM falso ([tests/Support/FakeLlm.php](tests/Support/FakeLlm.php)) e não gastam créditos.

## O que ainda não está feito (face ao documento)

- **Infraestrutura.** Em desenvolvimento usa o MySQL do XAMPP e a fila na própria base de dados. O documento prevê PostgreSQL + pgvector, Redis + Horizon, Reverb e Docker. O Horizon não corre em Windows, por isso esta parte fica para o servidor ou para o Docker.
- **Conhecimento por cliente** (`knowledge_docs` / embeddings, pgvector).
- **Integrações** (WhatsApp, email, Drive, Meta Ads, Google Ads, LinkedIn) e `ExecuteApprovedAction`.
- **Saída estruturada por esquema JSON** (`output_schema` já existe na ficha, mas ainda não é aplicado).
- **Portal do cliente, Sanctum/API, Scheduler** (relatórios mensais, alertas) e avaliações por agente.
- **Edição das fichas no painel.** Por agora editam-se só no YAML.
