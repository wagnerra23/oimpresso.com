---
id: resources-js-pages-oficina-auto-service-orders-board-charter
page: /oficina-auto/ordens-servico/board
component: resources/js/Pages/OficinaAuto/ServiceOrders/Board.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-board.md
visual_source: oficina-page.jsx
related_us: [US-OFICINA-004, US-OFICINA-006, US-OFICINA-047, US-OFICINA-048]
owner: wagner
status: live
last_validated: "2026-12-22"
parent_module: OficinaAuto
states: [default, empty, dark]  # gate L2 — loading podado (render == default, md5 #3288) + error removido (toast não determinístico, md5 #3290) · sync com tests/Browser/visreg-states.json
related_adrs:
  - 0194-correcao-dominio-oficinaauto-martinho-mecanica-pesada
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
  - 0129-state-machine-canonica-fsm-rbac
  - 0093-multi-tenant-isolation-tier-0
tier: A
charter_version: 9
---

# Charter — Oficina Auto · Pátio

> **v8 · 2026-12-22.** Forma nova aprovada pelo [W] no protótipo (`oficina-page.jsx` §Patio +
> `oficina-fila.jsx`). Saíram os 6 cartões de números, as abas de box, a visão Grade, o menu Visão
> (densidade) e a foto no cartão. Entraram a faixa "Agora", "Colunas por" e a conferência da etapa
> no cartão.
>
> **v9 · 2026-12-22.** A visão Lista saiu: a aba **Ordens de serviço** ganhou tela própria
> (`Index.tsx`). Esta tela é servida só em `/oficina-auto/ordens-servico/board` (aba **Pátio**).

## Mission
Dar ao operador da oficina (Martinho · mecânica pesada de caminhão) uma visão de
fluxo de trabalho das Ordens de Serviço — da recepção do veículo à retirada pelo
cliente — onde mover um card **executa a transição de etapa de verdade** (FSM),
não só reorganiza visualmente.

## Contexto de domínio (anti-confusão)
Martinho é **oficina de mecânica pesada** (caminhão entra pra manutenção/troca de
peça — quase concessionária/loja de peça). **NÃO é locação de caçamba.** O nome
"caçamba" nos artefatos legados (`cacamba_*`, `ProducaoOficina`) é equívoco já
corrigido pela [ADR 0194]. Este quadro roda no processo FSM **`oficina_mecanica_os`**
(nome correto), distinto do board de caçamba (ProducaoOficina/Index).

## Goals
- Colunas **data-driven** pelas etapas reais do FSM (Recepção → Diagnóstico → Aguardando aprovação →
  Aguardando peças → Em execução → Pronto p/ retirar). Só o ponto leva a cor da etapa.
- **Faixa "Agora"**: atrasadas · esperando o cliente · prontas a receber. Cada item conta e filtra
  pelo mesmo teste; zero fica desligado.
- **Duas portas** para a mesma máquina FSM: o **arraste** e o **botão** do cartão. Sem pendência,
  confirmação e `ExecuteStageActionService` (auditoria em `sale_stage_history`). Com pendência, os
  dois abrem a OS e dizem o que falta.
- **Conferência no cartão**: um traço por item que o `StageGateEvaluator` confere na próxima ação.
  O botão só fica roxo com tudo certo. É a mesma regra que barra no servidor, não uma cópia.
- **Cartão** em ordem de leitura: placa, veículo, serviço, cliente, o que segura a OS, prazo, box e
  próxima ação. O aviso vem de dado real: resposta do cliente (`approval_state`), pagamento
  (Financeiro, com a permissão de contas a receber) e item crítico da vistoria.
- **Colunas por** Etapa, Box ou Mecânico. Box e Mecânico só reagrupam: sem arraste, com a etapa
  escrita no cartão, e nenhuma OS some (sem dono vai para "Sem box"/"Sem mecânico").
- **Quadro · Fila** sobre o mesmo payload `columns`, com `?view=` e preferência salva. A Fila
  vai da mais urgente à menos, com a OS escolhida ao lado: é o **mesmo corpo da gaveta**
  (`ServiceOrderRichBody`).
- **Busca no servidor** por placa, cliente, serviço (observação da OS) ou número.
- **Entrega com evidência** (US-OFICINA-047/048 · conferido 2026-11-05): a ação `entregar`
  (Pronto p/ retirar → Entregue), pelo botão do card ou pelo drawer, passa pelo gate do servidor
  (`StageGateEvaluator`): foto do serviço feito, sempre; assinatura do cliente quando a empresa
  liga a exigência. O checklist (`ServiceOrderStageGate`) e o quadro de assinatura
  (`ServiceOrderSignaturePad`) ficam no drawer. Sem gate atendido, o `fsm/execute` volta 422.
- **Estado da OS — dois donos (fato, conferido 2026-11-05):** as transições deste quadro mudam
  só a etapa FSM; não gravam a coluna `status`, que é o que dispara a venda derivada e a baixa
  de estoque. Decisão D1 do [W], aberta — ver `RUNBOOK-fsm-pipeline.md`.
- Reusar o canon: PageHeader, ModuleTabs, KanbanDndProvider, DragConfirmDialog e
  ServiceOrderRichSheet (estender, não recriar — §10.4).

## Non-Goals

> Nota 2026-12-22: lista não alterada (só o [W] preenche). Dois pontos dela mudaram de base com a v8:
> a Grade e a Lista saíram da tela (a lista tem página própria, `Index.tsx`), e "Pago" passou a ter fonte real (Financeiro). "Encomendado: peça chega X"
> segue sem fonte e por isso "com a peça no balcão", do protótipo, ficou de fora.

> Nota 2026-11-05: lista não alterada — Non-Goals e Anti-hooks só o [W] preenche. Conferida contra
> o código no lote 5.5 da auditoria; nenhuma divergência medida nesta seção.

- NÃO cria OS inline pelo drag (usar "Nova OS").
- NÃO emite documento fiscal nem dispara cobrança (fiscal real espera [W]).
- As 4 views derivam do MESMO payload `columns` (workspace do pipeline mecânica não-
  terminal) — não há mais página Index separada. A Lista/Fila aqui **não** são uma
  segunda implementação: são views in-page sobre os mesmos cards (zero duplicação).
- A **Grade** NÃO inventa cobertura serviço×sintoma (a heurística do protótipo Cowork
  fica fora · gate `no-mock-in-prod`): a marca espelha só a **etapa FSM real** da OS.
- NÃO mexe no board de caçamba (ProducaoOficina) nem no processo `cacamba_*` legado.
- NÃO faz **drag** pra etapas terminais (Entregue/Cancelado/Garantia). **EXCEÇÃO
  Onda 1.5** (emenda v3 · [W] 2026-06-10): o **botão "Entregar →"** do card em
  `pronto_retirada` executa a transição terminal `entregar` → `entregue` (sai do
  quadro) via FSM service. Cancelado/Garantia continuam só pelo drawer.
- NÃO inventa campo sem lastro: ETA-diag, "Encomendado: peça chega X" e "Pago" do
  protótipo NÃO têm coluna real → **omitidos** (gate `no-mock-in-prod`). Reentram
  quando houver schema de estoque/pagamento.

## UX targets
- Mover card → etapa avançada + toast em < 1.5s (1 request FSM + reload parcial).
- A 1280 px as 6 etapas cabem sem rolar a página; cada coluna rola por dentro.
- O destaque roxo do cartão significa uma coisa só: dá para avançar agora.
- Acessível: cards com `role=button` + teclado (Enter abre; dnd-kit Space/setas movem).

## Automation hooks
- `router.reload({ only: ['columns','kpis'] })` pós-transição (SPA parcial).
- Drawer `ServiceOrderRichSheet` reusa FsmActionPanel (StartPipeline pra OS sem etapa).

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca `$order->update(['current_stage_id' => ...])` — só via FSM service.
- Nunca hardcodar colunas: ler do payload `columns` (etapas reais do processo).
- Nunca exibir vocabulário de caçamba/locação (m³, diária, recolhimento) — é carro.
- Nunca cor de status crua `text-rose/emerald-700` — usar `text-destructive`/`text-success`.
- Nunca **`bg-white`/`text-white`** (nem `bg-black`/`text-black`): são cor CRUA e **não têm par
  dark** — o tema é resolvido pelos tokens, então branco hardcodado continua branco no dark.
  Superfície = `bg-card`; sobre `bg-primary` = `text-primary-foreground` (e `/20` pra overlay).
  **Não confie no `ds/no-raw-palette-color`**: o seletor dele exige step numérico
  (`bg-<cor>-<n>`), então `bg-white` (sem escala) passa batido — a regra do lint não cobre
  este caso. _Origem (2026-07-16): a tela tinha 14 `bg-white` e ZERO `dark:`; no dark o
  header renderizava branco com `text-foreground` claro por cima — o título "Oficina Auto"
  media **1.10:1** de contraste (WCAG AA exige 4.5:1), i.e. branco-sobre-branco, invisível.
  Pior: a baseline `oficina-os · dark` do gate visual estava FOTOGRAFANDO o bug e o travando
  como contrato de não-regressão. Migrado pros tokens: 1.10:1 → 12.40:1._
- Nunca cor clara do palette (`bg-<hue>-50/100`) **sem par `dark:`** — vale inclusive em
  `.ts` (`boardTone.ts`), onde o `ds/no-raw-palette-color` **não enxerga**: o seletor dele é
  `JSXAttribute[name.name="className"]`, então cor fora de JSX escapa por construção (o
  próprio arquivo dizia "em .ts, não flagada por R1"). Sem par dark o fundo fica claro e o
  título (`text-foreground`, claro no dark) some. _Origem (2026-07-16): `emphasisClass` deixou
  "Aguardando aprovação" a **1.56:1** e "Aguardando peças" a **1.76:1** no dark — mesmo defeito
  dos `bg-white`, só escondido do lint. Corrigido com par `dark:` (→ 12.99:1 / 13.10:1),
  preservando âmbar × violeta que §UX targets exige. `--color-*-soft` (dark-aware) NÃO serve
  aqui: existe warning/info/success/destructive, não violeta — e **token novo é [W] Tier 0**._

## UCs cobertos (PRECISA TER · rastreável · §10.4 [CC])

> Casos de Uso ("A tela precisa:") amarrados a GUARD Pest `uc-<id>` via [`scripts/design/audit/uc-registry.json`](../../../../../scripts/design/audit/uc-registry.json).
> ✅ presente+travado (some o elemento = build vermelho) · 🟡 gap (acende no `protocol_freshness`).

- ✅ **UC-02** (`uc-02`) — triar a fila + alocar mecânico/box: visão de ocupação do pátio, fila ordenável, atribuição por arraste (drag-drop).
