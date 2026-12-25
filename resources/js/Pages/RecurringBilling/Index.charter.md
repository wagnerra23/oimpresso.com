---
id: resources-js-pages-recurring-billing-index-charter
page: /recurring-billing
component: resources/js/Pages/RecurringBilling/Index.tsx
bundle_source: cobranca-recorrente-page.jsx
owner: wagner
status: live
last_validated: "2026-06-07"
parent_module: RecurringBilling
related_us: [US-RB-002, US-RB-011]
related_adrs: [110, 107, 109, 104, 93, 114, 101, 94, 143]
tier: A
charter_version: 1
visual_source: prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx
related_prototype: prototipo-ui/cowork/Wagner/cobranca-recorrente-page.jsx
canon_method: Cowork KB-9.75
sidebar_group: fin (FINANCEIRO)
related_visual_comparison: memory/requisitos/RecurringBilling/Index-visual-comparison.md
---

# Page Charter — /recurring-billing (Cobrança Recorrente · v1 Cowork)

> **Status:** live · primeiro PR de UI Inertia (Ondas 3+4+5 do plano [Index-visual-comparison.md](../../../../memory/requisitos/RecurringBilling/Index-visual-comparison.md)).
>
> **Origem visual:** prototipo Cowork canônico `recurring-page.jsx` (1.637 linhas IIFE) + `recurring-data.jsx` (18 subs · 5 planos) — REFINO #1 (3-col base) implementado neste PR. Refinos #2/#3/#4 (Modo apresentação · Tour · Troubleshooters · Print · CmdPalette IA) ficam pra PRs futuros.

---

## Mission

Listar assinaturas recorrentes (plano + cliente + próxima cobrança + status pagamento) com filtros por status/vencimento/plano, drawer lateral mostrando detalhe completo (KV grid + bloco fiscal + ações stub + timeline) — substitui Blade legacy "Hello World" preservando rota legacy `/recurringbilling` redirecionada na Onda 10.

---

## Goals — Features (faz · v1 Cowork)

- AppShellV2 sidebar + `.rec-cowork` wrapper escopa CSS verbatim do prototipo
- **Pix Automático** (US-RB-020 · [W] 2026-10-26): bloco no drawer, depois do fiscal, só com `RB_COBRAR_PIX_AUTOMATICO` ligada. Sem mandato → "Pedir autorização" (`POST /recurring-billing/{id}/pix-automatico`); `CRIADA` → QR + Pix copia e cola para o cliente aprovar no app do banco; `APROVADA` → texto de que as faturas são cobradas de 10 a 2 dias antes; recusada/expirada/cancelada → "Pedir nova autorização". Forma: `PixAutoCard` do protótipo `cobranca-recorrente-page.jsx`. QR preto no branco nos dois temas (leitura pelo app do banco).
- **Cartão recorrente** (US-RB-011 · b5 [W] 2026-11-19 "Entra"): bloco no drawer, depois do Pix Automático, só em assinatura no cartão e só com `RB_SALVAR_CARTAO` ligada. Flag desligada → a prop `cartao_recorrente` vem `null` e o bloco **não aparece** (mesma regra do Pix Automático). Com cartão salvo → "`<bandeira>` final `<últimos 4>`"; sem → texto de que o cartão fica salvo no 1º pagamento no cartão. Nunca o token. Forma: `CartaoRecorrenteCard` do protótipo; a lista de tentativas fica para quando a régua de cartão (US-RB-013) existir.
- **Histórico de faturas** (UC-RBSUB-17 · 2026-12-19): o detalhe mostra os últimos 12 meses pelo vencimento com o que existe em `rb_invoices` (paga · vencida · em aberto · sem fatura), vindo no payload de `subscriptions` (deferido, uma consulta para a página, sem valor). Era estimativa no front.
- Header `Cobrança recorrente` + subtitle mono `N ATIVAS · M EM TESTE · POR MÊS R$ X · CANCELAMENTO Y%` + CTA `+ Nova assinatura`. Abaixo do título, a faixa de navegação das 4 vistas (Assinaturas · Planos · Faturas · Configurações), sem contador, derivada dos `ghosts` do sidebar (`_components/RecurringBillingSubNav.tsx`) — forma do protótipo `ph-nav` desde 2026-11-23; antes eram abas com contador à direita do título
- 4 KPI cards (forma do `KpiStrip` do protótipo): Receita por mês (hero invertido, com ativas e ticket médio; sem sparkline, porque não há histórico mensal e a antiga era inventada) · Saídas neste mês · Próxima cobrança (a próxima data com fatura, e o que sai nela) · Retentando ou falhou (as duas situações somadas). Linha da lista = dois botões (estrela com `aria-pressed` + "Abrir assinatura de X" com `aria-expanded`), como o `SubRow` do protótipo — UC-RBSUB-15 (2026-12-19)
- Filtro em linha, acima da lista (2026-12-10 [W]: "em linha, igual ao financeiro"; antes era a coluna de 220px à esquerda), na anatomia do Financeiro Unificado:
  - Linha 1: "Próxima cobrança" segmentado (Qualquer/Hoje/Amanhã/Esta semana/Próx. 30 dias/Personalizado; Personalizado revela De/até na linha) + à direita "N de T · por mês, no filtro R$ X"
  - Linha 2: chips de situação multi-select com contagem (Em dia/Retentando/Falharam/Pausadas/Canceladas; nenhum marcado = todas; contagem de `kpis.status_counts`) · Favoritos (toggle) · Plano (select "Todos os planos", filtra `plan_id`) · busca `/` à direita
  - Query: `status=<csv>&plan_id=<id>&when=&q=&from=&to=`; Retentando × Falharam separados na consulta pela mesma regra do rótulo (UC-RBSUB-10)
- 2-col body sub-tab Assinaturas:
  - Coluna 1 lista (flex 1): linha com Avatar hueFor + nome + plano + RecStatusBadge + método ícone + valor
  - Coluna 2 drawer (~340px): header + card próxima cobrança destacado + KV grid (Plano/Ciclo/Desde/Pagas/Falhas/LTV/Contato/OS) + nota pinada + FiscalBlock (NFe/NFS-e + canais envio + Reenviar stub) + ações stub (Editar plano / Pausar) + timeline append-only
- Mapeamento status Cowork = derivado:
  - `em_dia` ← DB `status IN (active, trialing)` + zero overdue invoices
  - `retentando` ← DB `status=past_due` + last_charge_attempts < 3
  - `falhou` ← DB `status=past_due` + last_charge_attempts >= 3
  - `pausada` ← DB `status=paused`
  - `cancelada` ← DB `status=canceled`
- Mapeamento ciclo `monthly/quarterly/semiannual/yearly` → label PT `mensal/trimestral/semestral/anual`
- Search server-side: nome cliente, CNPJ, OS (cruzando Subscription.contact_phone_cached + Contact.tax_number + jobsheet legacy soft link)
- `Inertia::defer()` em props caras (subscriptions paginadas + plans + cached KPIs aggregate) — partial reload `only:[subscriptions]` ao mudar filtro
- Multi-tenant Tier 0: `HasBusinessScope` automático em Subscription/Plan/Invoice + Repository scopa explícito + Pest cross-tenant biz=1 vs biz=99
- Permission gate Spatie: `recurringbilling.access` OR `superadmin`
- Sidebar AppShellV2 entry: `Modules/RecurringBilling/Http/Controllers/DataController@modifyAdminMenu` injeta item label `Cobrança Recorrente` order=86 (entre Financeiro=85 e PontoWr2=88), agrupado visualmente em SIDEBAR_GROUPS['fin'] no frontend
- Routes nomeadas: `recurring-billing.index` (GET `/recurring-billing`); o legacy `/recurringbilling` redireciona com 301 (cutover da Onda 10 feito — `Route::redirect` em `Modules/RecurringBilling/Routes/web.php`)
- **Onda 21 v9,75 — Nova assinatura ativa:** CTA header + primary sidebar (`?new=1`) + atalho `N` abrem drawer lateral 760px de criação (Sheet DS — busca de cliente debounced via `recurring-billing.contacts.search` Tier 0 + seletor de plano que pré-preenche valor/ciclo + valor/ciclo/data/gateway/forma/descrição) → POST `recurring-billing.store`. Substitui o stub "(em breve)" e conserta o primary do sidebar (que apontava pra `/recurring-billing/create` 404). Form usa componentes DS (Sheet/Input/Select/Textarea/Label/FieldError) — ui:lint R1 + eslint ds/* limpos.
- **Nota fiscal na assinatura** (pedido [E] 2026-12-18 · UC-RBSUB-13): os drawers Nova assinatura e Editar cobrança têm o bloco "Nota fiscal" (`_components/NotaFiscalBloco.tsx`): Herdar do plano · NFS-e · NF-e · Sem nota; código do serviço LC 116 obrigatório na NFS-e; descrição com `{mes}` `{ano}` `{cliente}` e prévia. Grava `rb_subscriptions.metadata.nota` (contrato em `Modules/RecurringBilling/Services/NotaDaAssinatura.php`); herdar tira a chave. O bloco fiscal do drawer de detalhe mostra o tipo efetivo e de onde veio (assinatura ou plano). A tela só grava e mostra; emitir é de outro lugar. Forma: seção "Nota fiscal" da `NovaAssinatura` no protótipo, a mesma "Emissão fiscal" do formulário do plano.

---

## Non-Goals — Features (NÃO faz neste PR)

- ~~❌ Tabs Planos / Faturas / Configurações funcionais (placeholder "em construção" — Ondas 6/7/8)~~ — superado: as 3 têm Page própria e a navegação é a faixa de abas do protótipo (2026-11-23)
- ❌ CmdPalette ⌘K com Jana IA (Onda 9)
- ❌ Modo apresentação fullscreen (REFINO #4)
- ❌ Tour onboarding 4 passos (REFINO #4)
- ❌ Troubleshooters árvore de decisão (REFINO #3)
- ❌ Print extrato `window.print()` styled (REFINO #4)
- ❌ Notes CRUD persistente + Favorites toggle persistente (Onda 9)
- ❌ Reenviar NFe wire real (endpoint existe `POST /nfe/emissoes/{id}/reenviar-email` — Onda 9 conecta)
- ❌ Ações executáveis (Retentar / Pausar / Editar plano / Suspender / Enviar dunning) — botões renderizam, click é no-op com toast "em breve"
- ❌ Atalhos J/K/B/⌘K/P/R/E (esqueleto KeyHandler instalado mas no-op no v1)
- ❌ Cancelar contrato (US-RB-005 — separado em PR próprio)
- ❌ Real-time updates Centrifugo
- ~~❌ Migrar Blade `view('recurringbilling::index')` — fallback intacto (cutover Onda 10)~~ — **feito**: `/recurringbilling` e `/recurringbilling/*` redirecionam com 301 para `/recurring-billing` (medido 2026-11-19 em `Routes/web.php`; `module-surface --migracao` mede 0 Blade servido). Só `/recurringbilling/install*` segue no InstallController.
- ~~❌ Pix Automático JRC (US-RB-006 — gap remanescente catalogado)~~ — **saiu dos Non-Goals por decisão [W] 2026-10-26** (Pix Automático pelo BCB direto; construir a tela de aprovação do mandato). Ver Goal "Pix Automático" abaixo do bloco fiscal.
- ❌ Dunning automatizado (régua 3/7/15d — gap remanescente)

---

## UX Targets

- p95 first-paint < 1500ms (KPIs + 50 linhas paginadas)
- 0 erros JS console em smoke biz=1 (Wagner WR2 SC, monitor 1280px)
- Cabe em monitor 1280px sem scroll horizontal (canon Larissa ROTA LIVRE)
- Drawer abre em < 100ms (já carregado client-side junto com lista)
- Tipografia canon: title 28px/700/-0.02em, subtitle mono 11px uppercase letter-spacing 0.05em, KPI value 22px bold, badge 11px
- Cores semânticas: `oklch(0.75 0.13 145)` (ok verde) · `oklch(0.70 0.13 60)` (warn amarelo) · `oklch(0.55 0.18 25)` (bad vermelho)

---

## UX Anti-patterns

- ❌ Cor crua Tailwind dentro do TSX (canon = classes `.rec-*` escopadas em `.rec-cowork`)
- ❌ Modal/Dialog pra detalhe de linha em ≥1100px (canon = drawer 3ª coluna sempre visível). Abaixo de 1100px o detalhe abre numa folha por cima da lista (`role=dialog`, "Voltar para a lista", Esc), forma do `Drawer` do protótipo (UI-0029) — UC-RBSUB-18, 2026-12-19; antes dizia "tab mobile", que nunca existiu
- ❌ Adaptar peça-a-peça desfazendo coesão visual do prototipo (ver [feedback-design-literal-copy-quando-aprovado.md](../../../../memory/reference/feedback-design-literal-copy-quando-aprovado.md))
- ❌ `font-bold` em h1 (canon Cowork = `font-weight: 700` mas tipografia já é display)
- ❌ `sessionStorage` (canon = `localStorage` com prefix `oimpresso.rec.`)
- ❌ Inflar Page Inertia com lógica de cobrança/dunning (canon = chama Repository/Service)

---

## Endpoints alimentadores

| Método | Rota | Retorna |
|---|---|---|
| GET | `/recurring-billing` (X-Inertia) | Inertia render `RecurringBilling/Index` props `{kpis, subscriptions (defer), plans, filters, openCreate}` |
| GET | `/recurring-billing` (browser sem header X-Inertia) | mesmo (Inertia gerencia fallback) |
| GET | `/recurring-billing?new=1` (Onda 21) | mesmo render do index + prop `openCreate=true` → auto-abre drawer Nova assinatura (primary do sidebar aponta pra cá) |
| GET | `/recurring-billing/contacts/search?q=` (Onda 21) | JSON `{contacts:[{id,name,mobile,email,tax_number}]}` scoped business_id (Tier 0), type customer/both, min 2 chars · desde o seguimento U2 (ADR 0481): nome por trecho, número só 4 finais ou completo, CPF/e-mail só inteiros (os dois contam no limite por minuto); para quem não tem `customer.view`, `mobile` vem "final 1234", `tax_number` "final 12" (2 dígitos), `email` null, e `name` null quando o achado foi pelo CPF ou e-mail |
| POST | `/recurring-billing` (Onda 21 — drawer submit) | cria Subscription (StoreAssinaturaRequest: contact_id, plan_id?, valor, ciclo, data_proxima_cobranca, gateway, forma_pagamento, descricao?) + redirect flash |
| GET | `/recurringbilling` e `/recurringbilling/*` | 301 para `/recurring-billing` (cutover da Onda 10 feito; antes servia a Blade "Hello World") |

---

## Tests anti-regressão

> ⚠️ **Correção factual 2026-07-28** (agent `sdd-from-source`, Fase 2.6 — só FATO, nunca intenção):
> este bloco prometia `Wave4PagesIndexTest.php`, que **nunca existiu**
> (`ls Modules/RecurringBilling/Tests/Feature/Wave4PagesIndexTest.php` → *No such file*).
> O arquivo real é [`Wave4PresenterIndexTest.php`](../../../../Modules/RecurringBilling/Tests/Feature/Wave4PresenterIndexTest.php),
> e ele cobre **derivação de status / KPIs / payload do drawer** — não os 5 cenários HTTP abaixo.
> Os 5 cenários ficam registrados como **promessa não cumprida** (charter promete, código não tem):
> ver `Index.casos.md` §Backlog. **Podar a promessa ou construir os testes é decisão de [W]** — o
> agente não escolhe vencedor em divergência de intenção.
>
> **Contrato executável de verdade:** [`Index.casos.md`](Index.casos.md) — UC-RBSUB-01..18.
>
> **2026-12-19 — promessa cumprida.** Os 5 cenários abaixo viraram
> [`CarteiraIndexHttpContratoTest.php`](../../../../Modules/RecurringBilling/Tests/Feature/CarteiraIndexHttpContratoTest.php)
> (UC-RBSUB-16), na lane `recurringbilling-pest.yml`, tenants 98 × 99 (ADR 0358; o texto original dizia
> biz=1, superado). O cenário 4 usa `status=retentando,falhou` (a consulta recebe a situação visual desde
> o UC-RBSUB-10) e o 5 confere KPI contra a lista pela rota (não existe `paginatedWithKpis`).

- Modules/RecurringBilling/Tests/Feature/Wave4PresenterIndexTest.php — cobre derivação de status
  visual (5 estados), MRR com normalização de ciclo, churn sobre não-trialing e payload do drawer.
- **Prometido em 2026-05 e construído em 2026-12-19** (UC-RBSUB-16 · 1..5, texto original mantido como registro):
  1. `/recurring-billing` retorna 200 + Inertia render correto biz=1 autenticado com permission `recurringbilling.access`
  2. Cross-tenant isolation: subscription biz=1 NÃO aparece quando user biz=99
  3. `Inertia::defer` partial reload `only:[subscriptions]` returna só esse prop
  4. Filtro `status=past_due` aplica corretamente Repository scopado
  5. SubscriptionRepository::paginatedWithKpis batendo KPI agregado
- Existing `Wave18Test` + `RecurringV975SchemaTest` preservados sem mudança

---

## Refs

- [Index-visual-comparison.md](../../../../memory/requisitos/RecurringBilling/Index-visual-comparison.md) — visual canon mapeado pixel-perfect Onda 0
- [BRIEFING.md](../../../../memory/requisitos/RecurringBilling/BRIEFING.md) — estado consolidado RecurringBilling (atualizar pós-merge via skill brief-update)
- [ADR 0093 Multi-tenant Tier 0](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
- [ADR 0358 Doutrina de teste — tenant biz=98](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
- [ADR 0104 MWART](../../../../memory/decisions/0104-processo-mwart-canonico-unico-caminho.md)
- [ADR 0107 Visual comparison gate](../../../../memory/decisions/0107-emendation-0104-visual-comparison-gate-f3.md)
- [ADR 0110 Cockpit Pattern V2](../../../../memory/decisions/0110-cockpit-pattern-v2-canon-list-detail.md)
- [ADR 0114 Prototipo-ui Cowork loop](../../../../memory/decisions/0114-prototipo-ui-cowork-loop-formalizado.md)
- Skill [sidebar-menu-arch](../../../../.claude/skills/sidebar-menu-arch/SKILL.md) — pattern DataController + SIDEBAR_GROUPS
- Skill [inertia-defer-default](../../../../.claude/skills/inertia-defer-default/SKILL.md) — props caras com defer
