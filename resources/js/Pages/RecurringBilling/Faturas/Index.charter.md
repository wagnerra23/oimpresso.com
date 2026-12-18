---
page: /recurring-billing/faturas
component: resources/js/Pages/RecurringBilling/Faturas/Index.tsx
owner: wagner
status: live
last_validated: "2026-05-17"
parent_module: RecurringBilling
related_us: [US-RB-042, US-RECURRINGBILLING-003]
related_adrs: [93, 94, 101, 104, 107, 114, 143]
tier: A
charter_version: 1
runbook: memory/requisitos/RecurringBilling/RUNBOOK-recurring-billing-index.md
visual_source: prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx  # 2026-09-09 [C]: ⚠️ RASTRO, NÃO DESIGN APROVADO. A aba "faturas" deste arquivo é um `<Placeholder>` de 3 elementos (h2 + p + botão voltar; def. :332-338, uso :370) — não desenha esta tela. E o arquivo é porte REVERSO: `:2` declara "Reescreve a RecurringBilling do git na linguagem do DS" e o próprio texto do placeholder diz "Espelha /recurring-billing/faturas do git" — promover ancoraria a tela nela mesma (§5 2026-06-05 e 2026-08-28). Mantido porque a aba existe na sub-nav do hub e o campo é o rastro disso; medido 2026-09-09, remover derrubaria a catraca `design-coverage` (a métrica `declared` só sobe), então trocar por "sem fonte" é decisão [W]. Ausência de outra fonte medida em 2026-09-09 pelas 3 pernas: repo inteiro, projeto Cowork por ID e ledger do espelho (compare 2026-09-08 = sync). Ver memory/requisitos/_DesignSystem/INVENTARIO-ANCORAS-2026-09-09.md §4.5.
canon_method: Cowork KB-9.75 — Onda 7
sidebar_group: fin (FINANCEIRO)
---

# Page Charter — /recurring-billing/faturas (Faturas · cobrança recorrente · v1 Cowork Onda 7)

> **Status:** live · Onda 7 v9,75 do plano [Index-visual-comparison.md](../../../../../memory/requisitos/RecurringBilling/Index-visual-comparison.md) linha 113.
>
> **Origem visual:** mesma família visual Cowork da Page principal (4 KPIs + filter bar + tabela), mas com semântica diferente — Faturas individuais (rb_invoices) em vez de Subscriptions.

---

## Mission

Listar **faturas individuais** (`rb_invoices`) com filtros por status (open/paid/overdue/canceled/refunded) · gateway (inter/c6/asaas) · período (mês atual / próximo mês / atrasados) · busca por cliente ou número do documento — drawer/dialog confirm pra cancelar invoice em status `open` ou `overdue`. Reusa endpoint legacy `POST /financeiro/rb-invoices/{invoice}/cancelar` (US-RB-042).

---

## Goals — Features (faz · v1)

- AppShellV2 layout + Header `Faturas · cobrança recorrente` + breadcrumb implícito
- Sem CTA no cabeçalho: o protótipo (vista `rb-faturas`) não tem. O antigo "Nova fatura · em breve" desabilitado saiu em 2026-11-23 (botão que não faz nada é promessa vazia).
- 4 KPI cards: **Pago este mês** (hero verde) · **Pendente** (zinc) · **Atrasado** (rose) · **Total de faturas** (zinc)
- Filter bar numa linha (forma do protótipo, 2026-11-23):
  - Status em chips com borda (Todas / Pagas / Pendentes / Atrasadas / Reembolsadas / Canceladas). Só os status que `rb_invoices.status` tem: o protótipo mostra também Parciais, Estornadas e Chargeback, que o modelo não tem — ficam fora até existirem no backend
  - Gateway dropdown (Todos gateways / Banco Inter / C6 Bank / Asaas) na mesma linha
  - Período dropdown (Qualquer / Mês atual / Próximo mês / Apenas atrasadas)
- Cabeçalho da lista: busca (cliente OR número documento, atalho `/`) + contagem "N / total"
- Tabela:
  - Número documento (mono)
  - Cliente nome (truncate · CNPJ secundário)
  - Plano (subscription.plan.name · null se avulsa)
  - Valor (BRL · tabular-nums)
  - Vencimento (data BR · label "há Nd" / "em Nd" / "hoje")
  - Status em pílula com borda de 1px, por token do DS (Pendente=marca · Paga=success · Atrasada=destructive · Cancelada=muted riscada · Reembolsada=muted)
  - Gateway como etiqueta neutra de texto (Banco Inter / C6 Bank / Asaas), sem cor por banco
  - Ações: botão "Cancelar" (só se `is_cancelavel` true · abre dialog confirm)
  - Ações de boleto (US-RECURRINGBILLING-003, chave `recurringbilling.boleto_da_fatura`, desligada por padrão): "Gerar boleto" na fatura em aberto/atrasada sem boleto; com boleto pagável, "Imprimir boleto" (abre o PDF em nova aba) e "Copiar linha" (linha digitável). O envio ao cliente não é desta tela: é o da emissão (US-RB-060)
- Inertia::defer em `kpis` + `invoices` (props caras — agregação + paginate eager)
- Multi-tenant Tier 0: `HasBusinessScope` automático em Invoice + Repository scopa explícito + Pest cross-tenant biz=1 vs biz=99
- Permission gate Spatie pra cancel: `recurringbilling.invoices.cancel` (InvoiceController.php:122; o nome antigo `recurringbilling.invoice.cancel` não era declarado em lugar nenhum)
- Tailwind 4 puro (sem `.rec-*` CSS escopado)

---

## Non-Goals — Features (NÃO faz neste PR)

- ❌ Criar fatura avulsa via UI — nem como botão desabilitado (o protótipo não tem o CTA)
- ❌ Drawer detalhe completo da fatura (ChargeAttempts timeline · DanfeBoletoLink · ReceiptDownload — fica em Onda 9)
- ❌ Bulk cancel (selecionar N linhas)
- ❌ Reenviar boleto/PIX manual
- ❌ Export CSV/Excel
- ❌ Filtro avançado por intervalo de data customizado
- ❌ Refund manual (US-RB-051 separado)
- ❌ Reabrir fatura cancelada (regra de negócio + audit complexa)

---

## UX Targets

- p95 first-paint < 1500ms (KPIs + 50 linhas paginadas com Inertia::defer)
- 0 erros JS console em smoke biz=1 (monitor 1280px ROTA LIVRE canon)
- Cabe em monitor 1280px sem scroll horizontal
- Dialog cancel abre em < 100ms (já client-side)
- Cores semânticas consistentes com Index.tsx (mesma família Cowork)

---

## UX Anti-patterns

- ❌ Cor crua Tailwind sem semântica clara
- ❌ Modal pesado pra cancel (canon = AlertDialog confirm minimal com motivo opcional)
- ❌ `font-bold` em h1 (canon = `font-weight: 700` já implícito)
- ❌ Inflar Page com lógica de cancelamento — canon: dispara `router.post(route('rb-invoices.cancel'))` e Service backend trata gateway

---

## Endpoints alimentadores

| Método | Rota | Retorna |
|---|---|---|
| GET | `/recurring-billing/faturas` (X-Inertia) | Inertia render `RecurringBilling/Faturas/Index` props `{filters, kpis (defer), invoices (defer)}` |
| POST | `/financeiro/rb-invoices/{invoice}/cancelar` | JSON `{ok, gateway_call, skipped?}` — existente desde US-RB-042 |
| POST | `/financeiro/rb-invoices/{invoice}/boleto` | JSON `{ok, mensagem, emitido, boleto: {pdf_url, linha_digitavel}}` — US-RECURRINGBILLING-003; devolve o boleto existente sem chamar o banco |

---

## Tests anti-regressão

- [Modules/RecurringBilling/Tests/Feature/Wave7FaturasIndexTest.php](../../../../../Modules/RecurringBilling/Tests/Feature/Wave7FaturasIndexTest.php) — 5 cenários mínimos:
  1. `/recurring-billing/faturas` retorna Inertia render correto biz=1 autenticado
  2. Filtros aplicam (status=paid, gateway=inter, periodo=atrasados, busca=cliente)
  3. Cross-tenant isolation: invoice biz=1 NÃO aparece quando user biz=99
  4. Paginated meta correto (current_page/last_page/per_page/total)
  5. KPIs agregam corretamente (pago_mes, pendente, atrasado, total_faturas)

---

## Refs

- [Index-visual-comparison.md](../../../../../memory/requisitos/RecurringBilling/Index-visual-comparison.md) — plano canônico das ondas
- [BRIEFING.md](../../../../../memory/requisitos/RecurringBilling/BRIEFING.md) — estado consolidado
- [ADR 0093 Multi-tenant Tier 0](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
- [ADR 0358 Doutrina de teste — tenant biz=98](../../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
- [ADR 0104 MWART](../../../../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md)
- [ADR 0114 Prototipo-ui Cowork loop](../../../../../memory/decisions/0114-prototipo-ui-cowork-loop-formalizado.md)
- Charter da Page principal: [../Index.charter.md](../Index.charter.md)
- Skill [inertia-defer-default](../../../../../.claude/skills/inertia-defer-default/SKILL.md)
