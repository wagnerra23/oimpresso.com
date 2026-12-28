---
module: Forja
# depends_on_phase (3.8, DELETE do Project legado) saiu em 2026-12-22: Modules/Project não existe mais.
purpose: "Trabalho do time interno (Mesa de Aprovações, lista /forja/trabalho, Roadmap quarter e Gantt; pela ADR 0507, proposta, vira as abas de Chamados), motor de decisão do dono de cada empresa (ADR 0496; a ADR 0501 manda movê-lo para a Jana, ainda não executado) e host da infraestrutura MCP da plataforma: identidade e emissão de token (mcp_actors), endpoints /api/mcp e /api/cc, Daily Brief, loop de handoff Cowork-Code, hub Equipe e Admin do MCP."
migracao_ui: "concluido — 0 Blade servido"
contains:
  - "LadoDoClienteController"  # Novidades, nota e plano para o cliente (US-FORJA-030)
  - "PainelController"  # Funções da equipe de desenvolvimento (US-FORJA-030)
  - "TarefasController"  # Criar e mudar tarefa pela tela (US-FORJA-030)
  - "RoadmapController — roadmap quarterly (/project-mgmt/roadmap): epics agrupados por target_quarter"
  - "RoadmapGanttController — roadmap Gantt (/forja/roadmap-gantt): tasks no tempo via mcp_cycles+mcp_tasks, com reschedule de due_date por drag-drop. Recebido do Modules/Jana em 2026-08-05 (ADR 0366 §D-B + 0367 D4). CONVIVE com o quarter view acima — são duas leituras do mesmo backlog e nenhuma responde a pergunta da outra (o quarter não tem due_date/blocked_by, o Gantt não tem epic_id); a 0367 D7 diz que o quarter só sai quando o Gantt provar que substitui"
  - "TrabalhoController + TrabalhoService — lista única (/forja/trabalho): funde os TRÊS backlogs que respondiam a mesma pergunta com escopos diferentes (Pages/Forja/Backlog rica project=FORJA · _components/ForjaBacklog enxuta · team-mcp/Tasks todas). Base é a NATIVA (filtros/KPIs/memoização) + a projeção forja_* do cockpit + escopo sem recorte de projeto. US-FORJA-006 DECIDIDA por [W] em 2026-09-02 (PARIDADE §11): venceu o protótipo. A Onda 11 revogou a implementação de /project-mgmt (Pages/Forja/Backlog e Board); as do cockpit (_components/ForjaBacklog e ForjaQuadro) seguem no ar porque o Cockpit ainda as importa — só saem na Onda 3, quando Aprovações virar a landing"
  - "MotorController + CicloDoMotor + DecisaoDoDono — motor de decisão (/forja/motor, ADR 0496): ciclo diário 05:30 (forja:motor:ciclo) lê títulos vencidos e faturamento de cada empresa, propõe cobranças em ordem de R$ × chance × urgência ÷ minutos × (1 − risco), separa 10% como grupo de controle e mede em 14 dias o que rendeu. Tela do DONO da empresa (Admin#<empresa>); aprovar grava recibo em jana_acao_aprovacoes com o hash da mensagem que o dono viu. Fase 2: 12 fontes nos 5 objetivos (caixa, vendas, entrega, margem, fiscal) via FonteDeTarefas/RegistroDeFontes, conflitos entre ações, resumo da manhã 06:00 (forja:motor:resumo, ResumoDaManha), ciclo de eventos a cada 15 min (forja:motor:ciclo --eventos) e apuração diária das metas da Jana (forja:motor:metas). Fase 3: execução das tarefas aprovadas (forja:motor:executar), leitor de respostas por regra (forja:motor:respostas), prior entre empresas por somas anônimas (forja:motor:pesos-globais), relatório mensal tratado × controle (forja:motor:relatorio) e conversa do dono com o motor (POST forja/motor/conversa). Fase 4 (ADR 0497/0498): envio ao cliente com a chave da empresa (POST forja/motor/envio), mensagem exata no cartão com edição do dono, aprovação pelo hash e em lote (POST forja/motor/lote), recusa com motivo rápido, estado do cartão, regras do dono por cliente (nao_cobrar, tom) e regra de envio sem perguntar dentro dos limites do dono. Cartão no título (GET forja/motor/titulo/{titulo}/cartao, CartaoDoTitulo): o mesmo cartão em JSON para o título a receber da Visão Unificada do financeiro, ligado só no front"
  - "ConferenciaController + ConferenciaDeCobrancas — conferência das cobranças (/forja/motor/conferencia, motor fase 4): lista os títulos a receber suspeitos (vencido há mais de 1 ano, possível duplicado, pagamentos que cobrem o valor, pagamento maior que o título, cliente sem celular, valor zero ou negativo, vencimento fora do normal, valor errado dito pelo dono na recusa); o motor não cobra nenhum deles até alguém corrigir ou marcar como certo (POST forja/motor/conferencia/{titulo}, só o dono, tabela forja_motor_conferencias); quem cuida do financeiro (financeiro.contas_receber.view) também entra e grava o celular do cliente na linha (POST forja/motor/conferencia/{titulo}/celular, contacts.mobile, customer.update)"
  - "CelularController + LinkDoCelular + AvisoAoDonoNoCelular — decisões do dia no celular do dono (/forja/motor/celular, motor fase 4): link assinado de 12 h (GET forja/motor/celular/entrar/{business}/{user}, middleware signed) que NÃO faz login e só abre esta tela; aprovar pelo hash do texto visto, editar texto, recusar com motivo e aprovar as mensagens em lote pela mesma DecisaoDoDono, com origem celular no recibo; avisos no WhatsApp do dono (US-FORJA-014: forja:motor:aviso-celular a cada 15 min; resumo da manhã na hora escolhida no fuso da empresa, check-in de 3 em 3 horas 9h–22h só com cartão urgente novo com o código curto de cada cartão; o dono aprova ou desfaz respondendo o código do próprio número (só aquele cartão, uma vez, por 30 min; cobrança e pagamento só pelo link assinado; CodigoDoCartao), pergunta e pede o resumo pelo WhatsApp, e qualquer outra resposta devolve um link novo; desligado por padrão na política da empresa, a config é só a chave geral de emergência; uma linha por aviso em forja_motor_avisos_dono) pelo contrato AvisaUsuarioWhatsapp, implementado pelo módulo Whatsapp (sem ele, só registra no log)"
  - "GerenteController + TrabalhosDoGerente + RotinasDoDono + PaginaDasTarefas — gerente de gabinete do motor (onda B, US-FORJA-014): tarefas de vários passos (forja_motor_trabalhos) com estado trabalhando, precisa de você, parado ou feito, na seção de /forja/motor e na página /forja/motor/tarefas; lembretes, rotinas e vigias pedidos na conversa (forja_motor_rotinas), disparados por forja:motor:gerente a cada 15 min. Só o dono da empresa; o que sai da empresa continua sendo cartão aprovado pelo dono"
  - "AppMotorController — decisões da Jana no app do celular (/api/app/motor, auth:api, tela-25): lista os cartões do dono, aprova/parqueia/recusa pelo mesmo DecisaoDoDono com origem celular e o hash do texto visto, desfaz dentro da janela e mostra o histórico; só o dono da empresa do token"
  - "MemoriaController + MemoriaDoDono + MotivoDoNao + CedoDemais — memória única do dono (onda C, US-FORJA-015): o que o dono disse e o motivo de cada não ficam em forja_motor_memoria; cada recusa baixa o peso do aviso (piso de 50%), dois nãos em 60 dias viram palpite para o dono confirmar, e o já falei vale 7 dias. Seção O que o gerente sabe de você em /forja/motor, só o dono edita ou apaga; a Jana lê e guarda o que deduz como palpite (contrato MemoriaDoDono)"
  - "JeitoDeEscreverController + JeitoDoDono + TracosDeEstilo — o gerente escreve do jeito do dono (onda C, US-FORJA-016): cada mensagem aprovada pelo dono vira uma linha em forja_motor_edicoes (o par rascunho e texto aprovado quando ele editou); os traços de estilo (saudação, despedida, tratamento, tamanho, emoji, exclamação, frases cortadas e acrescentadas) saem por regra, com 3 edições que concordam, em forja_motor_jeito_tracos; o texto por regra já sai com eles e a IA do recado os recebe como instrução, sem mudar número, valor ou data. Seção Seu jeito de escrever em /forja/motor (POST forja/motor/jeito/{traco}/esquecer e forja/motor/jeito/recomecar), só o dono"

  - "TrabalhoLongoController + TrabalhosLongos + TrabalhadorLongo + TrabalhoLongoJob — trabalho longo do gerente (onda C, US-FORJA-017): o dono pede um levantamento que leva tempo e o gerente faz num job na fila forja-motor, só com ferramentas de leitura da própria empresa, com limite de passos, de tempo e teto de custo de IA por dia (forja_motor_gastos_ia); o resultado fica no cartão da tarefa e ação sugerida vira cartão de proposta, que espera o sim do dono"

  - "EmailEAgendaController + ConexaoDoDono + LeituraDoEmailEAgenda — o gerente lê o e-mail e a agenda do dono (onda C, US-FORJA-018): OAuth só de leitura com Google (Gmail e Google Agenda) e Microsoft (Outlook e calendário pelo Graph), sem Socialite; desligado até o administrador configurar e o dono conectar; forja:motor:email-agenda a cada 15 min lê só o que mudou e guarda só o mínimo; e-mail de contato sem resposta vira cartão (EmailSemRespostaFonte), compromissos e choque de horário entram no resumo da manhã. Nunca envia e-mail nem mexe na agenda"
  - "AprovacoesController + ForjaAprovacoesService — mesa de aprovações (/forja/aprovacoes): fila de mcp_tasks em `pending_approval` (o que espera decisão de [W]) em ordem de espera, e a decisão admitir/parquear/recusar. Superfície da ADR 0368, que fechou a política e deixou o código pra PR próprio; estado+FSM+trava de recusa-sem-motivo já vieram em #5283/#5288. Escrita 100% via TaskCrudService — mesmo chokepoint da tool MCP `tasks-update`, sem 2º caminho"
  - "SearchController — busca cross-task fulltext"
  - "DataController + InstallController (boilerplate)"
  # Absorvido em Fase 3.7 PR-1 (2026-05-06):
  - "Admin/ProjectsController — gerencia mcp_jira_projects (key=COPI/ADS/FIN/etc); URL /ads/admin/projects mantida"
  # Admin do MCP — recebidos do TeamMcp em 2026-07-31 ([W] "ads vem para forja").
  # 2026-07-31 (parte 5/7): a ROTA das 9 entradas /ads/admin/{tools,team-scopes,
  # projects} saiu do ADS e veio pra Modules/Forja/Http/routes.php — a Forja e
  # agora o UNICO host (rota + controller no mesmo modulo), fechando o drift.
  # URL /ads/admin/* mantida (ADR 0087 — o frontend chama por string literal).
  # O residuo que a parte 5 anotava aqui ("os 3 ainda importam servicos do ADS")
  # foi fechado pela parte 3/7 — os servicos vieram junto; ver bloco abaixo.
  - "Admin/ToolsController — registry de tools MCP; URL /ads/admin/tools mantida"
  - "Admin/TeamScopesController — RBAC scopes por actor; URL /ads/admin/team-scopes mantida"
  # Registro do ADS, recebido em 2026-07-31 — os 3 consumidores vivos eram
  # controllers desta casa, então o serviço veio morar junto do consumidor.
  # URLs, nomes de rota, permissions `ads.*` e a chave `ads_module` NÃO mudaram.
  # MetricsQuery saiu no E5 do ADS (2026-07-31): agregava `mcp_dual_brain_decisions`,
  # que foi dropada — tool sem fonte só poderia falhar.
  - "Services/ToolRegistry + Contracts/Tool + Tools/{BoostToolAdapter,GitInspect,GitCommitWip,LogReader,RunTest,WriteFile} — catálogo de tools (Anthropic tool use); consumido por Admin/ToolsController e por KB Admin/GraphController"
  - "Services/UserScopeService — permissões (usuário x módulo) sobre `mcp_user_module_access`; é quem o WriteFileTool consulta ANTES de escrever — regra do servidor vence a regra local"
  - "Services/ProjectDecomposerService — decompõe Project em Parts via Sonnet; ainda importa DecisionLinksService e Ai/Agents/ProjectDecomposerAgent do ADS (resíduo transitório: sai com o núcleo do ADS)"
  # MCP endpoints — recebidos de Modules/Jana em 2026-07-30 ([W] "MCP vai para Forja")
  - "Mcp/SyncMemoryWebhookController — webhook GitHub → mcp_memory_documents; URL /api/mcp/sync-memory inalterada"
  - "Mcp/HealthController — health/version/cycle-active; URLs /api/mcp/* inalteradas"
  # Absorvido do Modules/Brief em 2026-07-30 (ADR 0091 — o módulo Brief deixou de existir):
  - "BriefFetchController — endpoint HTTP da tool MCP `brief-fetch` (POST /api/mcp/tools/brief-fetch); Daily Brief L7"
  # Identidade do MCP — recebida do TeamMcp em 2026-07-31 ([W] "MCP vai para Forja")
  - "Entities/McpActor + Services/{ActorResolver,McpActorRepository,McpTokenIssuer} — Identity Mesh (ADR 0081); tabela `mcp_actors` é cross-business POR DESIGN"
  - "Http/Requests/StoreActorRequest · Database/Seeders/McpActorsSeeder · comandos mcp:seed-actors e mcp:rotate-token"
  # Loop de handoff (ADR 0283) — recebido do TeamMcp em 2026-07-31
  - "Mcp/Tools/Handoff{Pending,Ack,Submit,Lever} — registradas pelo OimpressoMcpServer da Jana; URLs/nomes de tool inalterados"
  - "Entities/CoworkHandoff + HandoffIngestService + HandoffLeverService + GitMainResolver; `cowork_handoffs` é cross-tenant POR DESIGN (ADR 0093/0283)"
  # Ingest de sessões Claude Code — recebido do TeamMcp em 2026-07-31
  - "Mcp/CcIngestController + CcIngestService + CcIngestRequest — POST /api/cc/ingest, URL inalterada"
  - "Entities/McpIngestHeartbeat + IngestLivenessService — liveness do watcher; produtor é o watcher LOCAL de cada dev (decisão [W]: migrate, o watcher volta)"
  # Hub Equipe — recebido do TeamMcp em 2026-07-31; URLs /team-mcp/* inalteradas
  - "TeamController — time + tokens MCP + quota + export CSV"
  - "TasksAdminController — Kanban Jira-style (mcp_tasks/cycles/projects)"
  - "CcSessionsController — KB de sessões Claude Code do time"
  - "ScorecardController + ScorecardBuilderService — governance maturity per-actor"
  - "As páginas React seguem em Modules/Forja/Resources/js/Pages/team-mcp/* — não migram; renomear URL é decisão separada"
  # Cockpit /forja — recebido do TeamMcp em 2026-07-31; URLs /forja/* inalteradas
  - "ForjaController + Forja{Backlog,Changelog,Mcp,Quadro}Service + PrChecksResolver — 6 abas do loop Cowork"
  - "Sobreposição do cockpit com as telas nativas: decidida por [W] em 2026-09-02 (US-FORJA-006). As telas nativas Triage/Backlog/Board/Activity saíram na Onda 11; os componentes _components/ForjaBacklog, ForjaQuadro e ForjaTriage seguem importados pelo Cockpit (ADR 0367, onda 3)"
not_contains:
  - "UltimatePOS Project legado (TimeLog, Invoice, ClientProjects): apagado na Fase 3.8, não existe mais"
  # Destino era o ADS até a remoção dele em 2026-07-31 (ADR 0363); skills foram pra Jana (#5129).
  # A história fica NESTE comentário: o catalog-graph deriva a aresta de TODO `Modules/X` que
  # aparecer no VALOR do item, então citar o nome morto ali recriaria a aresta pro módulo morto.
  - "Skills governance → Modules/Jana (Services/SkillsService.php, #5129)"
  - "Painel/tokens do MCP (TeamMcp) — em deprecação; endpoints /api/mcp JÁ são daqui"
  - "Knowledge browsing → Modules/KB"
  - "Chat IA → Modules/Jana"
  # Delegações do Motor de decisão (ADR 0496): a Forja chama o serviço do dono, não refaz a regra.
  - "Regra de estoque mínimo (quantidade sugerida e última compra) do rascunho de requisição do motor → Modules/Compras (RequisicaoEstoqueMinimoService)"
  - "Link de pagamento do título nas mensagens de cobrança do motor → Modules/Financeiro (LinkDePagamentoDoTitulo)"
  - "Orçamento pela conversa (cálculo pelo OrcamentoCalculator, gravação só depois do sim e liberação do pacote) → Modules/ComunicacaoVisual (OrcamentoPelaConversa, ComunicacaoVisualLiberado)"
trust_required: L2
owner: wagner
permission_prefix: forja.*
# 2026-12-22: era `projectmgmt.*`, que só existe como namespace de config. As permissões que as
# rotas checam são `jana.mcp.*`, `jana.cc.*`, `brief.*` e `forja.*`; o motor usa o papel Admin#<empresa>.
charter_adr: 0080
related_adrs:
  - 0070-jira-style-task-management-current-md-removed
  - 0079-constituicao-oimpresso-7-camadas-governanca
  - 0080-trust-tiers-operacional-audit-findings
url_prefixes:
  - /project-mgmt/roadmap (ÚNICA tela que resta no prefixo — quarter view, preservada pela ADR 0367 D7 até o Gantt provar que substitui)
  - /project-mgmt/install/* (4 rotas OBRIGATÓRIAS pela ADR 0024 — sem elas o botão Install em /manage-modules fica sem ação; não são tela)
  # Onda 11 (2026-09-02): as outras 7 telas do prefixo foram revogadas (ADR 0367 D1).
  # Os caminhos sobrevivem como 301 SEM nome de rota — há 113 citações de
  # /project-mgmt/* em memory/**, e link velho tem de resolver pro receptor novo.
  - /forja/* (triagem · quadro · backlog · trabalho · handoff · changelog · roadmap-gantt · aprovacoes · mcp · integrador · saude · search)
  - /team-mcp/* (tasks · team · scorecard · cc-sessions)
  # host das 9 rotas do Admin do MCP (parte 5/7, 2026-07-31) — URL do ADS mantida (ADR 0087)
  - /ads/admin/* (tools · team-scopes · projects · graph · kb→301 pra /kb; URL mantida pela ADR 0087)
  # (futuro) /project/* da Fase 3.9 saiu em 2026-12-22: o rename não tem ADR que o feche ou cancele, e a
  # ADR 0507 (proposta) dá ao módulo o nome Chamados para a pessoa. Ver §Pendências.
  - /api/cc/*
  - /api/mcp/* (co-provido por Modules/Jana — Mcp::web em Modules/Jana/Http/routes.php:499, dentro de if (config('mcp.tools_exposed')), so com MCP_TOOLS_EXPOSED=true)
db_tables_owned:
  - mcp_jira_projects
  - mcp_epics
  - mcp_cycles
  - mcp_cycle_goals
  - mcp_tasks
  - mcp_task_attachments
  - mcp_task_comments
  - mcp_task_dependencies
  - mcp_task_events
  - mcp_task_memory_links
  - mcp_task_watchers
  - mcp_components
  - mcp_views
  - mcp_inbox_notifications
  - mcp_issue_templates
  # Motor de decisão (ADR 0496, 2026-12-12). Ao contrário das mcp_*, são dado de
  # EMPRESA: business_id + escopo global desde o primeiro dia. Só o código em pastas
  # `Motor/` toca nelas (Tests/Feature/Motor/MotorArquiteturaTest.php).
  - forja_motor_politicas
  - forja_motor_sinais
  - forja_motor_tarefas
  - forja_motor_resultados  # só-inserção (trigger em MySQL + guarda no model)
  - forja_motor_pesos
  - forja_motor_resumos  # resumo da manhã, um por empresa por dia (fase 2)
  - forja_motor_relatorios  # relatório mensal tratado × controle (fase 3)
  - forja_motor_conversas  # perguntas antigas do dono ao motor (fase 3); desde 2026-12-14 a troca fica em jana_mensagens
  - forja_motor_pesos_globais  # dado de plataforma: só somas por ação com ≥ 5 empresas, sem empresa (fase 3)
  - forja_motor_regras_cliente  # regra do dono por cliente: nao_cobrar, tom (fase 4)
  - forja_motor_regras_envio  # regra do dono de envio sem perguntar, dentro dos limites dele (fase 4, ADR 0498)
  - forja_motor_avisos_dono  # avisos ao dono no WhatsApp: resumo, check-in e resposta, por empresa, dono, dia e janela (fase 4, US-FORJA-014)
  - forja_motor_contas_email  # conexão só de leitura do dono com o e-mail e a agenda; tokens criptografados (onda C US-FORJA-018)
  - forja_motor_emails  # o mínimo de cada e-mail do dono por 14 dias; nunca o corpo (US-FORJA-018)
  - forja_motor_compromissos  # compromissos do dono de hoje a depois de amanhã (US-FORJA-018)
  # Herdadas do ADS (módulo extinto) em 2026-07-31 (ADR 0363). Declaradas aqui porque o E5
  # dropou o núcleo dual-brain e estas 5 FICARAM — cada uma tem consumidor vivo
  # nesta casa. Sem dono declarado, a próxima varredura de deprecação as acharia
  # órfãs e dropava: é exatamente o padrão da errata C5 do DEPRECATION-PLAN do ADS.
  - mcp_projects           # Admin/ProjectsController + ProjectService
  - mcp_project_parts      # ProjectDecomposerService
  - mcp_decision_links     # DecisionLinksService (escreve a cada decompose)
  - mcp_tool_executions    # Admin/ToolsController (INSERT por execução de tool)
  - mcp_user_module_access # UserScopeService (RBAC usuário × módulo)
  # Já eram desta casa desde sempre (migrations próprias) — só nunca foram declaradas.
  - cowork_handoffs
  - mcp_actors
  - mcp_ingest_heartbeat
  # RECEBIDAS do Modules/Jana em 2026-08-13 — execução do item 4 do §D-C da
  # [ADR 0366](../../decisions/0366-fronteira-jana-forja-governance-kb.md), autorizada por [W].
  # A 0366 (aceita 2026-08-03) já dizia que o dono do MCP é o Forja; o que faltava era mover.
  # 61 migrations `mcp_*` vieram de `Modules/Jana/Database/Migrations/` com o NOME PRESERVADO
  # — a tabela `migrations` casa por nome de arquivo, então nada re-roda em prod.
  # Classificação DERIVADA da tabela que cada migration toca, não do nome do arquivo
  # (duas medições independentes concordaram em 61; as 20 `jana_*`/`copiloto_*` ficaram lá).
  - mcp_alertas
  - mcp_alertas_eventos
  - mcp_audit_log
  - mcp_automation_runs
  - mcp_automations
  - mcp_cc_blobs
  - mcp_cc_messages
  - mcp_cc_sessions
  - mcp_doc_summaries
  - mcp_git_links
  - mcp_handoff_diffs
  - mcp_handoff_drafts
  - mcp_handoff_summaries
  - mcp_memory_documents
  - mcp_memory_documents_history
  - mcp_quotas
  - mcp_scopes
  - mcp_scorecard_ai_suggestions
  - mcp_skill_approvals
  - mcp_skill_labels
  - mcp_skill_test_runs
  - mcp_skill_versions
  - mcp_skills
  - mcp_tokens
  - mcp_usage_diaria
  - mcp_user_scopes
  - mcp_weekly_digests
  - mcp_work_leases
  - mcp_workflows
drift_alerts: []
  # Fase 3.7 PR-1 (2026-05-06): Admin/ProjectsController absorvido do ADS.
  # URL /ads/admin/projects mantida — só namespace mudou.
---

# Modules/Forja — trabalho do time, motor de decisão e infraestrutura do MCP

## Missão

Três coisas moram aqui hoje, e o frontmatter `contains` é o inventário de cada uma:

1. **Trabalho do time interno** no modelo Jira (Project → Epic → Cycle → Story → Subtask, ADR 0070): Mesa de Aprovações, `/forja/trabalho`, Roadmap quarter e Gantt. Pela ADR 0507 (proposta; o PR #12994 entrou no `main` em 2026-12-23) a pessoa passa a ver isto como o módulo **Chamados**, com as abas Entrada · Aprovar · Em andamento · Concluídos · Planejamento · Técnico. Os nomes no código seguem `forja.*` e `jana.mcp.*`.
2. **Motor de decisão do dono** de cada empresa (ADR 0496). A [ADR 0501](../../decisions/0501-jana-modulo-nucleo-todo-modulo-se-conecta.md) (aceita em 2026-12-14) manda o motor sair da Forja para a Jana; em 2026-12-22 isso **não foi executado**.
3. **Infraestrutura do MCP** da plataforma: tokens, `/api/mcp`, `/api/cc`, Daily Brief, handoff e Admin do MCP.

O caminho de ponta a ponta (tarefa → aprovação → ciclo → roadmap, e o do chamado) está no [SPEC §Fluxo de ponta a ponta](SPEC.md).

## Quando este módulo é tocado

| Trigger | Quem | Ação |
|---|---|---|
| [W] abre `/forja/aprovacoes` | L2 | decide o que está em `pending_approval` (admitir, parquear, recusar) |
| Alguém cria tarefa (tool MCP ou tela) | L2 | INSERT em `mcp_tasks` pelo `TaskCrudService` da Jana |
| Time abre `/forja/trabalho` | L2 | lista e quadro das tarefas |
| Cycle close | L1/L2 | `cycles-close --rollover` move incompletas |
| Ciclo do motor (05:30 e a cada 15 min) | agenda | lê sinais da empresa e propõe cartões ao dono |
| Dono abre `/forja/motor` ou o link do celular | dono da empresa | aprova, edita ou recusa cartões |

## Quando NÃO é tocado

- ❌ Skills governance → **Modules/Jana** (`SkillsService`; era `Modules/ADS` até a remoção de 2026-07-31, [ADR 0363](../../decisions/0363-governance-incorpora-ads-nucleo-sem-receptor.md))
- ❌ O texto e o autor do chamado → **Modules/VozDoCliente** (contrato `AbrirChamado`, ADR 0495). A Forja recebe só a tarefa criada ao aceitar (ADR 0507, proposta)
- ❌ Chat IA → **Modules/Jana**

## Dependências medidas (fato, 2026-12-22)

Isto é o que o código **faz**, não a norma do que **pode**: a norma por par é decisão [W] e fica em
`depends_on:` quando houver (o `catalog-graph.mjs` explica por que não se preenche esse campo a partir do
medido). Re-medir com `node scripts/governance/catalog-graph.mjs --acoplamento` e
`governance/module-coupling-baseline.json`; os números abaixo são da auditoria de 2026-12-22 e apodrecem.

**A Forja usa** (import `use Modules\X` em código de produção, ou o efeito descrito):

| Módulo | Como |
|---|---|
| Jana | entidades `Mcp*`, `AcaoAprovacao`, `Conversa`, `TaskCrudService`, `AuthorizesMcpMutation` (cerca de 36 arquivos) |
| Financeiro | `TituloBaixa` sem `class_exists` (o motor não sobe sem o Financeiro), `ValorDoTituloPeloDono`, `LinkDePagamentoDoTitulo` |
| Governance | 9 services chamados pelo `GenerateBriefCommand`, sem `class_exists` |
| Producao | `QuadroDaProducao`, com `class_exists` |
| ComunicacaoVisual | `OrcamentoPelaConversa`, `OrcamentoNovoDaJana`, middleware `ComunicacaoVisualLiberado` |
| Compras | `RequisicaoEstoqueMinimoService`, com `class_exists`; o `RascunhoDeCompraAcao` grava `transactions` e `purchase_lines` direto |
| KB | `GraphController` registrado nas rotas da Forja |
| NfeBrasil | pelo contrato `App\Contracts\Fiscal\RetransmissaoDeNota`; lê `nfe_emissoes` direto |
| Whatsapp | pelos contratos `App\Contracts\Atendimento\*`, com fallback nulo |
| Ponto, RecurringBilling, Crm | sinais do motor pelo contrato `SinaisDoModulo`; import só nos testes |
| Repair, Vestuario | só em docblock, sem acoplamento |

Leitura direta por `DB::table` de tabelas de outros módulos também existe (`contacts`, `transactions`,
`fin_titulos`, `comvis_*`, `nfe_*`/`nfse_*`, `pcp_*`, `jana_metas`).

**Quem usa a Forja:**

| Quem | O quê |
|---|---|
| Jana | `OimpressoMcpServer` registra as tools `Mcp/Tools` da Forja; `LeitorDoMotor`, `MontagemDaTelaDoMotor`, `TelaUnicaController`, `MotorPerguntarTool` e `WhatsActiveTool` leem o motor |
| Governance | `ActionGate` usa `ActorResolver`; `IngestLivenessChecker` usa `IngestLivenessService` |
| KB | `GraphController` usa o `ToolRegistry` |
| núcleo | `routes/api/app/motor.php` aponta para `AppMotorController` sem condicional |

Forja ↔ Jana e Forja ↔ Governance são ciclos nos dois sentidos. O motor tem contratos em
`App\Contracts\Motor\*`, mas a Jana importa os internos dele em vez de usar os contratos.

## Pendências

Estado de ADRs paradas e do rename "Project" (Fase 3.9) em [SPEC §Pendências registradas](SPEC.md).
Resumo: a ADR 0501 (motor para a Jana) não foi executada; a onda 3 da ADR 0367 segue aberta; 0385, 0402
e 0403 estão `proposto`; o rename para Project perdeu a premissa (`Modules/Project` não existe) e não tem
ADR que o feche. Nenhum status de ADR foi mudado aqui.

## Drift resolvido (Fase 3.7 PR-1, 2026-05-06)

Admin/ProjectsController absorvido do ADS. URL `/ads/admin/projects` mantida.

---

- **v1.0.0** (2026-05-05) — SCOPE.md inicial. 1 controller pendente de migração + rename Project pendente Fase 3.8/3.9.
- **v1.1.0** (2026-05-06) — Fase 3.7 PR-1: Admin/ProjectsController absorvido. drift_alerts vazio. Rename Project pendente Fase 3.8/3.9.
- **v1.2.0** (2026-12-22) — auditoria do módulo (lote Documentos): missão, triggers e `purpose` sem as telas mortas; `permission_prefix` corrigido; ponteiro do `Mcp::web` corrigido (`Modules/Jana/Http/routes.php:499`); dependências medidas e consumidores declarados no corpo; sobreposição do cockpit marcada como decidida; rename Project e Fase 3.8 saem do caminho (o que fica pendente está no SPEC).
