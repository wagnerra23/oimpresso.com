---
id: resources-js-pages-compras-index-charter
page: /compras
component: resources/js/Pages/Compras/Index.tsx
owner: wagner
status: draft
status_detail: scaffold
last_validated: "2026-05-25"
parent_module: Compras
states: [loading]  # gate L2 — dark/empty podados antes (flaky); `default` podado em 2026-08-26 pelo mesmo motivo, agora MEDIDO: 2 regenerações do MESMO commit de main deram bytes diferentes · sync com tests/Browser/visreg-states.json
parent_spec: memory/requisitos/Compras/SPEC.md
related_adrs: [93, 94, 101, 104, 107, 114, 141, 149]
related_us: [US-COM-001]
related_prototype: prototipo-ui/cowork/Wagner/compras-page.jsx
related_visual_comparison: memory/requisitos/Compras/_telas/cockpit-visual-comparison.md
related_runbook: memory/requisitos/Compras/RUNBOOK-compras-index.md
related_proto_baseline: memory/requisitos/Compras/compras.proto-baseline.json
tier: A
charter_version: 2
related_proposals:
  - "compras-purchase-convergencia-c1"
---

# Page Charter — /compras (cockpit · v2 C1 convergência)

> **Status v2 (2026-05-25):** mantém Wave 1+2+3+4 visual scaffold mas pivota Non-Goals + Anti-hooks via convergência C1 — cockpit `/compras` delega CRUD pra trilho A `Pages/Purchase/*` Inertia (Wave 2 B5 piloto MWART · ADR 0141). Botão "+ Nova compra" deixa de prometer Wave 8 com `/compras/create` e passa a `router.visit('/purchases/create')`. Ver ADR proposta [`compras-purchase-convergencia-c1`](../../../../memory/decisions/proposals/compras-purchase-convergencia-c1.md).
>
> **Status v1 original (2026-05-21):** F1 pin literal do protótipo Cowork canônico (`compras-page.jsx`).
>
> Persona: todo user com permission `compras.view` + `purchase.create/update` pros botões (C1 — sem alias `compras.create`). Larissa @ ROTA LIVRE biz=4 (1280px, vestuário, não-técnica) é a piloto de Wave 4.5+ (GradeMatrixInput).

---

## Mission (1 frase)

Servir como **cockpit operacional de Compras** entregando 4 KPIs (a pagar / em trânsito / volume mês / fornecedores) + lista paginada filtrável por estágio FSM + drawer detalhe, em ≤800ms numa shell Inertia React preservando 100% do visual Cowork canônico.

---

## Goals — Features (faz)

- AppShellV2 layout com breadcrumb único `Compras`
- 4 KPI cards (a pagar / em trânsito / volume do mês / fornecedores ativos) — agregados server-side scoped `business_id` via `ComprasService::calcularKpis`
- Tabela paginada (25 linhas/página) com colunas Compra / Fornecedor / Data / Estágio (pill colorida) / Itens / Total / A pagar / NF-e
- Filtros da lista, no desenho do protótipo (`CmpFiltros`): Filial (só com mais de uma), Fornecedor, Etapa, Pagamento, De e
  Até, com um chip removível para cada filtro ligado. Filtram no servidor e ficam na query string; a lista, o contador e o
  rodapé contam as mesmas compras (UC-CMP-18). Até 2026-12-29 eram 4 abas que filtravam só a página aberta <!-- reconciliação factual 2026-12-29 -->
- Ações da linha, no desenho do protótipo (`AcoesLinha`): Ver, Imprimir e Imprimir etiquetas em ícones à vista; o resto no
  menu "⋮", com Excluir por último e confirmação no diálogo do sistema. Editar, Atualizar status e Notificação pedem
  `purchase.update`; Excluir pede `purchase.delete` (UC-CMP-20). Compra fora do prazo,
  com devolução ou consignada mostra as três de edição apagadas, com o motivo que o servidor manda (UC-CMP-21) <!-- reconciliação factual 2027-01-01 -->
- Search input header (placeholder Wave 5+ — sem ação MVP)
- Drawer simples ao clicar linha — mostra ref, fornecedor, data, status, total, due (sem 5 tabs detalhadas — Wave 6+)
- Botão "+ Nova compra" aparece quando o usuário tem `purchase.create` → `router.visit('/purchases/create')` (C1 · delega ao trilho Purchase Inertia, conforme Non-Goal abaixo) <!-- reconciliação factual 2026-07-31 — ver §Reconciliação -->
- Botão "↓ Importar XML" disabled (Wave 6 abre modal DFe pendentes)
- Inertia::defer obrigatório em `kpis` e `rows` (pattern canônico — props caras default defer)
- CSS bundle `cowork-compras-bundle.css` aplicado INTEIRO (1ª aplicação Tier 0 — proibicoes.md)
- Permission gate `compras.view` — sem permission, retorna 403
- Multi-tenant Tier 0 ADR 0093 IRREVOGÁVEL — `business_id` derivado de `auth()->user()->business_id` (não `session()` — US-COM-007) escopa todas as queries <!-- reconciliação factual 2026-07-31 — ver §Reconciliação -->
- `abort_if($businessId <= 0, 403)` + cross-check `session` × `auth` (defense-in-depth, US-COM-007)
- Onda E parte 3: cartões do gerente das compras no topo (pedido atrasado e estoque mínimo, até 5, propostas primeiro) —
  `GET /compras/cartoes-do-gerente` (rota `compras.cartoes-do-gerente`, `ComprasController@cartoesDoGerente`, `compras.view`).
  Sem o Forja o contrato nulo devolve lista vazia e nada aparece (UC-CMP-14).
- Gaveta da compra: "OS que usam este material", com link para a Ficha da OS no Quadro da Produção (prop
  `compra_detalhe.ordens`, contrato do núcleo `OrdensDoMaterial`; pede o pacote de Produção e `producao.access`) — UC-CMP-15.

---

## Non-Goals — Features (NÃO faz)

> Anti-alucinação. Cada item vira Pest GUARD test futuro.

- ❌ **NÃO renderiza DrawerView 5 tabs** (Resumo/Itens/Documentos/Pagamentos/Histórico) — backend `show()` ainda não existe. Wave 6+ habilitam
- ❌ **NÃO importa XML DF-e** — botão disabled. Bridge `ImportarDfeComoCompraService` vem na Wave 6
- ❌ **NÃO replica form Create no estilo Cowork** — botão "+ Nova compra" delega `/purchases/create` Inertia via `router.visit` (C1 · ADR `compras-purchase-convergencia-c1`). Criar `Pages/Compras/Create.tsx` só se review trigger ativar (vertical-específico vestuário Larissa)
- ❌ **NÃO renderiza GradeMatrixInput inline** — entrada matricial tam×cor entra em `Pages/Purchase/Create.tsx` ou no futuro `Pages/Compras/Create.tsx` vertical-específico (Wave 4.5+)
- ❌ **NÃO substitui `/purchases` legacy via 301** — C1 inverte direção: `/purchases` é canônico Inertia React (Wave 2 B5 piloto MWART), `/compras` é cockpit complementar. Coexistem
- ❌ **NÃO usa session storage** pra filtros — query string (`?stage=...&q=...`) anti-hook charter
- ❌ **NÃO mock data** — se backend retornar `null/[]`, UI mostra empty state real (não inventa números)
- ❌ **NÃO tem aba nem ficha própria de Fornecedores** — decisão [W] 2026-09-24 (thread 03 do playbook Compras, D-FORN): fornecedor é `contacts type=supplier`, e o menu Compras ganha o atalho `Fornecedores → /cliente?type=supplier` (ghost no `DataController`), que é a lista que já existe. A ficha do fornecedor (histórico, prazo médio, ruptura = supplier scorecard C11) segue **segurada** no `SPEC.md` §9

---

## UX targets (mensuráveis)

- **First-paint ≤ 800ms** (Inertia::defer skeleton inicial em ≤100ms, props completam em ≤800ms)
- **0 erros JS console** (Pest GUARD valida pós-merge via Chrome MCP `read_console_messages`)
- **Larissa entende KPIs em ≤ 5s** — cards com label PT-BR + tom semântico (warn=a pagar, ok=fornecedores)
- **Tabela 25 linhas paginada** sem scroll horizontal em 1280px (Larissa monitor)
- **Drawer abre ≤ 200ms** após click linha (state local)

---

## Anti-hooks (sinais de drift)

> Quando esta tela "ganhar" funcionalidade, suspeite — fica fácil escorregar pra F6 Hard sem ADR.

- ⚠️ Aparecer **modal "Importar XML" funcional** sem ADR Wave 6 promovida — drift, exige ImportarDfeComoCompraService completo
- ⚠️ Aparecer **GradeMatrixInput inline** no cockpit — drift, esse componente vive em `Pages/Purchase/_components/GradeMatrixInput.tsx` (consumido por `Pages/Purchase/Create.tsx` · C1) ou, **SE o review trigger da ADR C1 ativar**, num futuro `Pages/Compras/Create.tsx` vertical-específico — nunca numa rota `/compras/create`, que a ADR C1 §Consequências declara *"404 definitivamente"*. _(Ponteiro corrigido 2026-09-04: a redação anterior citava `/compras/create` + `US-COM-005 Wave 4.5`, mas o placement da US-COM-005 foi fechado em `Pages/Purchase/Create.tsx` pelo `SPEC.md:157` em 2026-06-22 — com âncora `**Implementado em:**` e arquivo único no `git ls-files`. A escotilha condicional segue **viva**; esta é a formulação que o §Backlog desta mesma tela já carregava.)_
- ⚠️ Aparecer **dependência nova** (AG Grid, Handsontable, etc) — drift custo bundle, viola arte 2026-05-21 (TanStack v8 headless é o caminho)
- ⚠️ Aparecer **botão "criar compra inline" que NÃO seja `router.visit('/purchases/create')`** — drift C1, exige novo ADR pra reverter convergência
- ⚠️ Aparecer **`Pages/Compras/Create.tsx` ou `Pages/Compras/Edit.tsx`** — drift C1 (review trigger #1 da ADR ativa antes)
- ⚠️ Aparecer **`<a href="/purchases/*">` ou `window.location.href='/purchases/*'`** em qualquer componente Compras — cai no Blade legacy sem header `X-Inertia`. Usar `router.visit(...)` Inertia
- ⚠️ Aparecer **session storage** para filtros — preferir query string (`?stage=...`)
- ⚠️ Aparecer **mock data** (`rand()`, fixtures hardcoded) em controller ou Page — banido por LICOES_F3_FINANCEIRO_REJEITADO M-AP-2

---

## Test plan (Pest GUARD)

Cobertos em `Modules/Compras/Tests/Feature/ComprasIndexTest.php`:

1. ✅ `rota /compras responde 200 com permission compras.view`
2. ✅ `index renderiza Inertia component Compras/Index`
3. ✅ `sem permission compras.view → 403`

Já cobertos (item 4 saiu de "Wave 7 adicionará" — o teste NASCEU; correção factual 2026-07-27):

4. ✅ `Multi-tenant — não vaza compras de outro business` (invariante ADR 0093) —
   `Modules/Compras/Tests/Feature/MultiTenantTest.php` (cenários 1-4, biz=1 vs biz=99) +
   `MultiTenantSqlGuardTest.php` (invariante SQL do JOIN, US-COM-009). Ambos na allowlist da lane
   `PHP / Pest (Compras · MySQL)` — **advisory**, não bloqueia merge.

Ainda pendentes:

5. `KPIs calculam correto — aberto/transito/mes/fornec batem queries diretas` (o isolamento cross-tenant dos KPIs já é coberto pelo cenário 3 do `MultiTenantTest`; falta o cálculo em si)
6. ✅ `Filtros de servidor (filial, fornecedor, etapa, pagamento, De, Até)` — `Modules/Compras/Tests/Feature/ComprasFiltrosDaListaContratoTest.php` (UC-CMP-18). A aba "Em trânsito" (`ordered` + `pending`) saiu com as abas
7. `Inertia::defer renderiza skeleton + completa em <800ms` (smoke timing)

---

## Backlog (não no escopo Waves 1-5)

- ~~**US-COM-002 Wave 8** — Nova compra inline (`/compras/create` Inertia)~~ — **cancelada via C1** (delega `/purchases/create`)
- ~~**US-COM-004 Wave 8** — Deprecar `/purchases` legacy (301 + feature flag)~~ — **invertida via C1** (`/purchases` canon, `/compras` cockpit complementar)
- **US-COM-003 Wave 6** — Importar XML DF-e (modal + bridge `ImportarDfeComoCompraService`) — **mantida** (GAP NOVO único)
- **US-COM-005 Wave 4.5** — GradeMatrixInput.tsx vestuário Larissa biz=4 — vai pra `Pages/Purchase/Create.tsx` (C1) ou futuro `Pages/Compras/Create.tsx` SE review trigger ADR C1 ativar
- **Drawer 5 tabs** — Resumo/Itens/Documentos/Pagamentos/Histórico (Wave 6+ quando `show()` existir) — **mantido** (diferencial UX cockpit)
- **Link "Ver tela cheia" no drawer** apontando `/purchases/{id}?v=2` — V2 polimento C1
- ~~**Server-side filter persistido**~~ — **entregue em 2026-12-29** (UC-CMP-18)

---

## Reconciliação factual (2026-07-31 · agent `sdd-from-source`, Fase 2.6)

> Só **FATO verificável** — a intenção (Non-Goals, Anti-hooks) fica intocada; divergências de intenção vão pra [W] (ver SDD §5.4.3/§5.4.4 e `Index.casos.md`).

| Antes (scaffold v1) | Agora | Evidência |
|---|---|---|
| Goal *"Botão Nova compra **disabled** (Wave 8 abre `/compras/create`)"* | delega `router.visit('/purchases/create')` quando há `purchase.create` | `Index.tsx` :280-289 (botão condicional + `router.visit`) + o próprio §Non-Goals v2 (*"delega `/purchases/create`"*) — o texto v1 se contradizia |
| Goal *"`session('user.business_id')` em todas queries"* | `auth()->user()->business_id` (não session) + `abort_if(<=0)` + cross-check | `ComprasController@index` :50-59 · **US-COM-007** (landed + testado por `MultiTenantTest`) · SDD §3 |

Ambos eram remanescentes v1 que o pivô v2 (C1, 2026-05-25) não atualizou. O segundo era **instrução ativa pra regressão** ([proibicoes §Precedência](../../../../memory/proibicoes.md)): mandava usar `session`, exatamente o que a US-COM-007 corrigiu. `last_validated` **não** foi bumpado (fix pontual ≠ re-validação completa).

---

## Refs

- [Index.casos.md](Index.casos.md) — **contrato de teste da tela** (UC-CMP-01..08), irmão do trio. Nasceu 2026-07-27 (chip S1 do passo 5)
- [memory/requisitos/Compras/SDD-tela-cockpit-compras-v1.0.md](../../../../memory/requisitos/Compras/SDD-tela-cockpit-compras-v1.0.md) — **SDD do domínio** (§5 fluxos · §6 CU-COM-01..09), de onde os UC derivam
- [memory/requisitos/Compras/SPEC.md](../../../../memory/requisitos/Compras/SPEC.md) — US-COM-001
- [memory/requisitos/Compras/RUNBOOK-compras-index.md](../../../../memory/requisitos/Compras/RUNBOOK-compras-index.md)
- [memory/requisitos/Compras/BRIEFING.md](../../../../memory/requisitos/Compras/BRIEFING.md)
- [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) — Multi-tenant Tier 0 IRREVOGÁVEL
- [ADR 0094](../../../../memory/decisions/0094-constituicao-v2-7-camadas-8-principios.md) — Constituição v2
- [ADR 0104](../../../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md) — Processo MWART canônico
- [ADR proposta compras-modulo-greenfield-hibrido](../../../../memory/decisions/proposals/compras-modulo-greenfield-hibrido.md) — supersedes_partially por C1 (Wave 8 cancelled)
- [ADR proposta compras-purchase-convergencia-c1](../../../../memory/decisions/proposals/compras-purchase-convergencia-c1.md) — **C1 vigente nesta charter v2**
- [ADR 0141 skill migracao-blade-react](../../../../memory/decisions/0141-skill-migracao-blade-react.md) — piloto Wave 2 B5 do trilho A Purchase
- [Pages/Purchase/Create.charter.md](../Purchase/Create.charter.md) — Tier A ★ intocado por C1
- Pattern Soft wrapper precedente: PR [#1288 Caixa](https://github.com/wagnerra23/oimpresso.com/pull/1288) + PR [#1297 Home](https://github.com/wagnerra23/oimpresso.com/pull/1297)
- Protótipo canon: `prototipo-ui/cowork/Wagner/compras-page.{jsx,css}`
- `Modules/Compras/Http/Controllers/ComprasController.php` — Controller Wave 3
- `Modules/Compras/Services/ComprasService.php` — Service Wave 3
