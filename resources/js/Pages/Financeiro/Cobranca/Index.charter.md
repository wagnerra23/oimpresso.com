---
page: /financeiro/cobranca
component: resources/js/Pages/Financeiro/Cobranca/Index.tsx
owner: wagner
status: live
last_validated: "2026-05-19"
parent_module: Financeiro
sister_module: PaymentGateway
related_adrs: [93, 94, 104, 114, 144, 170]
related_us: [US-PG-F3-COBRANCA]
related_prototype: prototipo-ui/cowork/Wagner/pg-cobranca-page.jsx
related_prototype_nota: '(Cowork "payment-gateway-ui" F1+F1.5, aprovado [W] 2026-05-19. Ponteiro corrigido em 2026-09-06: apontava prototipos/payment-gateway-ui/cobranca-page.jsx, que e a copia ANTIGA — 830 ln, sem localStorage dos filtros, sem AiResumoMes, sem CheatSheet, e fora do bundle ativo do design-sync. A copia do bundle tem 998 ln e e da qual a tela derivou: Index.tsx:74 usa o mesmo namespace literal de localStorage, :476 monta CheatSheet, :477 monta AiResumoMes. Ver memory/requisitos/Financeiro/cobranca-index-gap.md)'
related_decisions: COWORK_HANDOFF.paymentgateway-ui.md (F1 score 96/93/93)
tier: A
charter_version: 2
supersedes: /financeiro/boletos
---

# Page Charter — `/financeiro/cobranca`

> **Status:** F3 PaymentGateway UI Tela 1 — Cowork F1+F1.5 aprovado [W] 2026-05-19 score 96/100. Origem ADR 0144 (extração PaymentGateway). Persona: **Eliana [E]** (financeiro escritório) + **Larissa [Cliente Piloto]** (via Sells drawer chip → PR-3).

---

## Mission (1 frase)

Eliana acompanha **toda a cobrança gerada (boleto · pix · pix automático · cartão) em uma view única** com funil 5 etapas + 4 KPIs (3 fixos + 1 contextual) + tabela rica chip composto gateway+tipo + drawer detalhe por tipo + wizard nova cobrança + AI ✦ Resumir mês, pra responder em <30s "quem pagou hoje?", "quais vencem amanhã?", "tenho mandato PIX Automático ativo?".

---

## Goals — Features (faz)

- **Funil de cobrança 5 etapas** (Em aberto → Lembrete → Cobrança ativa → Vencidos há mais de 5 dias → Protesto) + chip lateral "mandato(s) cancelado(s)" quando aplicável
- **KPI cards**: Pago no mês (emerald) · Vencido (rose) · 1 contextual só quando há dado (PIX Aut. mandatos com filtro PIX Aut. / MRR SaaS com origem SaaS). O fallback "próx. janela remessa C6 · hoje 18:30" saiu em 2026-12-11: era fixo para toda empresa (UC-COB-16)
- **Tabs filtro status**: Todos / Em aberto / Pagas / Vencidas / Canceladas / Erro
- **Filtros linha 2**: chips Tipo (Todos/Boleto/PIX/PIX Aut./Cartão) + dropdown Gateway + dropdown Conta destino + chips Origem (Venda/Recorrente/SaaS Oimpresso)
- **Busca**: cliente · doc · nosso nº · origem — atalho `/`
- **Tabela densa** (text-[12.5px] tabular-nums): vencimento + relativo · Pagador + doc mascarado + origem · chip composto gateway+tipo · Conta destino · nosso nº · valor · status em `Badge` do DS com ponto de cor + rótulo · ações row hover
- **Drawer detalhe condicional por tipo** (520px): boleto (linha digitável + cód barras + "Baixar PDF / 2ª via" quando há PDF — UC-COB-12; no C6, também "Consultar" direto no banco — UC-COB-32 e 33) · "Enviar ao cliente" por WhatsApp ou e-mail em boleto/Pix em aberto com cliente (UC-COBENV-07..10) · PIX cob (QR gerado do Pix copia e cola + "Copiar Pix copia e cola"; sem código, sem QR — UC-COB-18) · PIX recv (mandato BCB) · Cartão (last4 + 3DS) · cobrança com erro mostra o próximo passo e o link para Gateways antes da mensagem do banco (UC-COB-18)
- **Cancelar** no detalhe, um botão só (2026-12-30, UC-COB-26 e 34): em aberto no banco ou cartão sem resposta, com motivo e a permissão `financeiro.cobranca.cancelar`; boleto por arquivo não
- **Ação da linha**: copia o código de pagamento com o nome do que copia ("Copiar linha digitável" / "Copiar Pix copia e cola"); sem código, sem botão. O nosso número não é copiado: não serve para pagar (UC-COB-18)
- **Sheet "Nova cobrança"** wizard 4 steps (Tipo → Pagador → Valores → Revisar) — POST `/financeiro/cobranca/emitir`. Só oferece o que o servidor emite: Cartão desligado com motivo (o POST recusa `card`). O Revisar diz em uma frase o que acontece ao confirmar, sem jargão (UC-COB-17)
- **Sheet "Remessa/Retorno"** — explica quem precisa (banco por arquivo/CNAB) e leva ao retorno de cada conta por arquivo (`/settings/payment-gateways/{id}/cnab-retorno`) e a Gateways. Nenhum arquivo ou número inventado (UC-COB-16)
- **AI panel ✦ "Resumir mês"** — narrativa MRR + inadimplência + distribuição gateway + insights
- **Cheat sheet** overlay `?` — atalhos teclado documentados
- **KB-9.75 atalhos teclado**: `/` foco busca · `J/K/↓↑` nav rows · `Enter` abre drawer · `Esc` fecha overlays · `?` cheat
- **Persistência localStorage**: namespace `oimpresso.financeiro.cobranca.*` (tab, tipo, gateway, account, origem)
- **Boletos pagos que não baixaram título** (US-FIN-089, v2 2026-12-09): aviso entre o funil e os KPIs com quantidade e total dos boletos pagos que não baixaram título (título já quitado, cancelado ou inexistente, empresa sem conta bancária, ou cobrança que já estava cancelada — UC-COB-22); expande para a lista com data, cliente, título (link para conferir na Visão Unificada), motivo e valor. Título do aviso vale para os 5 motivos: "N boletos pagos que não baixaram nenhum título". Só aparece com pendência; só leitura (UC-COB-08)
- **Responsiva** (decisão [W] 2026-12-09, meta de nota "premium" ≥ 97,5): abaixo de 768px a lista de cobranças e a lista do aviso viram cartões (a mesma `<tr>`, colunas reordenadas por CSS; conta destino, nosso nº e ação da linha saem do cartão e ficam no detalhe), KPIs em 2 colunas, funil em 2 colunas, busca na largura toda e ações secundárias do cabeçalho só com ícone e nome acessível. O detalhe e as folhas laterais ocupam a largura toda no celular. Substitui o Non-Goal "Mobile responsive — desktop only", que saiu nesta data
- **Multi-tenant Tier 0** ([ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)): `Cobranca` global scope via `HasBusinessScope`

---

## Non-Goals — Features (NÃO faz)

> Anti-alucinação. Cada item vira Pest GUARD.

- ❌ Mutação no GET (read-only) — emitir cobrança vai pra rota dedicada POST
- ❌ Pagination clicável (limit 100 atual; cursor pagination em backlog se exceder 1k/biz)
- ❌ Export CSV/PDF (botão Exportar UI; backend em backlog Onda 5)
- ❌ Auto-refresh real-time via Centrifugo (F2; depende webhook Inter LIVE)
- ❌ Edição inline da cobrança (drawer leva pra rota dedicada de edit)
- ❌ Histórico de comentários inline por linha — backlog (P2)
- ❌ Sort clicável colunas — backlog (P2)
- ❌ Estorno real botão (UI só; depende driver `refund()` Onda 4 mergeada parcial)
- ❌ Funil "Protesto" job real — derivação UI-only (Onda 5)

---

## UX Targets

- p95 first-paint < 500ms (com `Inertia::defer` em `cobrancas`, `kpis`, `funil`)
- Cabe em monitor 1280px sem scroll horizontal (Persona Eliana) e em 375px sem rolagem lateral da tela (só a faixa de abas rola por dentro)
- Componentes do Design System: `Button`, `Badge` (status com ponto), `KpiCard` e `EmptyState` compartilhados; os átomos locais que os reimplementavam saíram em 2026-12-09
- Estado vazio diz o que fazer: "Nenhuma cobrança ainda" (primeiro uso), "Nenhuma cobrança com esses filtros" com **Limpar filtros**, e "Nenhuma cobrança neste gateway" com **Configurar gateway**
- Linha da lista abre o detalhe pelo teclado (Tab + Enter/Espaço), além do clique e do J/K
- 0 erros JS console
- Tabular nums em TODOS valores monetários
- Drawer abre em <100ms (lazy via `useState`)
- Cores semânticas por token do DS (`success` · `destructive` · `warning` · `info` · `primary` · `muted`), claro e escuro. Fora do token, de propósito: a sigla do banco (cor da marca) e o fundo branco do QR do Pix
- WCAG 2.1 AA: ESC fecha drawer/sheet/cheat, focus trap, scroll lock, aria-labels

---

## UX Anti-patterns

- ❌ Status só por cor (canon desde 2026-12-09 = `Badge` do DS com ponto + rótulo + cor semântica; antes era ícone lucide, trocado no redesenho pelo DS)
- ❌ Chip gateway só texto (canon = quadrado colorido sigla + chip tipo)
- ❌ Botão "Emitir cobrança" sem wizard (T-AP-13 mutação NO-OP)
- ❌ Drawer modal centralizado (canon = lateral 520px com slide animation)
- ❌ Atalhos teclado ausentes (canon KB-9.75 = J/K/Esc/?/Enter/`/`)
- ❌ Filtros estourando 1280px (canon desde 2026-12-09 = filtros cabem em 1 linha a 1280 abaixo das abas, Tipo e Origem em `Segmented` do DS; quebram em linhas abaixo de 1280, cada rótulo junto das opções dele)

---

## Automation Hooks

- `CobrancaController::index(Request, CobrancaQuery): Response`
  - lê `session('user.business_id')` + filtros querystring
  - `Inertia::defer(fn () => $query->buildShape($bizId, $filters))` em `cobrancas`/`kpis`/`funil`
  - retorna `Inertia::render('Financeiro/Cobranca/Index', $shape)`
- Multi-tenant: `HasBusinessScope` trait em `Cobranca` + `PaymentGatewayCredential`
- Permission canon: `financeiro.dashboard.view` (granularidade `paymentgateway.cobranca.view` em backlog F2)

---

## Automation Anti-hooks

> O que essa tela NUNCA dispara. Vira Pest GUARD.

- ❌ Não dispara emails ao abrir
- ❌ Não dispara WhatsApp / SMS
- ❌ Não escreve no banco no render (read-only — emissão via POST dedicado)
- ❌ Não chama Service externo (Inter/Asaas/C6 API) no render
- ❌ Não acessa `Cobranca` de outro `business_id` (Tier 0 ADR 0093)
- ❌ Não loga PII em plain text (payer_* via `LogsActivity` configurado no Model)
- ❌ Não gera PDF do boleto no render (lazy — rota dedicada)

---

## Métricas vivas (Pest GUARDs)

```php
it('renderiza Inertia component Financeiro/Cobranca/Index')
it('expõe Props no shape esperado (cobrancas, kpis, funil, contas, gateways, filtros)')
it('expõe 4 KPIs (pago_mes, vencido, aberto, contextual)')
it('expõe funil 5 etapas (aberto, lembrete, cobranca_ativa, vencido_5d, protesto)')
it('filtra por status/tipo/gateway/account/origem via querystring')
it('Tier 0 IRREVOGÁVEL: Cobranca respeita business_id global scope')
it('redirect 301 /financeiro/boletos → /financeiro/cobranca')
it('não dispara mutação em GET /cobranca (read-only puro)')
```

---

## Comparáveis canônicos

- **Stripe Dashboard "Payments"** — densidade tabular + chip composto + drawer
- **Asaas Painel "Cobranças"** — funil + tipo+gateway chip + AI hint
- **Inter Empresas "Cobranças"** — KPIs no topo + linha clicável
- **Excluir:** Conta Azul Cobranças (UI 2020, sem chip composto)

---

## Refs

- [RUNBOOK Cobrança](../../../../../memory/requisitos/Financeiro/RUNBOOK-cobranca.md)
- Cowork F1 components
- Cowork F1.5 critique
- [Handoff F2 Cowork](../../../../../COWORK_HANDOFF.paymentgateway-ui.md)
- [ADR 0144 — PaymentGateway extração](../../../../../memory/decisions/0170-paymentgateway-extracao-camada-cobranca.md)
- [ADR 0170 — PaymentGateway module](../../../../../memory/decisions/0170-paymentgateway-extracao-camada-cobranca.md)
- [LICOES F3 Financeiro rejeitado](../../../../../memory/reference/prototipo-ui/LICOES_F3_FINANCEIRO_REJEITADO.md)
- Charter irmão histórico — /financeiro/boletos (superseded)

---

## Histórico

| Data | Autor | Mudança |
|---|---|---|
| 2026-05-19 | Wagner [W] + Claude Code [CL] | F3 PaymentGateway UI Tela 1 entregue — substitui /financeiro/boletos. Escopo expandido pix+card+pix_recv+subscription_license. Cowork F1.5 score 96/100. Bundle CSS canon `cowork-payment-gateway-bundle.css` aplicado inteiro (regra Wagner 2026-05-18). |
| 2026-12-11 | Claude Code [CC] | Auditoria de usabilidade: Remessa/Retorno honesta, KPI de janela fixo removido, QR do Pix real, Cartão desligado com motivo, Revisar sem jargão, ação de copiar renomeada, erro com próximo passo (UC-COB-16..18). |
| 2026-12-30 | [E+C] | C6 no detalhe: 2ª via, consultar e cancelar no banco; conta destino certa na lista (UC-COB-32..36). |
| 2026-12-24 | [W+C] | Faixa com o passo de hoje na troca de arquivos com o Inter e atalho direto para a tela guiada (UC-COB-24). |
