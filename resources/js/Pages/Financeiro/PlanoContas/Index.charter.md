---
id: resources-js-pages-financeiro-plano-contas-index-charter
page: /financeiro/plano-contas
component: resources/js/Pages/Financeiro/PlanoContas/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/financeiro-telas-extras.jsx
related_prototype_nota: '(TelaPContas) — decisão [W] 2026-09-23 (RUNBOOK-paridade-ondas §4.3): segue o protótipo SÓ NA FORMA; mantém KPIs, abas por tipo e as colunas Natureza/Aceita lanç./Protegido. Antes: n/a (herda PT-01 Lista).'
related_visual_comparison: memory/requisitos/Financeiro/planocontas-visual-comparison.md
owner: wagner
status: draft
last_validated: "2026-07-11"
parent_module: Financeiro
related_adrs: [114, 101, 93]
related_us: [US-FIN-070]
tier: B
charter_version: 1
---

# Page Charter — /financeiro/plano-contas (DRAFT)

> **Status:** draft criado em 2026-07-11 no lote de cobertura de charters. Wagner aprova **Non-Goals + Anti-hooks** ANTES de virar `status: live`.
>
> Backend: `Modules/Financeiro/Http/Controllers/PlanoContaController@index` (rota `financeiro.plano-contas.index`, grupo `web/auth/language/timezone/AdminSidebarMenu`). Lista hierárquica do plano contábil BR (Receita Federal/DCASP). Persona: Eliana [E].

---

## Mission
Visão da estrutura contábil BR (plano de contas hierárquico, ~47 entries seedadas por business) pra a operação financeira classificar lançamentos corretamente. Tabela indentada por nível (código → conta → tipo → natureza), com filtro por tipo e busca. É tela de CONSULTA de cadastro contábil — não movimenta valor.

---

## Goals — Features (faz)
- Lista contas do plano em tabela (`<table>`) ordenadas por código, indentadas por `nivel`.
- Mostra código (mono), nome, tipo (badge colorido por natureza), natureza débito/crédito, se aceita lançamento e se é protegida (cadeado).
- KPI strip `FinStatStrip`: total de contas + contagem por tipo (receita/despesa/ativo/passivo+patrim.).
- Filtro por tipo (radiogroup client-side) + busca por código/nome (`useMemo` client-side).
- Empty state em linguagem simples quando o business ainda não tem plano: orienta falar com o suporte (sem comando técnico — 2026-12-11).
- **Lanç. mês** e **Saldo mês** por conta (FIN-6b, decisão [W] 2026-09-23 — colunas do protótipo `TelaPContas`): LEITURA do movimento do mês corrente por competência, sem cancelados; saldo com sinal (receber +, pagar −); conta pai soma tudo abaixo dela. Prop deferida `movimento` (`DreService::movimentoMesPorConta`). Provas: `UC-FPC-05..07`.
- Header canon `<PageHeader>` v3.8 + `FinanceiroAbas` (barra de abas em linha própria abaixo do título, via `below` do PageHeader; envolve o `FinanceiroSubNav`) + primary "Novo título" → `/financeiro/unificado/novo` (FIN-6, 2026-09-23: igual ao protótipo e às outras telas do Financeiro; o primário anterior, "Nova conta", apontava para `/financeiro/plano-contas/create`, rota que não existe — 404 medido em prod).

---

## Non-Goals — Features (NÃO faz)
- ❌ NÃO altera cálculo de valor, saldo ou estoque — é cadastro/estrutura contábil, sem efeito financeiro.
  - _Nota 2026-09-23 (FIN-6b):_ **exibir** o movimento do mês (Lanç. mês / Saldo mês) é leitura e não contradiz isto — nenhum valor é gravado, recalculado ou alterado a partir desta tela. A soma exibida usa a mesma base do DRE e foi provada por dois caminhos (regra mestre de valor).
- ❌ NÃO cria/edita/exclui conta nesta Page (index é read-only; o Controller só tem `index`). O primário "Novo título" cria um **título** no Unificado (`/financeiro/unificado/novo`), não uma conta do plano — a tela segue read-only para o plano de contas.
  - Única exceção (2026-10-21, US-FIN-070 · UC-PCCH-08): a coluna **Custeio** grava a classe de custo (fixa/variável/fora) de conta de despesa ou custo, via `PATCH /financeiro/plano-contas/{id}/classe-custo`, para quem tem `financeiro.relatorios.view`. Código, nome, tipo, hierarquia e exclusão continuam fora desta tela.
- ❌ NÃO lança nem baixa títulos.
- ❌ NÃO cruza dados entre businesses — query filtra por `business_id` (session `user.business_id`), plano é seedado por tenant; nunca cross-tenant.

---

## UX targets
- p95 < 1500ms (admin) / < 800ms (produção) ; cabe em 1280px (ROTA LIVRE) ; AppShellV2 ; densidade alta (persona Eliana).

---

## Automation hooks (faz)
- Filtro/busca 100% client-side (`useMemo`) — sem round-trip ao servidor.

---

## Anti-hooks (NÃO faz automaticamente)
- ❌ NÃO seeda o plano automaticamente — o empty state orienta o dono a pedir ao suporte (o seed é feito pelo time via `financeiro:install`). Nunca mostrar comando de terminal ao usuário.
- ❌ NÃO edita contas protegidas (cadeado é sinalização; edição não ocorre nesta tela).
- ❌ NÃO dispara job/notificação.

---

## Pendências antes de `status: live`
- [ ] Wagner aprova Non-Goals + Anti-hooks
- [ ] Smoke visual 1280/1440 (screenshot)
- [ ] Confirmar existência/escopo da rota `/financeiro/plano-contas/create` (primary aponta pra ela; não achei no Controller lido)
