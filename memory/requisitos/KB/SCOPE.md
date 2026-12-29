---
module: KB
purpose: "Onde está escrito? — indexa, classifica e serve o conhecimento consultável da empresa (o canônico vindo do git, artigos e trilhas editáveis, e a estrutura extraída do próprio código) e responde pergunta em linguagem natural sobre ele via RAG."
migracao_ui: "concluido — 0 Blade servido (o módulo não tem Resources/views; todas as telas são Inertia)"
contains:
  - "KbController — tela /kb (indexV2 → Inertia kb/Index.v2) + 302 de /kb/v2 e /sops (desde 2026-12-17)"
  - "MemoriaController — tela 'o que a Jana lembra' (Inertia Jana/Memoria); rota jana.memoria.* em /ia/memoria, registrada em Modules/Jana/Http/routes.php (US-KB-014)"
  - "FontesController — fonte de dado da meta (driver sql/php/http); rota jana.fontes.* em /ia/metas/{id}/fonte, registrada em Modules/Jana/Http/routes.php (US-KB-014)"
  - "Admin/GraphController — grafo de governança (Memory/Skills/Meta-skills/Tools/Policy) em /ads/admin/graph; a rota mora em Modules/Forja/Http/routes.php (US-KB-013)"
  - "DataController + InstallController (boilerplate)"
  - "KbNodeController — CRUD kb_nodes (artigos + bridge canônico) — ONDA 1 ADR 0149"
  - "KbEdgeController — CRUD kb_edges manuais (auto-derivados via KbEdgeAutoDeriverJob) — ONDA 1 ADR 0149"
  - "KbPathController — CRUD trilhas de aprendizado (kb_paths + kb_path_steps) — ONDA 1 ADR 0149"
  - "KbDecisionTreeController — CRUD troubleshooters (kb_decision_trees + kb_decision_tree_steps) — ONDA 1 ADR 0149"
  - "KbCommentController — comments inline ancorados em block_idx (kb_comments) — ONDA 1 ADR 0149"
  - "KbFavoriteController — favoritos pessoais por user (kb_favorites) — ONDA 1 ADR 0149"
  - "KbVersionController — histórico de versões com diff (kb_node_versions append-only) — ONDA 1 ADR 0149"
  - "KbAiController — IA RAG endpoints /kb/ai/{ask,summarize,suggest-meta} (delega Modules/Jana/Ai/Agents/KbAnswerAgent) — ONDA 4 ADR 0149"
  - "Comandos kb:* — kb:health-check (--snapshot) · kb:drift-detector · kb:classify · kb:organizar · kb:code-scan · kb:code-graph (lista viva: Modules/KB/Console/Commands)"
not_contains:
  - "Chat IA (Jana) → Modules/Jana"
  - "MCP server admin (tokens, webhooks) → Modules/Forja"
  # Destino era o ADS até a remoção dele em 2026-07-31 (ADR 0363); skills foram pra Jana (#5129).
  - "Skills governance → Modules/Jana (Services/SkillsService.php, #5129)"
  - "System Rules Spec (regras pra IA programar) → Modules/SRS foi REMOVIDO em 2026-07-29 e o KB é o sucessor do acervo (ADR 0357). Não ressuscitar o SRS"
  - "Tasks Jira-style → Modules/Forja"
  - "Audit log → Modules/Forja + Modules/Governance"
trust_required: L2
owner: wagner
permission_prefix: kb.*
charter_adr: 0080
related_adrs:
  - 0053-mcp-server-governanca-como-produto
  - 0061-conhecimento-canonico-git-mcp-zero-automem
url_prefixes:
  - /kb/*
  - /sops (302 para /kb desde 2026-12-17 — Http/routes.php, rota sops.index; print-sop NÃO existe, está comentada no mesmo arquivo)
  - /api/mcp/kb/* (só GET /health hoje — mcp.auth + throttle:60,1, Routes/api.php:33; o /tools/kb-search da Onda 7 está COMENTADO em :53, não existe)
  - /api/kb/ping (rota solta FORA do grupo acima — throttle:30,1, Routes/api.php:61; existe pro detector D8.a enxergar throttle em chain)
db_tables_owned:
  # mcp_memory_documents(_history) NÃO são do KB: as migrations estão em Modules/Forja desde o #5722.
  # O KB só LÊ essas tabelas pela ponte (KbBridgeFromMcpJob).
  # ONDA 1 ADR 0149 (2026-05-15) — 11 tabelas novas do KB Unificado como Grafo de Conhecimento:
  - kb_nodes (artigos editáveis + bridge canônico)
  - kb_edges (arestas tipadas: next-in-path/fix-of/supersedes/charter-of/references-data/ai-related/cross-link/related-by-tag)
  - kb_categories
  - kb_subcategories
  - kb_paths
  - kb_path_steps
  - kb_decision_trees
  - kb_decision_tree_steps
  - kb_node_versions (append-only)
  - kb_favorites
  - kb_comments
  - kb_bridge_state
  # 2026-07-23 — régua doc↔código:
  - kb_health_history (1 linha por empresa/dia do kb:health-check --snapshot)
drift_alerts: []
  # Fase 3.7 PR-1 (2026-05-06): 3 controllers absorvidos do Copiloto/ADS.
  # MemoriaController + FontesController vieram do Copiloto.
  # Admin/GraphController veio do ADS.
  # ONDA 1 ADR 0149 (2026-05-15): 8 controllers novos (KbNode/Edge/Path/DecisionTree/Comment/Favorite/Version/Ai)
  # + 11 tabelas kb_*. KB re-escopado como módulo IA central do oimpresso.
---

# Modules/KB — Knowledge Base

## Missão

Base de conhecimento do oimpresso: a tela `/kb` (`kb/Index.v2`) mostra artigos editáveis, trilhas, troubleshooters e os documentos canônicos do git (ADRs, sessions, specs, runbooks), que chegam por webhook em `mcp_memory_documents` e viram `kb_nodes` pela ponte. Responde pergunta em linguagem natural (RAG). Também serve a memória da Jana (`/ia/memoria`) e o grafo de governança (`/ads/admin/graph`).

## Quando este módulo é tocado

| Trigger | Quem | Ação |
|---|---|---|
| Busca e leitura em `/kb` | L1 | lista filtrada + leitor com o corpo do documento |
| Pergunta em linguagem natural | L1 | `POST /kb/ai/ask` (RAG) |
| Push em `memory/*` | webhook | sync em `mcp_memory_documents` (Forja) → ponte para `kb_nodes` |
| Rotinas agendadas | cron | `kb:*` (ponte, drift, health) |

## Quando NÃO é tocado

- ❌ Conversar com IA → **Modules/Jana** (era o módulo `Copiloto`, renomeado — [ADR 0092](../../decisions/0092-tabela-rename-copiloto-para-jana.md))
- ❌ Editar SKILL.md → arquivo `.claude/skills/<slug>/SKILL.md` + git (ler o catálogo é **Modules/Jana**, `SkillsService`; era `Modules/ADS` até a remoção de 2026-07-31, [ADR 0363](../../decisions/0363-governance-incorpora-ads-nucleo-sem-receptor.md))
- ❌ Editar regra imutável de programação → ~~o módulo MemCofre (SRS)~~ — `MemCofre` virou `SRS` ([ADR 0088](../../decisions/0088-module-rename-php-only.md)) e o `SRS` foi REMOVIDO em 2026-07-29; o KB é o sucessor do acervo ([ADR 0357](../../decisions/0357-deprecar-srs-sucessor-kb-jana-governance.md)) — não ressuscitar o SRS
- ❌ Browse de tarefas → Modules/Forja

## Drift resolvido (Fase 3.7 PR-1, 2026-05-06)

Os 3 controllers absorvidos: MemoriaController + FontesController (do Copiloto), Admin/GraphController (do ADS). URLs mantidas — só namespace mudou.

---

- **v1.0.0** (2026-05-05) — SCOPE.md inicial. 3 controllers pendentes de migração.
- **v1.1.0** (2026-05-06) — Fase 3.7 PR-1: 3 controllers absorvidos. drift_alerts vazio.
- **v1.2.0** (2026-12-22) — auditoria do KB, lote 5: sem Blade (`migracao_ui` concluído), URLs `/ia/...` no lugar de `/copiloto/...`, `/sops` é 302, `mcp_memory_documents` é da Forja, `kb_health_history` entra, comandos `kb:*` listados, SRS fechado (ADR 0357).
