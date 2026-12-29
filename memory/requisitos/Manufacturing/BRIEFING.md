---
id: requisitos-manufacturing-briefing
module: Manufacturing
status: parcial
status_nota: "Migração Inertia com CUTOVER concluído em 2026-09-04 — as 5 telas servem nos endereços canônicos (/manufacturing/recipe, /production, /report, /settings, /insumos), com ?legacy=1 devolvendo o Blade no mesmo endereço e /v2/* como 301. O editor de ingredientes (US-MANU-006) entrou em 2026-10-08 atrás de ?tela=nova, com as 6 regras de tela provadas em vitest. Falta a US-MANU-007 (formulário de ordem, travada por decisão FSM). Sem pilot dedicado; provê custeio/BOM."
updated_at: "2026-12-28"
owner: W
related_adrs:
  - 0011-alinhamento-padrao-jana
  - 0093-multi-tenant-isolation-tier-0
  - 0101-tests-business-id-1-nunca-cliente
---

# BRIEFING — Modules/Manufacturing

> **Estado consolidado 1-pager** — atualizado por PR mergeado conforme skill `brief-update` (Tier B).
> Refresh de frescor 2026-07-18 (briefing↔código). Update material anterior: 2026-05-16 (Wave Massive — FSM canon via OficinaAuto).

## O que é

Módulo Manufacturing herdado UltimatePOS — gestão de **receitas/BOM (Bill of Materials)** + ordem de produção (`production_purchase`) + custeio dinâmico via chain `Variation→Product`. Modular monolith nWidart. Multi-tenant indireto (chain `products.business_id`).

**Backend:** `Modules/Manufacturing/` · **Frontend:** 6 páginas Inertia em `Pages/Manufacturing/` — `Index` (ordens), `Recipes`, `Report`, `Settings`, `Insumos` e `IngredientesEditor` — mais Blade legado que segue vivo: criar, gravar, editar, ver e excluir **ordem de produção**, `recipe/create`, `recipe/show` e o editor sem `?tela=nova`.

## O que mudou desde jun/2026 (corrigido em 2026-10-20)

A versão anterior desta seção dizia "sem nova capacidade desde jun/2026". Estava errada: o próprio frontmatter e a tabela abaixo registram o contrário. O que entrou de set a out/2026 ([M+C]/[F+C], PRs #8289 a #9587):

- **Cutover** das 5 telas para os endereços canônicos (2026-09-04); `?legacy=1` devolve o Blade e `/v2/*` é 301.
- **Receitas, Ordens, Relatório, Configurações e Insumos** em Inertia, na grade do DS e com a barra de abas única.
- **Editor de ingredientes** (US-MANU-006) e janela **Nova receita** com cópia de receita; servidor recalcula o custo e só grava/apaga receita da própria empresa.
- **Painel lateral da ordem** de produção (somente leitura) e indicadores que seguem local e período.
- Hoje (2026-10-20) entrou o método de custo por insumo (UC-INSMET-01..05, US-COM-024, [W+C]); só o `Insumos.casos.md` está neste módulo.

## Decisão [W] 2026-10-13 — Fabricação × Produção (o código ainda não segue)

Aceita em [2026-10-09-fabricacao-vs-producao-decisao-w.md](../../decisions/proposals/2026-10-09-fabricacao-vs-producao-decisao-w.md): **D1** sim (Fabricação é cadastro; a ordem nasce em Produção) · **D2** `product_bom` é a fonte única da composição · **D3 a D6** como recomendado (ordem pode existir sem material, mas só inicia com ele · desperdício sai da composição · regra de consumo vem da unidade do insumo). A **US-MANU-007 está cancelada**.

Estado do código (leitura de 2026-10-20, `origin/main` `40463a2b18`): **nada disso foi implementado ainda neste módulo**.

- A ordem `production_purchase` ainda é criada, finalizada e baixa estoque aqui (Blade); os botões de criar apontam para `/manufacturing/production/create`. `Modules/Producao` já existe (ADR 0431 e 0436).
- `product_bom` aparece em 0 arquivos de `Modules/Manufacturing` e `Pages/Manufacturing`; o editor grava em `mfg_recipes`, lida por `ProductController`, `ProdutoUnificadoController` e `ProductUtil`.
- `waste_percent` segue na receita, no custo e no editor. Não há estado "aguardando material" nem regra de consumo pela unidade.
- **2026-10-25 — D4 aplicada nas telas** (decisão [W] 2026-10-23: desperdício é somente na Produção): a lista de Receitas perdeu o cartão e o filtro "Desperdício ≥ 8%"; lista, gaveta e ficha mostram a quantidade produzida; o editor perdeu o campo. O `waste_percent` **continua gravado** e o editor o envia como veio: a ordem Blade ainda usa o % da receita para sugerir as unidades perdidas, e o % por ingrediente ainda aumenta a baixa de estoque na produção. Apagar ou parar de usar o dado é decisão própria (mexe em estoque).
- Hipóteses de risco sem teste (Tier 0): H1 `store`, H2 `get-recipe-details`, H3 `update-product-prices` e `SettingsController@store` sem permissão do módulo — ver US-MANU-008 no SPEC.

## Correção de frescor (briefing estava STALE)

A versão anterior afirmava "Frontend Inertia/React ❌ pendente" e "Charter páginas Inertia ❌ N/A". **Ambas ficaram desatualizadas** — a migração MWART Wave J já landou:

- Existe `resources/js/Pages/Manufacturing/Index.tsx` — lista de produções (`production_purchase`) em Inertia/React, padrão PT-01.
- Rota `GET /manufacturing/production` → `ProductionController@index` (delega a `@indexV2`) → `ProductionService` (scoped por `business_id`, Tier 0 ADR 0093). **Cutover 2026-09-04:** o endereço canônico serve a tela React; `?legacy=1` devolve o Blade no MESMO endereço e `/v2/production` virou 301. Nenhuma rota removida.
- Charter existe: `Index.charter.md` (`status: draft`, page_id `manufacturing-index`).

## Onde é usado (reverificado por grep 2026-09-03)

- **Modules/OficinaAuto** e **Modules/ComunicacaoVisual** — **NÃO consomem** `RecipeBomService`/`ProductionService`/`MfgRecipe`/`ManufacturingUtil`. Varredura (`Manufacturing|mfg_recipe|MfgRecipe`, case-insensitive) nos dois módulos: **0 arquivos**. O claim herdado do briefing anterior ("consumo de BOM/custeio afirmado") era falso — corrigido aqui, não repetido.
- Núcleo: qualquer biz com `manufacturing_module` na assinatura (não reverificado — é o pacote UltimatePOS, não um consumo de código).

## Capacidades atuais (estado real — pelo código)

| Capacidade | Status | Onde |
|---|---|---|
| CRUD Recipe + Ingredients + IngredientGroup | ✅ legacy estável | `RecipeController`, `MfgRecipe`, `MfgRecipeIngredient` |
| Production Order (`production_purchase`) | ✅ legacy | `ProductionController` |
| Custo dinâmico (ingredientes + waste% + production cost) | ✅ legacy | `ManufacturingUtil::getRecipeTotal` |
| Custo unitário Service-extracted | ✅ | `Services/RecipeBomService` |
| Lista produções Inertia v2 (MWART Wave J) | 🟢 **presente (era ❌ no briefing)** | `Pages/Manufacturing/Index.tsx` + `ProductionController@indexV2` + `ProductionService::listProductions/summary` |
| KPIs dashboard (window / custo médio) | ✅ código presente | `ProductionService::windowKpis`, `averageProductionCost` |
| Observabilidade OTel (spans por biz) | ✅ | `OtelHelper::spanBiz` em `ProductionService`/`RecipeBomService` |
| Log LGPD com PiiRedactor | ✅ | `ProductionService::logProductionEvent` |
| Multi-tenant isolation Pest | ✅ | `Tests/Feature/MultiTenantIsolationTest` |
| BOM integrity + Smoke routes + Scaffold Pest | ✅ | `RecipeBomIntegrityTest`, `SmokeRoutesTest`, `ScaffoldManufacturingTest` |
| **Consulta de receitas Inertia** (KPIs · busca · drawer de custo · ficha PT-07) | 🟢 **novo (Wave 29)** · desde 2026-10-02 a lista pagina no **servidor** (10 por página) na grade do DS, com "selecionar todas" valendo para as filtradas de todas as páginas | `Pages/Manufacturing/Recipes.tsx` + `RecipeController@index` + `RecipeBomService::{listRecipesWithCost,filtrarOrdenar,kpis}` + `shared/DataTable` (`density="grid"`) |
| **Relatório de produção do período, agrupado por produto** | 🟢 **em produção (Wave 30, US-MANU-002)** — mergeada em `ba5e61b6c`, deploy 2026-09-03 OK | `Pages/Manufacturing/Report.tsx` + `ProductionController@reportV2` + `ProductionService::reportByProduct` (reusa `RecipeBomService::calculateUnitCost`, prova algébrica em `RUNBOOK-report.md §1`) |
| **Configurações do módulo (Inertia)** | 🟢 **novo (Wave 31, US-MANU-003)** — código escrito, Pest na lane de CI | `Pages/Manufacturing/Settings.tsx` + `SettingsController@indexV2` (o `@store` legado é reusado SEM alteração) |
| **Ordens de produção — 8 colunas do §4.5** | 🟢 **emenda (Wave 32, US-MANU-004)** — Produto/Qtd/Custo unit. + sufixo `fix` + rodapé; corrigiu N+1 do `location` que existia desde a Wave J | `Pages/Manufacturing/Index.tsx` + `ProductionService::enrichProductionRows` + `StatusBadge` domínio `producao` |
| **Insumos — impacto reverso + simulador de preço** | 🟢 **novo (Wave 33, US-MANU-005)** — traz o backend que o §18.3 declarava faltar (`usosDoInsumo`); simulação RECALCULA pela fórmula real, não pelo atalho aditivo do protótipo | `Pages/Manufacturing/Insumos.tsx` + `RecipeController@insumos` + `RecipeBomService::{usosDoInsumo,listInsumosComUso}` |
| **Editor de ingredientes (Inertia)** | 🟢 **entregue em 3 etapas (US-MANU-006)** — #9059 leitura · #9068 edição · #9072 excluir e link da lista. Abre em `/manufacturing/add-ingredient?variation_id=N&tela=nova`; sem `tela=nova` o endereço segue servindo a janela Blade. Servidor recalcula o custo e recusa receita vazia (#9051); só apaga receita da própria empresa (#9071). As 6 regras de tela do handoff §5 têm teste vitest/jsdom (UC-INGRED-08..13, lane `manufacturing-jsdom-gate`) | `Pages/Manufacturing/IngredientesEditor.tsx` + `RecipeController@addIngredients` (ramo `tela=nova`) + `RecipeBomService::{editorDaReceita,buscarInsumos}` |
| **Validade e etiqueta do preparo** (US-ESTOQUE-050) | 🟡 código escrito, Pest na lane de Estoque; desligada, por empresa (`validade_do_preparo`) | `app/Services/Estoque/ValidadeDoPreparo.php` + botão Etiqueta em `OrdemDrawer.tsx` → `/labels/show?ordem_id=` |
| **Ordem guarda o insumo** | 🧪 código e teste escritos, lane pendente (US-ESTOQUE-030); regra `reservar_insumo_da_ordem`, desligada por empresa | `app/Services/Estoque/ReservaDoInsumoDaOrdem.php`, chamado por `AndamentoDaOrdem`, `OrdemEmRascunho`, `ReaberturaDaOrdem` e `ProductionController` |
| **Retalho com medida e corrida do aço** | 🧪 idem (US-ESTOQUE-031); regra `medida_da_sobra` | `app/Services/Suprimentos/RetalhosComMedida.php` |
| **Perda no terceiro abate a ordem e pode ser cobrada** | 🧪 idem (US-ESTOQUE-032); regra `perda_no_terceiro` | `FabricacaoEmTerceiro` (núcleo) + `OrdemEmRascunho::perder` |
| Charter páginas Inertia | 🟡 6 em draft (não `live`) | `Index` · `Recipes` · `Report` · `Settings` · `Insumos` · `IngredientesEditor` |
| **Acerto e tiragem separados** | 🧪 código e teste escritos, lane pendente (US-ESTOQUE-041); regra `acerto_e_tiragem`, desligada por empresa | `app/Services/Estoque/AcertoETiragem.php`, chamado por `AndamentoDaOrdem`, `OrdemEmRascunho` e `ProductionController@update` |
| **Troca por insumo equivalente** | 🧪 código e teste escritos, lane pendente (US-ESTOQUE-042); regra `insumo_equivalente`, desligada por empresa | `app/Services/Estoque/InsumoEquivalente.php`, `OrdemEmRascunho::trocar` |

## Gaps catalogados

- **Charter draft → live** — `Index.charter.md` e `Report.charter.md` seguem `status: draft` (sem `smoke:` ainda); promover exige Wagner aprovar UX screenshot (anti-hook do charter).
- **Wave 30 (US-MANU-002, Relatório) sem verificação real ainda** — código completo (backend + frontend + charter + casos + Pest), `php -l`/`tsc` limpos, mas **Pest não rodou no CT 100** e **smoke prod não foi feito**. Não declarar "pronto" até isso fechar — proibicoes.md §"Claim sem evidência".
- ~~**Cobertura Spatie permissions** — `R-MANU-001..005` no SPEC ainda com `_lacuna_`~~ — **fechado em 2026-09-03**: `Modules/Manufacturing/Tests/Feature/PermissionsTest.php` criado (R-MANU-002/003/005 por HTTP real; R-MANU-001 já estava em `MultiTenantIsolationTest`, linha do SPEC só desatualizada). **Achado durante o fix:** R-MANU-004 (`manufacturing.edit_recipe`) protege uma rota que não existe — `UpdateRecipeRequest` não está wired a nenhum PUT/PATCH (`Route::resource(...)->except('edit','update')`). Fica registrado no SPEC, não escondido.
- ~~**US-MANU** — SPEC sem user stories escritas~~ — **fechado em 2026-09-02**: `US-MANU-001` foi escrita a partir do handoff "PROTÓTIPO OFICIAL - FABRICAÇÃO V1" (§2 + §17), com DoD e `**Testado em:**` ancorados.
- **MWART parcial** — migraram a lista de produções (Wave J), a **consulta** de receitas (Wave 29), o **relatório do período** (Wave 30) e as **configurações** (Wave 31). O editor de ingredientes migrou em 2026-10-08 (etapas 1-3, ver tabela acima). Segue Blade o formulário de ordem — última da ordem de custo crescente (decisão [M] 2026-09-02). **US-MANU-007 (formulário de ordem) está TRAVADA** aguardando decisão [W] sobre o caminho rascunho→finalizada (é Tier 0 de ESTOQUE — ver SPEC).
- ~~**Aba Insumos não existe** — §18.3: `usosDoInsumo` é cálculo novo sem backend~~ — **fechado em 2026-09-04** (Wave 33): o método existe, com JOIN de tenant e teste. A lista de insumos é DERIVADA dos ingredientes (o app não tem flag de matéria-prima) — ver `RUNBOOK-insumos.md §2`.
- **Atualizar preço de venda em massa não implementado** — §18.1 proíbe o `custo × 2` do protótipo, e a regra de markup real não foi decidida. É Tier 0 de valor.
- **E2E de `Recipes.tsx` deixado pendente por decisão explícita ([F] 2026-09-03)** — `Recipes.casos.md` tem 8 itens no "Backlog de casos" (comportamento de navegador: busca/atalho `/`, KPI-filtro, ordenação, seleção, cor da margem, drawer, ficha sem valor). `e2e/manufacturing-recipes.spec.ts` já rascunha 4 deles como `test.fixme` — não rodam porque falta fixture Playwright autenticada (sessão + business com receitas semeadas) pro módulo Manufacturing; os outros 4 nem chegaram a ser esboçados. Não quebra gate nenhum hoje (backlog declarado ≠ UC órfão), mas fica sem cobertura de regressão de navegador. **Retomar quando alguém for mexer na tela de novo, ou se pedirem explicitamente.**

## Decisões canônicas relacionadas

- [ADR 0011](../../decisions/0011-alinhamento-padrao-jana.md) Padrão Jana/Repair/Project
- [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) Multi-tenant Tier 0 (chain `products.business_id` aplicável aqui)
- [ADR 0101](../../decisions/0101-tests-business-id-1-nunca-cliente.md) Tests biz=1, nunca biz=cliente real (biz=4 Larissa proibido aqui)

## Próximos passos sugeridos

1. ~~Reverificar (grep) se OficinaAuto/ComunicacaoVisual realmente consomem `RecipeBomService`/`ProductionService`~~ — **fechado 2026-09-03**: reverificado, 0 arquivos, claim removido (ver seção acima).
2. ~~`PermissionsTest` fechando `R-MANU-001..005`~~ — **fechado 2026-09-03** (ver Gaps catalogados).
3. Promover os charters draft → live após screenshot aprovado por Wagner (agora são três: `Index`, `Recipes`, `Report`). Smoke de `Recipes.charter.md` **fechado 2026-09-03** — falta a aprovação do screenshot pelo Wagner (`Index.charter.md` e `Report.charter.md` seguem sem smoke registrado).
4. *(a confirmar — há medições em produção registradas depois do cutover, #8636 · #8772 · #9587; reler antes de repetir)* **Smoke prod das 5 telas nos endereços canônicos** (`/manufacturing/recipe`, `/production`, `/report`, `/settings`, `/insumos`) — nenhuma foi aberta e verificada depois do cutover de 2026-09-04. CI verde não é smoke: conferir também que `?legacy=1` ainda devolve o Blade e que a entrada de Insumos aparece no menu lateral.
5. ~~US-MANU-003 (Configurações do módulo)~~ — **entregue** (Wave 31). Próximo: ADR das decisões D1 a D6 e a US-MANU-008 (escopo por empresa nas rotas legadas), em testes vermelhos antes de qualquer correção.
6. Migração MWART do CRUD/Recipes avaliada quando OficinaAuto consumir BOM via UI Inertia (segue sem consumo — item 1 acima).

## Nota atual

**?/100 (stale)** — última medição registrada **48/100** em 2026-05-16 (Wave Massive). O código evoluiu depois (Wave J v2 list + Wave 14/17/26/27 observ./dashboard/LGPD), então o 48 já não reflete o estado. **Não reavaliável**: a rubrica `module-grade` foi APOSENTADA em 2026-09-15 ([ADR 0399](../../decisions/0399-aposentar-rubrica-module-grade-gate-e-baseline.md)) — **não existe mais nota de módulo, nem comando que a calcule**. O 48/100 fica como último valor conhecido, datado. Anti-fabricação segue valendo — nenhum número novo foi inventado no lugar.

---
**Atualizado:** 2026-12-28 — reserva do insumo, retalho com corrida e perda no terceiro (US-ESTOQUE-030 a 032); acerto e tiragem, e insumo equivalente (US-ESTOQUE-041 e 042). [W+C]

**Antes:** 2026-10-20 — seção "sem nova capacidade" corrigida, decisão [W] de 13/10 registrada e estado do código confrontado com ela. [CC]

**Antes:** 2026-10-09 — o editor de ingredientes (US-MANU-006) entra na tabela de capacidades e sai da lista do que segue em Blade; as 6 regras de tela do §5 ganham teste vitest (UC-INGRED-08..13). [M+C]

**Antes:** 2026-09-02 — a consulta de receitas entra em `/manufacturing/recipe` (Wave 29,
porte do handoff "PROTÓTIPO OFICIAL - FABRICAÇÃO V1"). O dono vivo da nota do módulo é o
`Module Grades Gate`, que a publica no corpo de cada PR — este briefing aponta pra ele em vez
de repetir o número, que apodreceria aqui. [CC]
