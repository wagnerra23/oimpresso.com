---
module: Jana
purpose: "Chat IA do business servido em /ia — conversa com memória, metas, períodos, alertas, custos LLM e qualidade RAG. FRONTEIRA EM EXECUÇÃO (ADR 0366 §D-C item 4, autorizada por [W] em 2026-08-13): a plataforma MCP do time sai deste módulo para Modules/Forja. Onda 1 FEITA em 2026-08-13 — as 61 migrations mcp_* mudaram de casa e com elas o dono DERIVADO do schema. Ainda AQUI, e são as próximas ondas: 30 entidades Entities/Mcp/, o servidor JSON-RPC + 40 tools em Mcp/, 5 services em Services/Mcp/, 10 comandos Console/Commands/Mcp*, o McpAuthMiddleware e 44 testes."
migracao_ui: "pendente — tem Blade servido, sem duvida de escopo; fila em module-surface --migracao"
contains:
  # Chat IA core
  - "ChatController — UI chat principal"
  - "IndexController — Painel (raiz /ia): brief · KPIs · análises · ações · metas"
  - "TelaUnicaController — tela única (/ia/unica), para toda empresa desde 2026-12-17"
  - "AcaoHitlController — prévia + aprovação HITL das ações sugeridas do Painel (/ia/acoes/*); registra em jana_acao_aprovacoes, NÃO dispara"
  # PainelController: removido 2026-08-06 [W] — onda 1 da fusão das telas da Jana.
  #   Era hub de 3 links + `buildMockPayload()`; a capacidade (brief · KPIs ·
  #   análises · ações) já vive em IndexController com dado real do
  #   SellsCockpitAggregator. A `US-JANA-PAINEL-001` que esta linha citava NUNCA
  #   existiu no SPEC do módulo — era id fantasma, vivo só aqui, no charter e no
  #   teste (e daqui vazava pro catalog.json, que é derivado deste arquivo).
  - "Services/Memoria/* — recall hybrid (Hyde, Reranker, Meilisearch)"
  - "Entities/jana_memoria_* — memória persistente do business (rename ADR 0092)"
  # Custos / Qualidade — SAÍRAM pra Modules/Governance em 2026-08-05 (ADR 0366 §D-B).
  # Admin/CustosController e Admin/QualidadeController não moram mais aqui; os
  # Services (CustosService, MemoriaMetrica) FICARAM — mudou o dono da tela, não o do dado.
  - "Admin/JanaProController — brief diário invocável (US-COPI-203)"
  - "ProController — paywall Jana Pro (/ia/pro), tela de conversão F3 design (#2069)"
  - "ConectarClaudeController — o dono da empresa liga o próprio Claude (/ia/conectar-claude)"
  # Admin/RoadmapController SAIU pra Modules/Forja em 2026-08-05 (ADR 0366 §D-B +
  # ADR 0367 D4): usa TaskCrudService/McpTask — é tasks, e tasks é Forja.
  # Metas / Períodos
  - "MetasController — metas do business"
  - "PeriodosController — períodos de apuração"
  # Alertas
  - "AlertasController — alerts gerenciados pela IA"
  # Núcleo (ADR 0501): os módulos se conectam à Jana e entregam as configurações
  - "ModulosController — salva configuração de módulo conectado (/ia/modulos/*); Services/Modulos/ModulosConectados confere e registra"
  - "ConexoesIaController — conexões de IA de todas as empresas, só para o superadmin (/superadmin/conexoes-ia)"
  # Ghosts canon hub IA (stubs ADR 0182 + GUIA-SIDEBAR-V3) — os DOIS foram apagados.
  # BriefController: removido 2026-06-15 [W] (stub redundante com brief-fetch/chat).
  #   ⚠️ Ficou listado aqui por ~7 semanas depois de deixar de existir — nenhuma
  #   máquina compara `contains` com a árvore, então o SCOPE apodreceu calado.
  # RegrasController: removido 2026-08-04 [W] — cobria policies do PolicyEngine ADS
  #   + governance MCP cross-team, DOIS domínios fora da Jana (núcleo do ADS foi pra
  #   Modules/Forja em jul/2026; este SCOPE declara só tabelas jana_*). Lia zero tabela.
  # Boilerplate
  - "DataController — sidebar/permissions"
  - "InstallController — install/uninstall hooks"
  - "SuperadminController — superadmin package"
  # Aprendizado com erro / Reflexion runtime
  - "LICOES-OPERACAO.md — ledger append-only dos erros de OPERAÇÃO da Jana (≠ saída, que golden/RAGAS cobrem); cada lição gradua MEC→check no jana:health-check ou JULG→regra sempre-lida. Proposta §10.4 (aguarda [W])"
  - "Console/Commands/HealthCheckCommand — check jana_lesson_ledger_graduation valida o loop de graduação do ledger (advisory)"
  # Recebido do Modules/ADS em 2026-07-31 (ADR 0363 — o módulo deixou de existir; skills→Jana, #5129).
  - "Services/SkillsService — LÊ o catálogo de skills (mcp_skills + fallback filesystem .claude/skills/<slug>/SKILL.md, ADR 0076). Só leitura: EDITAR skill é ato de arquivo+git, não deste módulo"
not_contains:
  - "Mcp/SyncMemoryWebhookController → Modules/Forja (MCP é plataforma, [W] 2026-07-30)"
  - "Mcp/HealthController → Modules/Forja (idem)"
  - "MemoriaController (browser KB) → Modules/KB"
  - "FontesController (knowledge sources) → Modules/KB"
  - "Mcp/CcIngestController → Modules/Forja"
  - "Admin/GovernancaController → Modules/Governance (NOVO Fase 5)"
  # A linha "Skills governance → Modules/ADS" saiu em 2026-08-10: o ADS foi REMOVIDO
  # em 2026-07-31 (ADR 0363) e a capacidade veio PRA CÁ — `Services/SkillsService.php`
  # (#5129), agora declarado em `contains`. Excluir skills daqui apontando pra um módulo
  # que não existe mentia DUAS vezes (destino morto + nega o que o módulo contém).
  # Destino era o ADS até a remoção dele em 2026-07-31 (ADR 0363); a política foi pro Governance (#5128).
  - "Decision flow (Risk/Confidence/Policy Engine) → Modules/Governance (Services/PolicyEngine.php, #5128)"
  - "Regras tributárias por NCM (nfe_fiscal_rules — a ProdutoFiscalTool só LÊ, via Model do dono, #8997) → Modules/NfeBrasil"
trust_required: L2
owner: wagner
permission_prefix: jana.*
charter_adr: 0080
related_adrs:
  - 0035-stack-ai-canonica-wagner-2026-04-26
  - 0036-replanejamento-meilisearch-first
  - 0048-framework-agentes-laravel-ai-vizra-rejeitada
  - 0052-contextonegocio-expor-multiplos-angulos
  - 0053-mcp-server-governanca-como-produto
url_prefixes:
  - /ia/* (canônico desde o rename ADR 0180, commit 1ee337201d — conversas · metas · memoria · alertas · admin; painel/dashboard/cockpit viraram 301 pra /ia na US-COPI-148, #5357 e #5385; ja /ia/memorias e 302 pra /ia/memoria como ghost da ADR 0182, desde o proprio 1ee337201d de 2026-05-22 — anterior a US-COPI-148, nao parte dela)
  - /jana/* (legacy — 301 pra /ia/*, routes.php:416)
  - /copiloto/* (legacy — catch-all 301 pra /jana/* em routes.php:413; antes dele ha especificos, incl. /copiloto/admin/memoria* → /kb em :263-266 e /copiloto/install* → /ia/install em :368-370)
  - /api/mcp/* (JSON-RPC do MCP server — Mcp::web em Http/routes.php:392, CONDICIONAL a MCP_TOOLS_EXPOSED; no Hostinger da 404 por desenho, ADR 0062)
db_tables_owned:
  - jana_memoria_facts
  - jana_memoria_metricas
  - jana_memoria_gabarito
  - jana_metas
  - jana_meta_periodos
  - jana_meta_fontes
  - jana_meta_apuracoes
  - jana_conversas
  - jana_mensagens
  # jana_sugestoes — SCHEMA-À-FRENTE-DO-CÓDIGO (decisão [W] 2026-08-10: "manter declarado").
  #   ⚠️ Bloco RE-ESCRITO em 2026-08-10 (2ª versão) — a 1ª tinha 4 defeitos achados por revisão
  #   adversarial: número atribuído ao comando errado, "tem dono" falso, "COMPLETA" falso e
  #   trava em presente absoluto. Detalhe e recibos: SPEC.md US-COPI-003/004.
  #
  #   É LIDA (ChatController lista :120 · aceita :590 · rejeita :630 + RetentionPurgeService:85).
  #   EM 2026-08-10 não havia escritor em código de produção — comandos, com o pathspec que é
  #   obrigatório (sem ele o próprio texto polui o resultado):
  #     git grep -l "Sugestao::create\|new Sugestao\|sugestoes()->create" -- '*.php'   -> 0
  #     git log  -S "Sugestao::create"                                   -- '*.php'   -> 0 commits
  #     controle positivo, MESMAS 3 formas:
  #     git grep -l "Conversa::create\|new Conversa\|conversas()->create" -- '*.php'   -> 17
  #   (`Conversa::create` SOZINHO dá 4 — a 1ª versão publicou 17 citando só esse. Limite honesto:
  #    os padrões não casam `Sugestao::withoutGlobalScopes()->create(`, que existe 3× em teste.)
  #   Prod EM 2026-08-10 (medição datada, re-rode antes de citar): jana_sugestoes = 0,
  #   controle positivo jana_conversas = 18 · jana_mensagens = 121.
  #
  #   O elo faltante NÃO TEM DONO. Existe só o título hardcoded 'COP-010 SuggestionEngine
  #   parsear JSON → Sugestao rows' numa string de BackfillTasksFromMarkdownCommand.php:237
  #   (backfill 1× da ADR 0070), status backlog, SEM owner. `COP-` é prefixo do TASKS.md legado;
  #   o MCP usa COPI-NNN — não é id consultável. A 1ª versão dizia "tem dono", e era essa frase
  #   que convertia "nunca construído" em "já encaminhado".
  #   O docblock da CLASSE SuggestionEngine (:9-15) diz "STUB spec-ready" — o método sugerir()
  #   não tem essa marca; ele delega ao driver e devolve o array sem gravar. O ChatController
  #   injeta o engine e nunca o chama.
  #
  #   ⛔ NÃO dropar — mas o motivo NÃO é "US-COPI-004 está completa" (a 1ª versão afirmava isso;
  #      re-medido, é falso: inalcançável, zero teste do fluxo, DoD 2/3 não cumprido). O motivo
  #      é que dropar exige decisão [W] e a tabela é pré-condição declarada. Precedente: US-COPI-147.
  #   ⛔ NÃO construir o produtor sem sinal [W] — em 2026-08-10, prod tinha jana_metas = 0
  #      (§5 2026-08-09: reabrir Metas exige sinal medido, "nunca inferência de agente"; ADR 0105).
  #      Ressalva registrada: 0 metas NÃO isola o funil de sugestões — há 2 outras vias
  #      (MetasController@store manual + seeder), e Metas é Blade legado sem Page Inertia.
  - jana_sugestoes
  - jana_cache_semantico
  - jana_business_profile
  - jana_negative_cache
db_tables_legacy_views:
  # Views compat 30d criadas pela migration 2026_05_06_120000_rename_copiloto_tables_to_jana
  # Drop planejado: 2026-06-05 (ADR 0092)
  - copiloto_metas (view)
  - copiloto_meta_periodos (view)
  - copiloto_meta_fontes (view)
  - copiloto_meta_apuracoes (view)
  - copiloto_conversas (view)
  - copiloto_mensagens (view)
  - copiloto_sugestoes (view)
  - copiloto_memoria_facts (view)
  - copiloto_memoria_metricas (view)
  - copiloto_memoria_gabarito (view)
  - copiloto_cache_semantico (view)
  - copiloto_business_profile (view)
  - copiloto_negative_cache (view)
drift_alerts:
  # Fase 3.7 PR-1 (2026-05-06): 5 drift controllers movidos pros donos corretos.
  # MemoriaController + FontesController → Modules/KB
  # Mcp/CcIngest + Mcp/Health + Mcp/SyncMemoryWebhook → Modules/Forja
  # URLs mantidas (/jana/memoria, /jana/metas/{id}/fonte, /api/mcp/*, /api/cc/*)
  # via tuple [Class::class, 'method'] e namespace prefix dos route groups.
  # E2b (2026-07-30): Mcp/Health + Mcp/SyncMemoryWebhook passaram por aqui e
  # seguiram pra Modules/Forja no MESMO dia ([W] "MCP vai para Forja").
  - controller: "Admin/GovernancaController"
    pertence_a: "Modules/Governance (NOVO)"
    motivo: "Governança consolidada vai pra módulo dedicado"
    eta_migracao: "Fase 5"
---

# Modules/Jana — Chat IA do business (ex-Copiloto)

## Missão

Jana é o **chat IA conversacional** que conhece o business do cliente. Acessa memória (Meilisearch hybrid), gera respostas contextualizadas, sugere metas, monitora execução. Multi-tenant via `business_id` (nullable pra superadmin).

Renomeada de **Copiloto → Jana** em Fase 3.7 PR-2 (2026-05-06). Rename PHP-only — fachada user-visible (URLs `/copiloto/*`, permissions `copiloto.*`, config keys, log channel `copiloto-ai`, Pages React `Pages/Jana/`, lang `copiloto::`) **mantida** por compatibilidade. Trust L2 PRODUCT.

## Quando este módulo é tocado

| Trigger | Quem | Ação |
|---|---|---|
| Cliente abre `/jana/chat` | Larissa, etc. | conversar com Jana |
| Wagner abre `/copiloto/admin/custos` | L1 | dashboard custos LLM |
| Wagner abre `/copiloto/admin/qualidade` | L1 | qualidade memória/RAGAS |
| Cron `apurar:metas` | sistema | apura metas do business |
| ExtrairFatosAgent roda | sistema | popula `jana_memoria_facts` (legado: view `copiloto_memoria_facts`) |

## Quando este módulo NÃO é tocado

- ❌ Browse de ADRs/sessions/specs canônicos → use Modules/KB
- ❌ Admin de tokens MCP → use Modules/Forja
- ❌ Editar skill → arquivo `.claude/skills/<slug>/SKILL.md` + git (este módulo só **LÊ**, via `SkillsService`)
- ❌ Triagem de tasks Jira-style → use Modules/Forja

## Skills auto-load relevantes

- `copiloto-arch` — arquitetura canônica
- `memoria-recall-flow` — recall hybrid + 14 gotchas
- `multi-tenant-patterns` — business_id integrity

## Drift atual e plano

1 controller a migrar (Admin/GovernancaController vai pra Modules/Governance em Fase 5). Os 5 drift controllers anteriores (MemoriaController, FontesController, Mcp/CcIngest, Mcp/Health, Mcp/SyncMemoryWebhook) foram **resolvidos em Fase 3.7 PR-1** (2026-05-06).

Rename Copiloto→Jana **completado em Fase 3.7 PR-2** (2026-05-06). Tabelas DB renomeadas em **PR-9 (2026-05-06)** (ADR 0092): 13 tabelas `copiloto_*` → `jana_*` com views legacy 30d (drop planejado 2026-06-05).

---

## Histórico

- **v1.0.0** (2026-05-05) — SCOPE.md inicial. Drift atual documentado. Rename Jana mapeado pra Fase 3.7.
- **v1.1.0** (2026-05-06) — Fase 3.7 PR-1: 5 drift controllers movidos pros donos corretos (KB/TeamMcp). URLs mantidas pra zero break.
- **v1.2.0** (2026-05-06) — Fase 3.7 PR-2: rename PHP-only Copiloto→Jana. Pasta + namespace + ServiceProvider class + module.json + composer.json renomeados. URLs, permissions, config keys, log channels, Pages React e lang mantidos legacy `copiloto.*` por compatibilidade.
- **v1.3.0** (2026-05-06) — Fase 3.7 PR-9 (ADR 0092): rename DB tables `copiloto_*` → `jana_*` (13 tabelas) + classe Eloquent `CopilotoMemoriaFato` → `MemoriaFato`. Views legacy `copiloto_*` criadas como fallback ad-hoc 30 dias (drop 2026-06-05). FKs intra-Jana preservadas pelo `RENAME TABLE`. Migrations originais não tocadas (append-only). Pós-deploy: `composer dump-autoload` + `php artisan scout:import "Modules\Jana\Entities\MemoriaFato"`.
