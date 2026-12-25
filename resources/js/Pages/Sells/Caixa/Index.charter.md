---
id: resources-js-pages-sells-caixa-index-charter
page: /vendas/caixa
component: resources/js/Pages/Sells/Caixa/Index.tsx
related_us: [US-SELL-063]
related_visual_comparison: memory/requisitos/Sells/Caixa-r1-visual-comparison.md
owner: wagner
status: draft
status_detail: rascunho
last_validated: "2026-05-25"
parent_module: Sells
related_adrs: [93, 94, 104, 107, 114, 143, 178, 192]
tier: B
charter_version: 1
related_prototype: prototipo-ui/cowork/Wagner/vendas-extras.jsx · função VendasCaixaPage (linhas 172-413)
related_runbook: memory/requisitos/Sells/RUNBOOK-caixa.md
canon_method: Cowork KB-9.75 + Integração Vendas × Oficina A1 (ADR 0192) — Onda 6 wave separada
---

# Page Charter — /vendas/caixa (v1 · Caixa do dia · Onda 6 coexiste)

> **Status:** rascunho · Wagner aprova depois pra virar `live`. Tela nova `/vendas/caixa` Inertia **coexiste** com `/cash-register/*` Blade legacy preservado (decisão Wagner 2026-05-25 ~15h — pattern Cliente Wave A-G drawer 760, rollback trivial). Entrega Onda 6 do método KB-9.75 A1 Integração Vendas × Oficina (ADR 0192).
>
> **Histórico:** v1 (este — Onda 6 Cowork canon · 2026-05-25).
>
> **Visual source:** Cowork `prototipo-ui/cowork/Wagner/vendas-extras.jsx` `VendasCaixaPage` (linhas 172-413; até 2026-11-04 este ponteiro dizia 123-354, faixa de uma versão anterior do arquivo). Visual comparison: [`Caixa-r1-visual-comparison.md`](../../../../../memory/requisitos/Sells/Caixa-r1-visual-comparison.md).

---

## Mission

Caixa do dia — resumo financeiro por forma de pagamento + **por origem** (Balcão / Oficina / Online · A1 KB-9.75) + ações de fechamento. Substitui leitura visual do modal legacy `cash_register.register_details.blade.php` com pattern Cowork canonical, abrindo e fechando o turno na própria tela; a contagem por cédula segue no modal legado.

---

## Goals — Features (faz · v1 Cowork canon)

- AppShellV2 sidebar dark (260px) + `.sells-cowork` wrapper escopa CSS verbatim do prototype + `.vc-page` Cowork canon (já em sells-cowork.css linha 4171+)
- Header com h1 "Caixa do dia" + subtitle "Conferência por forma de pagamento, sangrias e fechamento" + date picker (`vc-date`) + ghost "Imprimir Z" (abre `/cash-register/register-details` legacy em nova aba) + primary: "Fechar caixa" com caixa aberto (só com `close_cash_register`) → leva à Conferência física desta tela; "Abrir caixa" sem caixa aberto (só com `sell.create`) → leva ao campo do troco (UC-SCAIXA-25)
  - _Reconciliado 2026-09-23 (decisão [W]: "o caixa segue o código atual"). Antes: primary "Fechar caixa" sempre visível e "Imprimir Z" placeholder._
- 4 KPI hero cards (`os-kpis` Cowork canon):
  - Faturado no dia (BRL + count vendas)
  - Vendas em dinheiro (BRL · linha `cash` de `porFormaPagamento`)
  - Caixa (aberto/fechado · `#id` do registro aberto do usuário no business)
  - Origens hoje (quantidade de origens com venda no dia)
  - _Reconciliado 2026-09-23 (decisão [W]). Antes: Esperado em caixa · Conferido · Diferença — o código não tem; ficam para a Onda 6+1 (`[BACKLOG]` no casos.md)._
- Grid 4 cards `vc-grid` (2 colunas · card "Movimentos" full-row):
  1. **Por forma de pagamento** — table 4-col (Forma + icon + label · Compensação · Vendas · Total) + tfoot total bruto
  2. **Por origem** — Section `vc-card vc-card-source` (canon Cowork A1 KB-9.75):
     - Loop em `bySource` (filtrado `count > 0`): cada linha mostra dot color + label PT-BR + count vendas + soma final_total
     - Barra de progresso (`vc-src-bar`) com width = pct do faturamento do dia
     - Meta linha mostra "% do faturamento do dia"
     - Quando `g.id === 'oficina'` E há items com `os_ref`: até 3 links `↗ #OS-NNNN` clicáveis navegam para `/sells?open=<id>` → Sells/Index detecta o `?open` na montagem e abre o drawer SaleSheet
       - _Reconciliado 2026-09-23 (decisão [W]). Antes: disparava `CustomEvent('oimpresso:open-venda')`._
  3. Movimentos do caixa — turno aberto do usuário, somente leitura: troco inicial, totais por forma (vendas · despesas · devoluções) e lista de `cash_register_transactions` (prop deferida `turno`; totais de `CashRegisterUtil::getRegisterDetails`, o mesmo do Blade)
     - _Thread 07 venda-menu, 2026-10-05. Antes: placeholder Onda 6+1._
  4. Conferência física — esperado em dinheiro (expressão do modal Blade de fechamento, vinda do controller), campo "contado", diferença em reais com sinal (só exibida), comprovantes de cartão/cheques, observação obrigatória quando há diferença; "Fechar caixa com esta contagem" (só com `close_cash_register`) grava pelo `POST /cash-register/close-register` existente
     - _Thread 07 venda-menu PR 2, 2026-10-05. Antes: placeholder Onda 6+1._
- Backend endpoint REST canon: `GET /vendas/caixa` (Inertia render) + props pré-agregadas pelo controller (`SellController@inertiaCaixa` ou novo método)
- Multi-tenant Tier 0 ADR 0093 IRREVOGÁVEL: `business_id` em todo `where()` (global scope + explícito defesa em profundidade)
- Permission gate: `direct_sell.view` (paridade Sells/Index · UltimatePOS canonical)
- Date picker default = hoje (timezone biz session) · onChange refaz fetch

---

## Non-Goals — não faz nesta v1 (Onda 6)

- ~~❌ Lançar sangria/suprimento~~ — **emendado 2026-12-24 (US-FIN-099, [W] "Todos"):** existe na empresa que ligar `caixa_movimentos`; desligada, segue fora
- ❌ Histórico de caixas fechados — vai pra `/cash-register/close-register/{id}` legacy ou `/financeiro/caixa` (ADR 0183 PR D já entrega)
- ❌ Rota/endpoint novo de fechamento — a conferência física grava pelo `POST /cash-register/close-register` existente; a contagem por cédula segue no modal legado, pelo link "Prefiro contar por cédula" da conferência
- ❌ Impressão Z própria — por ora "Imprimir Z" reaproveita `/cash-register/register-details` legacy (Onda 6+2 substitui) · _reconciliado 2026-09-23 (decisão [W])_
- ❌ Substituir `/cash-register/*` Blade legacy — coexiste durante esta wave (rollback trivial)

---

## UX targets

- p95 < 1500ms primeiro render (TTI Inertia · backend pre-aggregated props · sem fetch extra no mount)
- Monitor 1280px sem scroll horizontal (`.vc-grid` 2-col + KPIs 4-col)
- Responsive 980px (CSS Cowork colapsa grid pra 1 coluna · já existe sells-cowork.css linha 4175)
- A11y: cor não é único canal (text + dot + bar) · `aria-label` em CTAs primary · keyboard nav default
- i18n: labels PT-BR via `SOURCE_META` server-side (mesmo padrão Sells/Index Ondas 3+4)

---

## Anti-hooks (proibido)

- ❌ Cor crua Tailwind dentro do TSX — usar `.sells-cowork .vc-page` + tokens `--vd-src-*` já escopados em sells-cowork.css (linha 7346+)
- ❌ Modal/Dialog dentro da Page — link OS navega para `/sells?open=<id>` (a venda abre na Sells/Index) · _reconciliado 2026-09-23 (decisão [W]); antes dizia "dispara CustomEvent"_
- ❌ Query SQL no frontend — `bySource`/`byPayment` vem agregado do controller (defesa Tier 0)
- ❌ Bypass global scope `business_id` — todo `where()` repete explicitamente (defesa em profundidade Tier 0)
- ❌ `direct_sell.create` necessário — só `direct_sell.view` (Caixa é leitura · fechamento real vai pro legacy gate `close_cash_register`)
- ❌ Mudar `/cash-register/*` legacy — coexistência preservada (rollback)

---

## Cross-references

- **ADR 0192** — Integração Vendas × Oficina A1 KB-9.75 (auto-faturar OS → Venda via JobSheetObserver · payload `source`/`source_label`/`os_ref` na linha)
- **ADR 0093** — Multi-tenant Tier 0 IRREVOGÁVEL (`business_id` global scope)
- **ADR 0094** — Constituição v2 (Charter > Spec · este charter v1 atende princípio 3)
- **ADR 0104** — MWART processo único (5 fases · esta tela passa F0-F4)
- **ADR 0107** — Visual comparison gate F3 (cumprido via `Caixa-r1-visual-comparison.md` 15 dimensões)
- **ADR 0114** — Cowork loop formalizado (related_prototype = âncora canônica; ver `scripts/design/ancora.mjs`)
- **ADR 0178** — Sells unified tabs (paridade arquitetura · Sells/Caixa irmã de Sells/Index)
- **Backend payload** `/sells-list-json` (commit `e98649989`) já retorna `source`/`source_label`/`os_ref` desde Onda 2
- **Listener** `oimpresso:open-venda` já registrado em Sells/Index Onda 4 (`e40289010` linha 928)
- **Decisão coexistência** Wagner 2026-05-25 ~15h: Sells/Caixa coexiste em `/vendas/caixa` · legacy `/cash-register/*` preservado pra rollback
