---
id: resources-js-pages-financeiro-relatorios-index-casos
casos: Resumo do período (grupo Relatórios) · /financeiro/relatorios
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-11"
---

> ℹ️ **`last_run` 2026-12-10 → 2026-12-11 (G-6) — só tipo:** o [#12272](https://github.com/wagnerra23/oimpresso.com/pull/12272) pôs uma guarda
> no acesso `ABAS_RESUMO_PERIODO[alvo]` (TS2532). `alvo` é sempre 0..n-1, então a guarda nunca dispara: setas, Home e End iguais.
> Zero handler, prop, rota, cálculo, valor ou copy alterado. **Nenhum UC foi reexecutado.**

> ℹ️ **`last_run` 2026-08-17 → 2026-10-14 (G-6) — tema escuro, thread 03 do playbook `cowork-inbox/tema-escuro`: o que mudou na tela foi só COR.**
> O [#9318](https://github.com/wagnerra23/oimpresso.com/pull/9318) trocou, em `Index.tsx`, as cores inline da caixa de aviso por tokens que
> acompanham o tema (`--color-warning-soft`, `--color-warning`, `--color-foreground`). Zero handler, prop, rota, cálculo ou copy alterado.
> **Nenhum UC foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

# Casos de uso — /financeiro/relatorios

> **Status:** ✅ passa (prova no manifesto) · 🧪 prova existe mas o `it()` ainda **não cita o id** (G-2 — corrigir no mesmo PR) · ⬜ sem prova · ❌ quebrou.
>
> Redigido pelo [CC] em 2026-08-17 a partir do charter da tela + do protótipo Cowork. Regra G-2 ([ADR 0264]) respeitada: comportamento **sem teste** fica em **[BACKLOG] sem id** — `UC-*` órfão quebra o `casos-gate`.

Charter em **draft** (aguarda [W] aprovar Non-Goals/Anti-hooks). Tela 100% leitura.

## UC-REL-01 — Fluxo previsto × realizado por semana
Status: 🧪 (`Modules/Financeiro/Tests/Feature/RelatoriosTest.php` — payload · `tests/js/financeiro-resumo-periodo.test.tsx` — abas e estado vazio)
Quando o usuário abre a aba **Previsto × realizado** com um período · Então vê o saldo realizado em destaque (com o previsto ao lado), os 4 cartões de entradas e saídas previstas e realizadas e a tabela semanal (colunas por extenso, linha de Total, legenda das barras; as barras são decorativas e repetem os valores das colunas).
As abas são um `tablist` WAI-ARIA: setas ←/→, Home e End trocam de aba; o painel aponta a aba ativa.
Período sem nenhum título nem baixa · Então mostra "Nenhum movimento neste período" com as saídas "Ver os últimos 4 meses" e "Abrir contas a receber e a pagar", e não uma tabela zerada.

## UC-REL-02 — Posição do período com atenção a vencidos
Status: 🧪 (`RelatoriosTest` — payload · `tests/js/financeiro-resumo-periodo.test.tsx` — link dos vencidos e plural)
Aba **Posição e vencidos**: saldo do período em destaque (com o saldo em aberto hoje ao lado), recebido/pago no período, a receber/a pagar em aberto hoje, e o card de vencidos.
Cada bloco de vencidos leva à lista do Financeiro (`/financeiro/unificado`) já na lente certa, com "só atrasados" e intervalo de 2000-01-01 até hoje — os vencidos são posição de hoje, de qualquer vencimento. Sem vencidos, o bloco diz "Nenhum vencido" em vez de link.

## UC-REL-03 — Filtro de período recarrega só o relatório
Status: 🧪 (`RelatoriosTest` — partial reload `only: ['filters','fluxo','resumo']`)
Mudar de/até (ou usar "Últimos 4 meses") não re-carrega a página inteira nem muta nada.

## [BACKLOG] Export CSV abre Excel BR sem quebrar acento
Status: ⬜ sem prova — test_export_csv_retorna_csv prova content-type e disposition, NÃO o BOM UTF-8 nem o separador ;. Vira `UC-REL-04` quando existir teste citando o id (G-2).
O CSV do período/aba sai com BOM UTF-8 e separador `;`.

## UC-REL-05 — DRE não vive mais aqui
Status: 🧪 (`RelatoriosTest` — payload sem `dre` · `tests/js/financeiro-resumo-periodo.test.tsx` — aviso)
A aba DRE saiu em 2026-05-20; a tela avisa e leva pra tela dedicada.
O aviso é o `Alert` do DS (`border-warning/40 bg-warning-soft`, sem estilo inline), com `role="note"` — é permanente, não deve ser anunciado como erro — e o link "Abrir a DRE" para `/financeiro/dre`.

## UC-REL-06 — Tier 0 e zero mutação
Status: 🧪 (`RelatoriosTest` — BusinessScope; GET não escreve)
Relatório é sempre tenant-isolado ([ADR 0093]); não lança, não baixa, não recalcula.

## UC-REL-07 — A 1ª carga não espera as contas do período
Status: 🧪 (`RelatoriosTest` — `UC-REL-07 · primeira carga adia fluxo e resumo`)
Ao abrir a tela · Então cabeçalho, filtro, aviso e abas aparecem na hora; `fluxo` e `resumo` chegam deferidos (`Inertia::defer`, um grupo cada) com esqueleto no lugar do painel. O filtro de período pede os dois pelo nome (`only:`) e os recebe na mesma resposta; enquanto atualiza, o botão diz "Atualizando…" e o painel fica `aria-busy`.

## Backlog de casos (sem id)
- **[BACKLOG] Agendamento/e-mail do relatório** — Anti-hook: NÃO existe; export é sob demanda. Vira UC se alguém implementar.

## Trilha do tempo
- 2026-08-17 · [CC] criado no espelho Cowork. Pendência do charter permanece: [W] precisa aprovar Non-Goals + Anti-hooks pra sair de `draft`.

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.
- 2026-12-10 · [CC] tela vira **Resumo do período** (título, subtítulo com o período, breadcrumb — nome do
  grupo Relatórios no PR #12206). Abas renomeadas (Previsto × realizado · Posição e vencidos) e com tablist
  WAI-ARIA; aviso da DRE no `Alert` do DS; `fluxo`/`resumo` deferidos (UC-REL-07 novo); estado vazio com
  saída; link dos vencidos corrigido (antes ia para `/financeiro?tipo=...&status=aberto`, parâmetros que a lista
  não lê); Exportar CSV vira botão visível no cabeçalho. Cálculo intocado: as closures deferidas chamam os
  mesmos `montarFluxo`/`montarResumo`.

[ADR 0264]: ../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
