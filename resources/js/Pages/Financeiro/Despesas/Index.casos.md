---
casos: Financeiro/Despesas/Index · /expenses
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-28"
---

# Casos de Uso & Aceite — Financeiro/Despesas/Index

> Derivados do RUNBOOK e do mapa de paridade (Blade + `ExpenseController` lidos em 2026-10-13), não do `.tsx`.
> Teste: `tests/Feature/Expense/DespesasIndexContratoTest.php` (lane `financeiro-pest`), tenant 98 × business 2.
> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.

---

## UC-DESPES-01 `[T0]` · A lista da tela nova mostra só a despesa do meu negócio
- **Persona:** quem lança despesa no escritório.
- **Aceite:** Dado uma despesa do meu negócio e uma de outro negócio no MEU local · Quando abro a lista com a flag ligada · Então vejo a minha e não a outra.
- **Regressão que defende:** paridade itens 1 e 5 — o payload Inertia usa a mesma consulta do DataTable.
- **Status: 🧪**

## UC-DESPES-02 `[V0]` · Total e devido batem com a tela antiga, com o estorno negativo
- **Aceite:** Dado uma despesa de 150 com 50 pago e um estorno de 150 com 50 pago · Quando abro a lista nova e a antiga · Então total e devido são os mesmos nas duas (150/100 e −150/−100).
- **Regressão que defende:** paridade itens 6 e 7. É o cruzamento por dois caminhos da regra de VALOR (payload Inertia × `data-orig-value` do DataTable).
- **Status: 🧪**

## UC-DESPES-03 · Sem período, a lista abre no ano fiscal
- **Aceite:** Dado nenhuma data na URL · Quando abro a lista · Então `filtros.start_date`/`end_date` são o ano fiscal do negócio.
- **Regressão que defende:** paridade item 12.
- **Status: 🧪**

## UC-DESPES-04 · Com a flag desligada, ou com `?classico=1`, a tela é a Blade
- **Aceite:** Dado a flag desligada · Quando abro `/expenses` · Então recebo a Blade; e com a flag ligada e `?classico=1`, também.
- **Regressão que defende:** a ação dupla do F2 (US-MWART-015).
- **Status: 🧪**

## UC-DESPES-05 `[T0]` · Excluir pela tela apaga a minha despesa e não alcança a de outro negócio
- **Aceite:** Dado uma despesa minha e uma de outro negócio · Quando excluo pelo drawer (a mesma chamada `DELETE /expenses/{id}` da Blade) · Então a minha some e a outra continua.
- **Regressão que defende:** paridade item 20 — a tela nova não reimplementa a exclusão, chama o `destroy` existente.
- **Status: 🧪**

## UC-DESPES-06 `[V0]` · Nova despesa grava o total que digitei, e as duas listas mostram o mesmo número
- **Aceite:** Dado que digito 1.234,56 na Nova despesa · Quando cadastro · Então a tela envia "1234,56", o banco grava 1234.56, e a lista nova e a antiga mostram 1234.56.
- **Teste:** `DespesasIndexContratoTest` (servidor + duas leituras) e `tests/js/despesas-total-envio.test.ts` (o que a tela envia; nunca ponto, que o `num_uf` leria como milhar).
- **Status: 🧪**

## UC-DESPES-07 · A data da Blade grava o mesmo de antes, e a da tela nova grava o mesmo minuto
- **Aceite:** Dado uma empresa com `d/m/Y` (24h e 12h), `Y-m-d` ou `m/d/Y` · Quando a Blade envia a data no formato dela · Então grava o que o `uf_date` original grava. E quando a tela nova envia `2026-03-05T14:30` · Então grava 2026-03-05 14:30.
- **Regressão que defende:** só a tela nova muda de caminho. O `store` converte o ISO com 'T' (que a Blade nunca envia) para o formato da empresa, e o `TransactionUtil` fica intacto.
- **Status: 🧪**

---

## UC-DESPES-08 · Detalhes de recorrência iguais aos da tela antiga
- **Aceite:** Dado uma despesa recorrente (1 mês, 3 repetições), uma gerada por ela e uma avulsa · Quando abro a lista nova · Então a coluna "Detalhes de recorrência" traz o mesmo texto da coluna da Blade, a gerada cita a de origem e a avulsa fica vazia (a tela mostra "não recorrente").
- **Teste:** `tests/Feature/Expense/DespesasIndexContratoTest.php` — `UC-DESPES-08` (payload Inertia × coluna `recur_details` do DataTable).
- **Regressão que defende:** as duas telas descreverem a recorrência de jeitos diferentes; uma regra só (`ExpenseController::detalhesRecorrencia`).
- **Status: ⬜** — até o CI do PR rodar.

## UC-DESPES-09 · Com o Financeiro habilitado, a flag abre a tela própria e `?classico=1` abre a Blade
- **Aceite:** Dado uma empresa com o Financeiro habilitado e a flag ligada · Quando abro `/expenses` · Então recebo a tela React; com `?classico=1`, a Blade. Com a flag desligada · Então vou ao Financeiro unificado por redirect temporário (302), e as outras telas antigas do Financeiro seguem no 301.
- **Teste:** `tests/Feature/Expense/DespesasIndexContratoTest.php` — `UC-DESPES-09` (o `RedirectLegacyFinanceiro` com o Financeiro habilitado).
- **Regressão que defende:** o redirect da Fase 2 (decisão [W] 2026-05-20) chegava antes do controller e deixava a UC-DESPES-04 verdadeira só no teste: em produção, empresa 1, `/expenses` e `/expenses?classico=1` caíam no unificado (smoke 2026-11-03). O teste antigo não via porque o tenant de teste não tem o pacote Financeiro.
- **Status: 🧪** — run 41719505273 (lane financeiro-pest).

## UC-DESPES-10 `[V0]` · Clicar de novo em Salvar não grava a despesa em dobro
- **Aceite:** Dado uma despesa preenchida · Quando clico em Salvar várias vezes, no mesmo instante ou depois de a rede cair · Então existe uma despesa e uma conta no Financeiro, e o envio repetido devolve a que já foi gravada, com a referência dela. Se abro uma nova despesa igual, ou mudo um campo · Então são duas.
- **Teste:** `tests/Feature/Expense/DespesaUmaVezSoTest.php`, `tests/Feature/Expense/DespesaCliquesJuntosTest.php` (quatro processos ao mesmo tempo no MySQL) e `tests/js/despesas-clique-repetido.test.tsx` (a chave que a tela manda).
- **Regressão que defende:** cinco envios do mesmo formulário gravavam cinco despesas e cinco contas (teste "ao mesmo tempo", 2026-12-28). Vale para a tela clássica, a janela de despesa do PDV e a Nova despesa. Página aberta antes da mudança não manda a chave: nela, campos iguais em até 20 segundos contam como repetição.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Chego à tela pelo menu: o dropdown core "Despesas" fica escondido com o Financeiro habilitado (decisão [W] 2026-05-20), e a sub-navegação do Financeiro ainda não tinha a aba. Desde 2026-12-09 (PR #12170) "Despesas" e "Categorias de despesa" aparecem no `⋯` da barra do Financeiro; ligar a flag da tela nova segue decisão [W].
- **[BACKLOG]** Pagamento (adicionar e ver) direto na tela nova. Hoje o drawer manda para a tela clássica: as rotas de pagamento só devolvem fragmento de modal da Blade, e escrever valor aqui é decisão [W] (regra mestre de VALOR).
- **[BACKLOG]** Nova despesa: documento anexo, recorrência e linha de pagamento seguem na tela clássica.
- **[BACKLOG]** Categorias de despesa em React — resto da US-MWART-018.

## Trilha do tempo
- 2026-10-13 · [CL] carimbado por criar-tela.mjs e preenchido na US-MWART-015/016 (thread financeiro/13).
- 2026-10-13 · [CL] US-MWART-017: drawer 760 com os dados da linha + Editar, Documento, Excluir; UC-DESPES-05.
- 2026-10-13 · [CL] US-MWART-018 (parte 1): Nova despesa; UC-DESPES-06/07.
- 2026-10-14 · [CL] revalidado (bump `last_run`): o `Index.tsx` mudou só em lint e layout (`linhas` em `useMemo`, cabeçalho em `Inline` do DS). Nenhum handler, prop ou texto de UC mudou; UC-DESPES-01..04 seguem provados (run 38473422467); o drawer em `Grid` do DS, UC-DESPES-05 pelo run 38467901444; o cabeçalho com o botão Nova despesa em `Inline` e o `totalParaEnvio` em `_lib/total-envio.ts`, UC-DESPES-06/07 pelo run 38467905171.
- 2026-11-03 · [W+C] revalidado: o `Index.tsx` mudou só em rótulo de coluna (literais da Blade) e ganhou a coluna "Detalhes de recorrência" (UC-DESPES-08). Total, devido, filtros e ações intactos; UC-DESPES-01..07 sem mudança de aceite.
- 2026-11-03 · [W+C] UC-DESPES-09: o smoke em produção (empresa 1) mostrou `/expenses` e `/expenses?classico=1` caindo no Financeiro unificado; o redirect da Fase 2 passa a respeitar a flag e o `?classico=1`.

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.
- 2026-12-13 · [CC] revalidado (bump `last_run`) — onda 2 de usabilidade, só apresentação: "Limpar filtros", vazio que explica o filtro, erro de exclusão anunciado como alerta e diálogo de excluir com estado e `variant=destructive` do DS. A soma do rodapé (D-DESP-TOTAL) não foi tocada.
- 2026-12-28 · [CL] UC-DESPES-10: a Nova despesa manda uma chave por abertura, e o `store` devolve a despesa já gravada no envio repetido. UC-DESPES-01..09 sem mudança de aceite (arquivo `DespesasIndexContratoTest` verde na mesma rodada).
- 2026-12-28 · [W+C] sai o campo "Imposto" da Nova despesa (ADR ARQ-0008).
- 2026-12-28 · [W+C] revalidado (bump `last_run`): nenhum UC usa o imposto da despesa e o total enviado não muda. `despesas-total-envio.test.ts` 6/6; o contrato PHP roda na lane `financeiro-pest` do CI.
