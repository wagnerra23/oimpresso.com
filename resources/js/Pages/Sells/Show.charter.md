---
id: resources-js-pages-sells-show-charter
page: /sells/{id}
component: resources/js/Pages/Sells/Show.tsx
related_visual_comparison: memory/requisitos/Sells/show-visual-comparison.md
related_prototype: n/a (herda PT-03 Detalhe; segue o Padrão de Tela)
owner: wagner
status: draft
last_validated: "2026-07-27"
parent_module: Sells
related_adrs: [104, 107, 110, 143, 149, 93]
# Única US do SPEC de Sells que reivindica ESTA tela por nome: US-SELL-014 §Mudanças
# correlatas — "UI tela `/sells/{id}` ganha card 'Documentos Fiscais' listando N notas".
related_us: [US-SELL-014]
tier: A
charter_version: 2
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/vendas-page.jsx"
  blueprint_screenshot_approval: "SYNC_LOG pendente verificar Wagner (ADR 0149)"
  derived_screens: [Show]
  divergence_from_blueprint: "Show é full-page detail (não drawer SaleSheet). Layout 2-col 8/4 espelha pattern Cockpit + sidebar FSM."
---

# Page Charter — /sells/{id}

> **Status:** wave1-draft. Migração MWART Wave 1 W1-A (2026-05-15).
> Reusa pattern Cockpit V2 ADR 0110 via ADR 0149 (screen-pattern reuse).

---

## Mission

Mostrar detalhe completo de uma venda — linhas, pagamentos, frete, atividades — em página full-page Inertia com pattern visual derivado de SaleSheet drawer (Index canon). Substitui `sale_pos.show.blade.php` legacy modal-grande.

---

## Goals — Features (faz)

- AppShellV2 + breadcrumb implicit via PageHeader pattern
- Header h1 24px "Venda #{invoice_no}" + data + location subtitulo
- 4 KPIs grandes (canon V2): Total / Pago / Falta / Status pgto
- Layout 2-col: 8/12 esquerda (cliente + linhas + pagamentos + frete + histórico) + 4/12 direita (FSM panel + atalhos)
- Detail prop deferred via `Inertia::defer()` (RUNBOOK-inertia-defer-pattern Tier 0)
- `<Deferred data="detail" fallback={<DetailSkeleton/>}>` wrap frontend
- Tabela linhas zebra-strip leve com tabular-nums em valores
- Cards seção `bg-card border-border rounded-lg p-5`
- Atalhos: `E` (edit), `P` (print), `Esc` (voltar /sells)
- Multi-tenant Tier 0: scope `business_id` no controller (ADR 0093)
- Permission gate: `sell.view` OR `direct_sell.access` OR `view_own_sell_only`
- Orçamento aberto (rascunho): faixa com o custo guardado no dia do orçamento ao lado do custo de hoje e as duas margens, e o custo por linha; avisa quando o custo de algum item se afastou mais de 5% (UC-VSHOW-08 · US-SELL-068 · UC-FLX-34). Só para quem tem `view_purchase_price` — sem a permissão, o custo não vai no JSON
- Seção Entrega na coluna esquerda, junto de Cliente/Veículo, quando o app das lojas gravou o protocolo (`app_entregas`): data, quem recebeu, volumes, itens e a assinatura ou o motivo de não ter. Vem no `detail` deferido, filtrada pelo business da venda (UC-VSHOW-22/23 · US-SELL-073 · UC-FLX-23)
- Orçamento (rascunho de cotação): faixa dizendo se o cliente abriu o link público, quando (primeira e última) e quantas vezes, ou "ainda não aberto" (UC-VSHOW-20/21 · US-SELL-070 · UC-FLX-04). Venda que não é orçamento não traz a faixa
- Item de venda importada do Delphi cujo produto não existe mais: aparece na tabela de itens só como texto, com o código e "produto não cadastrado", sem link. Vem no `detail` deferido (`itens_texto`), filtrado pelo business da venda (UC-VSHOW-28 · decisão [W] 2026-12-15, 2A)
- Baixas feitas no Financeiro numa lista própria, só leitura, abaixo dos pagamentos; as formas saem também no recibo de 80 mm (UC-VSHOW-34)
- Venda no crediário: parcelas, quem retirou, carnê e nota promissória para imprimir (`_components/VendaNoCrediario`, UC-VLOJ-133/137). Venda sem parcelas não mostra a seção

---

## Non-Goals — Features (NÃO faz)

- ❌ Edição inline (vai pra `/sells/{id}/edit`)
- ❌ Mudança de stage FSM direto (`current_stage_id` é trait-protected ADR 0143 — vai pelo `FsmActionPanel` futuro)
- ❌ Print inline (window.open `/sells/{id}/print` legacy)
- ❌ Drawer SaleSheet (reservado pro /sells Index)
- ❌ Bulk actions (não aplicável a 1 venda)
- ❌ Real-time updates

---

## UX Targets

- p95 first-paint (headline) < 800ms
- p95 detail render (deferred) < 1500ms
- 0 erros JS console
- Cabe em monitor 1280px sem scroll horizontal (Larissa)
- 4 KPIs grandes legíveis
- Tipografia canon: h1 24px font-semibold, label KPI 11px uppercase, valor KPI 36px (large)

---

## UX Anti-patterns

- ❌ Modal Bootstrap legacy
- ❌ DataTables jQuery
- ❌ Cor crua `bg-blue-500`
- ❌ `font-bold` em h1
- ❌ AppShell sem V2
- ❌ Tabs `border-b-2`
- ❌ 8 with() eager-load síncrono (defer obrigatório)

---

## Endpoints alimentadores

| Método | Rota | Retorna |
|---|---|---|
| GET | `/sells/{id}` (X-Inertia) | Inertia render Sells/Show (headline eager + detail deferred) |
| GET | `/sells/{id}` (sem X-Inertia) | Blade legacy `sale_pos.show` (fallback) |
| GET | `/sells/{id}/sheet-data` | drawer JSON (reuso futuro) |
| GET | `/sells/{id}/print` | Blade legacy print |

---

## Tests anti-regressão

- **[Show.casos.md](Show.casos.md)** — contrato de COMPORTAMENTO da tela (UC-VSHOW-01..07), defendido por [tests/Feature/Sells/SellsShowContratoTest.php](../../../../tests/Feature/Sells/SellsShowContratoTest.php) na lane [`sells-pest.yml`](../../../../.github/workflows/sells-pest.yml) (MySQL real, biz=1 vs biz=2)
- [tests/Feature/Sells/Wave1ShowBaselineTest.php](../../../../tests/Feature/Sells/Wave1ShowBaselineTest.php) — 8 **estruturais** (baseline F2 · `file_get_contents` + match de string)
- [tests/Feature/Sells/Wave1ShowInertiaTest.php](../../../../tests/Feature/Sells/Wave1ShowInertiaTest.php) — **estruturais**: casam string no `.tsx`/Controller. Provam que o código está ESCRITO, não que a resposta cumpre o contrato — o `.casos.md` acima é a perna que prova comportamento

---

## Cutover plan (parent agent executa)

- Smoke biz=1 ROTA LIVRE: `/sells/{id}` com X-Inertia header → confirma visual + dados
- Canary 7d antes de remover Blade legacy `resources/views/sale_pos/show.blade.php`
- Comunicação Larissa via WhatsApp pré-cutover (ROTA LIVRE 99% volume)
- Rollback: NÃO requer flag, basta NÃO mandar X-Inertia (Blade fallback default)

---

## Refs

- [ADR 0149](../../../../memory/decisions/0149-mwart-screen-pattern-reuse-cowork.md)
- [ADR 0143 FSM Pipeline](../../../../memory/decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md)
- [RUNBOOK-show.md](../../../../memory/requisitos/Sells/RUNBOOK-show.md)
- [show-visual-comparison.md](../../../../memory/requisitos/Sells/show-visual-comparison.md)
- Blueprint Cowork: `prototipo-ui/cowork/Wagner/vendas-page.jsx`
- Parent visual: `resources/js/Pages/Sells/Index.charter.md`

## UCs cobertos (PRECISA TER · rastreável · §10.4 [CC])

> **Contrato executável da tela vive em [Show.casos.md](Show.casos.md)** (UC-VSHOW-01..07, defendidos por `SellsShowContratoTest`): isolamento multi-tenant · gate das 3 permissões · `view_own_sell_only` · KPIs de dinheiro · defer do detalhe · GET é leitura pura · trilha visível ao operador.
>
> Abaixo, os UCs de **produto** (gestão pós-venda) amarrados a GUARD Pest `uc-<id>` via [`scripts/design/audit/uc-registry.json`](../../../../scripts/design/audit/uc-registry.json).
> ✅ presente+travado · 🟡 gap (acende no `protocol_freshness`). Show é `wave1-draft` — os UCs de gestão pós-venda ainda são gaps (registrados também no §Backlog do `casos.md`).

- 🟡 **UC-V04** — estado "Aguardando aprovação" visível + registro da aprovação do cliente. _(sem cobertura)_
- 🟡 **UC-V05** — campo de transportadora/rastreio, foto de entrega, confirmação de recebimento, tentativas frustradas. _(sem cobertura)_
- 🟡 **UC-V06** — seleção de tipo de NF, forma de pagamento c/ parcelas, integração fiscal, baixa de estoque/insumos. _(sem cobertura)_
- 🟡 **UC-V07** — histórico de pedidos no perfil, filtro por período/estado/tipo, repetir pedido, ticket médio/frequência. _(sem cobertura)_
