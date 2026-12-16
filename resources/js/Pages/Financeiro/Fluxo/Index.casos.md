---
id: resources-js-pages-financeiro-fluxo-index-casos
casos: Fluxo de caixa · /financeiro/fluxo
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-10"
---

> ℹ️ **`last_run` 2026-12-09 → 2026-12-10 (G-6) — QA de tela: carregamento, acessibilidade e texto; nenhum cálculo.**
> As props das duas abas passaram a `Inertia::defer` (grupos `projetado` e `realizado`): o 1º load não as traz e a 2ª request
> traz. Por isso os `it()` de contrato que citam UC-FLX-01/02/03/04/07 foram **reescritos** (não desligados) para carregar as
> props deferidas (`loadDeferredProps`) e, no UC-FLX-01 e no UC-FLX-04, para provar também que o 1º load vem SEM elas.
> Entrou um caso novo de UC-FLX-04 que repete a request da troca de aba (`only: tab,realizado`). Comportamento dos UCs
> igual; textos da tela mudaram ("próximos 35 dias", "Saldo em 12 meses", estados vazios com saída). **Não reexecutado
> aqui** (Pest só no CT 100): o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-09-23 → 2026-10-14 (G-6) — tema escuro, thread 03 do playbook `cowork-inbox/tema-escuro`: o que mudou na tela foi só COR.**
> O [#9318](https://github.com/wagnerra23/oimpresso.com/pull/9318) trocou, em `Index.tsx`, as cores inline da caixa de aviso por tokens que
> acompanham o tema (`--color-warning-soft`, `--color-warning`, `--color-foreground`). Zero handler, prop, rota, cálculo ou copy alterado.
> **Nenhum UC foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-08-17 → 2026-09-23 (G-6) — FIN-2: o que mudou na tela foi só FORMA.**
> O [#7773](https://github.com/wagnerra23/oimpresso.com/pull/7773) trocou em `Index.tsx` a faixa de KPIs (4 caixas `fin-stat` → 1 cartão dividido,
> mesmos 4 KPIs e mesmos valores), a paleta fixa por tokens do tema, o título ("Fluxo de caixa · Projeção 35 dias" →
> "Financeiro · Fluxo de caixa", com a aba passando ao **subtítulo** do mesmo header) e acrescentou o primário "Novo título" (só navega).
> Zero cálculo, prop, rota ou handler alterado. Conferência contra os UCs: os 4 KPIs e o caption da conta seguem; a barra abaixo
> da margem mantém a mesma condição e o tom de alerta (`!bg-[var(--warn)]`); o rótulo da janela segue no header. **Nenhum UC foi
> reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

# Casos de uso — /financeiro/fluxo

> **Status:** ✅ passa (prova no manifesto) · 🧪 prova existe mas o `it()` ainda **não cita o id** (G-2 — corrigir no mesmo PR) · ⬜ sem prova · ❌ quebrou.
>
> Redigido pelo [CC] em 2026-08-17 a partir do charter da tela + do protótipo Cowork. Regra G-2 ([ADR 0264]) respeitada: comportamento **sem teste** fica em **[BACKLOG] sem id** — `UC-*` órfão quebra o `casos-gate`.

Personas: **Eliana [E]** (posição de caixa em <30s) + **Wagner [W]**. Tela **read-only**: nenhuma mutação.

## UC-FLX-01 — "Quanto tenho hoje e como fico em 30 dias?"
Status: 🧪 (`FluxoControllerTest` — shape `saldo_hoje/saldo_30d/pior_dia/margem_minima/conta/dias`, carregado pelo defer · render em `tests/Browser/Financeiro/FluxoIndexTest.php`)
Dado contas bancárias ativas e títulos abertos · Quando Eliana abre a aba **Projetado** · Então os 4 KPIs mostram Saldo hoje (com o nome da conta principal + "outras N"), Projeção 30 dias com delta vs hoje, Pior dia previsto e Margem mínima.
**Pronto quando:** `saldo_30d` = saldo de hoje ± o líquido dos títulos da janela e o caption nomeia a conta.

## UC-FLX-02 — Dia abaixo da margem mínima grita antes de acontecer
Status: 🧪 (`FluxoControllerTest` — `margem_minima` default do Q3)
Quando qualquer dia projetado cai abaixo da margem · Então a barra do dia muda de tom e a linha tracejada da margem fica visível no gráfico.
**Pronto quando:** dia < margem renderiza no tom de alerta e o "Pior dia previsto" aponta o mesmo dia.

## UC-FLX-03 — Janela de projeção é clampada
Status: 🧪 (`FluxoControllerTest` — clamp `?dias=N` 7..60, default 35)
Quando `?dias` vem fora de 7..60 (ou ausente) · Então o servidor clampa e a tela segue coerente com o rótulo do header.

## UC-FLX-08 — O previsto entra no dia do vencimento `[valor]`
Status: 🧪 (`FluxoCaixaPrevistosTest`)
Dado saldo de 1.000, um a receber de 300 que vence hoje e um a pagar de 700 que vence amanhã · Quando Eliana abre o Projetado · Então hoje fecha em 1.300 e amanhã em 600, com cada título no seu dia.
**Pronto quando:** a tela e o aviso de furo de caixa do motor chegam ao mesmo saldo final e ao mesmo pior dia.
**Regressão que defende:** comparar data com texto fazia todo dia sair sem movimento, e a projeção repetia um saldo só.

## UC-FLX-04 — Realizado mostra 12 meses confirmados
Status: 🧪 (`FluxoRealizadoControllerTest` — payload canon + 12 meses + shape por mês, pelo defer e pelo partial da troca de aba · render em `tests/Browser/Financeiro/FluxoIndexTest.php`)
Quando Eliana troca pra aba **Realizado** · Então vê Saldo 12M, Entradas, Saídas e Baixas registradas, barras gêmeas entrada×saída por mês (mês atual destacado) e a tabela "Detalhe por mês" com linha total.
**Pronto quando:** `totais.saldo == totais.entradas - totais.saidas` (invariante contábil) e a série tem exatamente 12 meses.

## [BACKLOG] Estorno não entra no Realizado
Status: ⬜ sem prova — o único whereNull('estorno_de_id') do arquivo está dentro do teste de Tier 0, computando o valor esperado — não é teste DE estorno. Vira `UC-FLX-05` quando existir teste citando o id (G-2).
Dado baixa com `estorno_de_id` preenchido · Quando a aba Realizado agrega · Então a baixa estornada é ignorada (visão "líquido confirmado").

## UC-FLX-06 — Aba inválida cai no default e o Projetado não paga a query do Realizado
Status: 🧪 (`FluxoRealizadoControllerTest` — tab inválida → projetado; lazy load)
Quando `?tab` é inválida · Então renderiza Projetado; e com `tab=projetado` o payload `realizado` chega nulo (perf). Com `tab=realizado` ele chega pelo defer (2ª request), não no 1º load.

## UC-FLX-07 — Tier 0 e read-only
Status: 🧪 (`FluxoControllerTest` + `FluxoRealizadoControllerTest` — business_id scope · GET não muta)
Nenhuma query enxerga outro `business_id` ([ADR 0093]) e um GET em `/financeiro/fluxo` (qualquer aba) não escreve nada.

## UC-FLXR-01 — Realizado conta só dinheiro que entrou ou saiu `[valor]`
Status: 🧪 (`DevolucaoSetoresOnda4Test` — `tests/Feature/Domain/Devolucao/`, lane Domain · Pest)
Dado uma venda de 1.500,00 agrupada com a devolução de 250,00 (as duas quitadas por compensação) e o cliente pagando a parcela nova de 1.250,00 em dinheiro · Então o Realizado do mês soma +1.250,00 nas entradas e 0,00 nas saídas · Baixa com meio `compensacao` não é dinheiro e fica fora · Uma baixa de 100,00 que foi estornada (−100,00) sai junto com o estorno (antes a original ficava e só o estorno saía) · A baixa de outra empresa não aparece · Vale também para o histórico do Fluxo projetado · Só leitura: nenhum lançamento muda.

## UC-FLX-09 — O caixa aberto ao lado da conversa da Jana `[should]`
Status: ⬜ — medição na primeira rodada do CI (`tests/Browser/Financeiro/FluxoIndexTest.php`, step "E2E de render · Financeiro/Fluxo" em `visual-regression.yml`)
Dado a chave `useJanaTelasAoLadoNaConversa` ligada · Quando a Jana (ou a pessoa) abre o link da ficha do caixa, `/financeiro/fluxo`, com `lado=1`, no quadro de cerca de 576px ao lado da conversa · Então o Fluxo de caixa abre sem o menu do sistema, a projeção monta, a página não rola de lado e nada passa da largura (tabela que rola dentro do próprio contêiner não conta); sem erro de JavaScript nem violação de acessibilidade.
**Âncora:** `Modules/Financeiro/Services/Jana/CaixaAoLado.php` (`href`) · `app/Support/Shell/MolduraAoLado.php` · RUNBOOK-tela-unica §8.

## Backlog de casos (sem id — entram quando tiverem teste)
- **[BACKLOG] Empty state dos próximos eventos** — sem eventos em 7 dias, a tabela mostra "Nenhum evento programado nos próximos 7 dias." (hoje sem asserção).
- **[BACKLOG] Tooltip de barra** — hover exibe `data · saldo acumulado` (visual, sem prova).

## Como rodar
Lane `financeiro-pest` (MySQL real, CT100): `FluxoControllerTest`, `FluxoRealizadoControllerTest`, `FluxoCaixaServiceTest`.

## Trilha do tempo
- 2026-08-17 · [CC] criado no espelho Cowork (leva 1) — a tela tinha charter v2 e testes, mas **nenhum `casos.md`**: reprovava o gate do trio. Os `it()` existentes precisam citar os ids acima (G-2).

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.

- 2026-12-10 · [W+C] QA de tela (só apresentação, carregamento, acessibilidade e texto): props em `Inertia::defer` +
  esqueleto, aviso "sem conta" no `Alert` do DS, abas no `Segmented`, gráfico com alternativa em texto, estados vazios
  com saída. Testes de contrato reescritos para o defer; E2E de render novo (`FluxoIndexTest`).

[ADR 0264]: ../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
