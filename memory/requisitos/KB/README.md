# Modules/KB — Knowledge Base

Biblioteca compartilhada de ADRs, sessions, runbooks, comparativos. Split do Copiloto (Etapa 2 modularização — 2026-05-03).

## Em 1 linha

`/kb` (tela `kb/Index.v2`) mostra os `kb_nodes` da empresa — documentos canônicos de `memory/*` que chegam por webhook em `mcp_memory_documents` e passam pela ponte, mais artigos, trilhas e troubleshooters próprios — com busca, leitor do corpo e pergunta à IA (RAG).

## Estado atual

- ✅ Entities e migrations em `Modules/KB/Entities` e `Modules/KB/Database/Migrations` (13 tabelas `kb_*` em 2026-12-22 — ver [SCHEMA-DB-V1](SCHEMA-DB-V1.md) §1)
- ✅ Multi-tenant Tier 0 IRREVOGÁVEL — `BelongsToBusinessTrait` + global scope (Wave 11)
- ✅ Pest cross-tenant, na lane required `PHP / Pest (KB · MySQL)`
- ✅ Services: `KbArticleService`, `KbRagService`, `KbCorpusBuilder`, `KbEdgeAutoDeriver`, `KbBridgeStateService` (Wave 17)
- ✅ LGPD: audit trail Spatie. Retenção é declarada e **não executada** (sem purge — [SCHEMA-DB-V1](SCHEMA-DB-V1.md) §12-bis)
- ✅ FSM N/A declarado (Wave 18 RETRY) — KB é read-mostly, sem ciclo transacional

## Docs canônicas

- [BRIEFING](BRIEFING.md) — estado consolidado (atualizar a cada PR de feature)
- [SPEC](SPEC.md) — user stories e contratos
- [SCHEMA-DB-V1](SCHEMA-DB-V1.md) — tabelas, rotas, permissões, retenção
- [SDD](SDD-tela-kb-unificado-v1.0.md) — fluxos e casos de uso da tela
- [CAPTERRA-FICHA](CAPTERRA-FICHA.md) — benchmark de mercado
- [CHANGELOG](CHANGELOG.md) — append-only por PR mergeado
- [SCOPE](SCOPE.md) — escopo do módulo (pra agents)

## Permissions

Spatie permissions `kb.*` declaradas em `Modules/KB/Resources/permissions.php` (fonte da lista).

As rotas exigem `can:jana.mcp.memory.manage` (grossa) em quase todos os controllers; as `kb.*` só são lidas pelos flags da tela e pelo `kb.ai.ask` da IA. Detalhe em [SCHEMA-DB-V1](SCHEMA-DB-V1.md) §12. O prefixo `copiloto.` foi corrigido em 2026-07-27: a migration `2026_05_09_140000_rename_copiloto_permissions_to_jana` já tinha renomeado o **banco** em maio e o **código** ficou para trás, checando um nome que não existia mais.

## Pré-flight obrigatório antes de editar

1. Ler [BRIEFING](BRIEFING.md) atual
2. Ler [SCHEMA-DB-V1](SCHEMA-DB-V1.md) se mexer em migration
3. Skill Tier A `preflight-modulo` auto-trigger via hook
4. Skill Tier A `multi-tenant-patterns` — toda Eloquent Model usa `BelongsToBusinessTrait`
5. Testes no tenant fictício 98 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)) — NUNCA biz=4 (ROTA LIVRE)

## Testes

Não rodam na máquina local: rodam no CT 100 ou na lane do CI (`.github/workflows/kb-pest.yml`).

```bash
tailscale ssh root@ct100-mcp "docker exec -e DB_CONNECTION=mysql oimpresso-staging php artisan test --filter=KB"
```

## Não inventar

- ⛔ Edits diretos em `mcp_memory_documents` via tinker — vem do webhook git. Edits canon só via PR no repo origem.
- ⛔ Cross-link de artigos sem `edge_type` cadastrado (referencia/contradiz/superseded/exemplo).
- ⛔ Decisão arquitetural sem ADR — propor proposal em `memory/decisions/proposals/`.
