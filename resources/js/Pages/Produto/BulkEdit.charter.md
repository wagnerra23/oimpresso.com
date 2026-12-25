---
id: resources-js-pages-produto-bulk-edit-charter
page: /products/mass-edit
component: resources/js/Pages/Produto/BulkEdit.tsx
related_prototype: n/a (herda PT-02 Form-Drawer; segue o Padrão de Tela)
owner: wagner
status: draft
last_validated: "2026-12-25"
parent_module: Produto
related_adrs: [104, 149, 93, 107]
related_us: [US-PROD-020, US-PROD-023]
related_runbook: memory/requisitos/Produto/_telas/RUNBOOK-produto-bulk-edit.md
related_visual_comparison: memory/requisitos/Produto/_telas/produto-bulk-edit-visual-comparison.md
tier: A
charter_version: 1
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/produtos-page.jsx"
  blueprint_screenshot_approval: "SYNC_LOG (pendente)"
  derived_screens: [BulkEdit]
  divergence_from_blueprint: "datatable multi-row edit — pattern distinto de Index Cockpit. ADR 0149 §'Casos que NÃO se qualificam — bulk-edit datatable (interação multi-row distinta de Index)'. Mantém família AppShellV2 + tokens + header pattern; diverge no conteúdo central edit-in-place"
---

# Page Charter — /products/mass-edit (DRAFT)

## Mission

Editar atributos comuns (Category/Sub/Brand/Tax/Locations + preços variations) em N produtos selecionados simultaneamente. Tabela densa edit-in-place + aviso destrutivo claro.

## Goals

- AppShellV2 + PageHeader "Edição em massa · {N} produtos"
- Banner aviso destrutivo "Estas alterações afetam {N} produtos simultaneamente"
- Tabela densa edit-in-place: 1 linha por produto + colunas editáveis
- Colunas: Categoria (select) · Sub-categoria · Brand · Tax · Locations (multi) · Variations prices (sub-rows)
- Botão "Atualizar {N} produtos" sticky topo (primary destructive)
- Multi-tenant: `business_id` scope nas queries
- Um cartão por produto: categoria, subcategoria, marca, imposto, locais e, por variação, os cinco preços e um por tabela de preço. Cabe em 500 px
- Só o que a pessoa mexeu vai no envio (UC-PBULK-09, 12, 13 e 18); o que a tela não lista fica no produto (UC-PBULK-16)
- Acrescentar produto pela busca, sem perder o digitado (UC-PBULK-17); lote recusado continua na tela com o motivo (UC-PBULK-15)
- Abre pela chave `useV2ProdutoCadastro` da empresa; `?classico=1` abre a Blade (UC-PBULK-14)
- Submit POST `/products/bulk-update` (writer real — `ProductController@bulkUpdate`, `routes/web.php:443 (verificado@d4afe95)`)

## Non-Goals

- ❌ Adicionar produto novo inline
- ❌ Deletar produto inline
- ❌ Editar SKU/name/type (sensíveis demais pra bulk)
- ❌ Variation builder novo inline

## UX Targets

- p95 < 1.5s (N produtos × variations)
- Larissa hesita antes confirmar — banner aviso visível
- Confirmação modal "Confirma alterar {N} produtos?" antes submit

## Anti-patterns

- ❌ `withoutGlobalScopes` sem comentário SUPERADMIN
- ❌ Submit sem confirmação destrutiva
- ❌ Edit-in-place sem feedback visual (linha dirty)

## Pest GUARD

```php
// Estáticos (grep no fonte) — tests/Feature/Produto/Wave2BulkEdit{Inertia,Baseline}Test.php
it('Page existe em Pages/Produto/BulkEdit.tsx')                 // ✅ existe
it('Page declara interface ProdutoBulkEditPageProps')           // ✅ existe (matriz products × atributos)
it('Page tem banner aviso destrutivo (UX anti-pattern)')        // ✅ existe

// Comportamento (request real, MySQL) — tests/Feature/Produto/ProdutoBulkEditContratoTest.php
it('UC-PBULK-02 · produto de outro business não entra na matriz (multi-tenant Tier 0)')
```

> 📌 **Correção factual 2026-07-26 (agent `sdd-from-source`).** Até esta data o §Pest GUARD prometia
> `it('Controller cross-tenant não inclui produtos biz=99')` — teste que **não existia**: varredura
> contada nos dois arquivos Wave2 da tela devolveu **0** ocorrências de cross-tenant/biz, e ambos só
> fazem `grep` de string no fonte (nenhum dispara request). O guard Tier 0 agora existe de fato como
> `UC-PBULK-02`. Re-medir com
> `grep -rn "it(" tests/Feature/Produto/Wave2BulkEdit*.php tests/Feature/Produto/ProdutoBulkEditContratoTest.php`.

## Divergências abertas (decisão [W] — registradas, NÃO resolvidas aqui)

> Fatos medidos em 2026-07-26 (sha `6cd0fbc4f2`) que contradizem promessas deste charter. O agente
> **não escolhe o vencedor** quando a correção exige saber o que [W] quis
> ([ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md) Fase 2.6).

| Promessa do charter | Fato medido | Remédios possíveis (só [W] decide) |
|---|---|---|
| §Goals *"Submit POST `/products/bulk-update`"* (corrigido — antes declarava `mass-update`) | a rota `mass-update` **nunca existiu** (0× em `routes/`); o `.tsx` **já foi repontado** (2026-09-21) | [W] decidiu 2026-07-27 **repontar a tela** pro `bulk-update` (não criar alias — evita superfície de escrita nova numa feature que o upstream vai depreciar). §Goals já corrigido; a linha do `.tsx` **foi aplicada em 2026-09-21**, depois de o [#7523](https://github.com/wagnerra23/oimpresso.com/pull/7523) entregar o `UC-PBULK-05` — a condição que o próprio canon exigia ("viaja junto"). ⚠️ Isso **não** liga a feature: `enable_product_bulk_edit` segue `false`. |

> Fechadas em 2026-12-25: a coluna de locais (UC-PBULK-16) e a entrada pela lista (UC-PBULK-14).

Detalhe + contrato executável: [`BulkEdit.casos.md`](BulkEdit.casos.md) §"Três fatos medidos" e §Backlog.

## Refs

- Casos (contrato): [`BulkEdit.casos.md`](BulkEdit.casos.md) — UC-PBULK-01..17
- RUNBOOK: [`memory/requisitos/Produto/_telas/RUNBOOK-produto-bulk-edit.md`](../../../../memory/requisitos/Produto/_telas/RUNBOOK-produto-bulk-edit.md)
- Visual comparison: [`memory/requisitos/Produto/_telas/produto-bulk-edit-visual-comparison.md`](../../../../memory/requisitos/Produto/_telas/produto-bulk-edit-visual-comparison.md)
- SDD: [`SDD-tela-cadastro-produto-v1.0.md`](../../../../memory/requisitos/Produto/SDD-tela-cadastro-produto-v1.0.md) §5.3 **F5.1** + §6.1 `CU-PROD-06`
- ADR 0149

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-05-15 | [W2-C] | Charter criado em Wave 2 B4 Produto. |
| 2026-07-26 | [CC] `sdd-from-source` | **Só fatos** (nenhuma intenção tocada): §Refs apontava pra `memory/requisitos/Inventory/…`, path que **não existe** (`ls memory/requisitos/Inventory/` = só `BRIEFING.md` + `SPEC.md`) → corrigido pros paths reais em `Produto/_telas/`, que o próprio frontmatter já usava. §Pest GUARD prometia teste cross-tenant inexistente → reconciliado com os testes que existem + o novo `UC-PBULK-02`. Nova §Divergências abertas registra 3 promessas não cumpridas **sem** escolher remédio. Link pro `casos.md` (trio). |
| 2026-12-22 | [W+C] | Envio só com o preço mexido (UC-PBULK-09); corrigido o fato sobre o botão de entrada. |
| 2026-12-25 | [W+C] | A tela passou a gravar tudo o que a Blade grava e a abrir pela chave da empresa; fechadas duas divergências. |
