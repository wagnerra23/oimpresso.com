---
id: resources-js-pages-financeiro-dre-index-casos
casos: DRE gerencial · /financeiro/dre
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-29"
---

> ℹ️ **`last_run` 2026-12-28 → 2026-12-29 (G-6) — sinal da variação (UC-DRE-14).**
> Em deduções, custos e despesas, o Δ passa a dizer se o gasto subiu (+) ou caiu (−); a cor continua dizendo se foi bom ou ruim para o resultado. Nenhum valor em reais muda.
> Só o UC-DRE-14 muda de texto; os demais não foram reexecutados.

> ℹ️ **`last_run` 2026-12-25 → 2026-12-28 (G-6) — menu por ramo ([#13490](https://github.com/wagnerra23/oimpresso.com/pull/13490)).**
> Em `Index.tsx`, a ação "Exportar CSV" passou para a lista `acoesDaTela`, usada pelas abas e pelo `AcoesDaTela`: mesmo rótulo, mesma rota, mesmo mês.
> Nenhum handler, prop ou cálculo mudou. **Nenhum UC foi reexecutado para este bump**: ele registra o trio conferido com a tela nesta data.

> ℹ️ **`last_run` 2026-10-14 → 2026-10-21 (G-6) — aba Custeio (US-FIN-070, [#9716](https://github.com/wagnerra23/oimpresso.com/pull/9716)).**
> Em `Index.tsx` entrou a 4ª aba (`custeio`) no `TabSwitcher`, a prop `custeio` no `only` do reload e o render de `_components/CusteioView.tsx`.
> As abas Demonstrativo, Balanço e Balancete não mudaram de handler, prop, rota, cálculo nem copy. O caso da aba nova é o
> **UC-PCCH-07** em `Modules/Producao/Resources/js/Pages/Producao/Postos/Index.casos.md`, citado por `CusteioRkwContratoTest`.
> **Nenhum UC desta tela foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-09-30 → 2026-10-14 (G-6) — tema escuro, thread 03 do playbook `cowork-inbox/tema-escuro`: o que mudou na tela foi só COR.**
> O [#9318](https://github.com/wagnerra23/oimpresso.com/pull/9318) trocou, em `Index.tsx`, `_components/BalanceteView.tsx` e `_components/BalancoView.tsx`, as cores inline da caixa de aviso por tokens que
> acompanham o tema (`--color-warning-soft`, `--color-warning`, `--color-foreground`). Zero handler, prop, rota, cálculo ou copy alterado.
> **Nenhum UC foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-09-23 → 2026-09-30 (G-6) — thread 10 do playbook `cowork-inbox/financeiro`: o que mudou na tela foi só FORMA.**
> O [#8238](https://github.com/wagnerra23/oimpresso.com/pull/8238) acrescentou `font-mono` ao `className` das 3 células da coluna Conta
> (linha de seção, item e subtotal) em `Index.tsx`. Zero handler, prop, rota, cálculo, formatador ou copy alterado
> (verificado: o diff contra `origin/main` tem 3 linhas, todas de `className`). Nenhum UC abaixo cita a fonte da coluna.
> **Nenhum UC foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*, mesmo tratamento das entradas abaixo.

> ℹ️ **`last_run` 2026-09-11 → 2026-09-23 (G-6) — FIN-1: o que mudou na tela foi só FORMA.**
> O [#7767](https://github.com/wagnerra23/oimpresso.com/pull/7767) trocou em `Index.tsx` a paleta fixa (`stone-*`/`emerald-*`/`rose-*`/`bg-white`)
> pelos tokens do tema, o rótulo do primário ("Novo lançamento" → "Novo título") e o do export ("Exportar PDF" → "PDF" com ícone).
> Zero handler, prop, rota, cálculo ou formatador alterado (nenhuma linha com `brl`/`toFixed`/`pct_rl`/`delta_pct` fora de `className`).
> Nenhum UC abaixo cita esses rótulos ou cores; o UC-DRE-04 (períodos desativados) segue igual. **Nenhum UC foi reexecutado**:
> o bump registra *trio reconciliado com a tela nesta data*, mesmo tratamento das entradas abaixo.

> ℹ️ **`last_run` 2026-08-17 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- resources/js/Pages/Financeiro/Dre/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de uso — /financeiro/dre

> **Status:** ✅ passa (prova no manifesto) · 🧪 prova existe mas o `it()` ainda **não cita o id** (G-2 — corrigir no mesmo PR) · ⬜ sem prova · ❌ quebrou.
>
> Redigido pelo [CC] em 2026-08-17 a partir do charter da tela + do protótipo Cowork. Regra G-2 ([ADR 0264]) respeitada: comportamento **sem teste** fica em **[BACKLOG] sem id** — `UC-*` órfão quebra o `casos-gate`.

Personas: **Wagner [W]** ("deu lucro?") + **Eliana [E]**. Read-only; 3 abas (Demonstrativo · Balanço · Balancete).

## UC-DRE-01 — "Deu lucro este mês?" em <60s
Status: 🧪 (`DreControllerTest` — shape do demonstrativo + subtotais)
Quando Wagner abre o Demonstrativo · Então lê a hierarquia clássica (Receita bruta → Deduções → Receita líquida → Custos → Lucro bruto → Despesas → **Resultado operacional** destacado na última linha).
**Pronto quando:** cada subtotal é a soma exata das linhas acima dele.

## UC-DRE-02 — % RL preserva o sinal
Status: 🧪 (`Modules/Financeiro/Tests/Feature/CasosDeUsoSemProvaContratoTest.php` — dedução, custo e despesa saem negativos do serviço · `tests/js/financeiro-casos-de-uso-sem-prova.test.tsx` — a coluna mostra `-9,3%`)
Dado dedução/custo/despesa (valor negativo) · Quando a coluna % RL calcula · Então mostra `-9,3%` (nunca o módulo). Anti-hook literal do charter.

## UC-DRE-03 — Comparativo com o mês anterior por linha
Status: 🧪 (`DreControllerTest` — coluna prev + Δ%)
Cada linha traz o valor de M-1 e o Δ% com tom semântico (positivo/negativo). Histórico > M-1 é Non-Goal.

## UC-DRE-04 — Períodos não entregues não mentem
Status: 🧪 (`tests/Browser/Financeiro/DreIndexTest.php` — grupo "Período": Mês ativo; Trimestre/Ano/12m desativados com "em breve" no nome acessível)
Só **Mês** funciona; os outros ficam desabilitados, nunca renderizando número inventado.

## UC-DRE-05 — Balanço patrimonial gerencial fecha a equação
Status: 🧪 (`DreBalancoBalanceteTest` — A = P + PL)
Quando abre a aba **Balanço** · Então vê Ativo (bancos + a receber) | Passivo (a pagar) + PL derivado, com o rodapé provando `Ativo = Passivo + PL` e o **banner "Versão gerencial"** obrigatório ([W] 2026-05-21).

## UC-DRE-06 — Balancete soma D = C por natureza
Status: 🧪 (`DreBalancoBalanceteTest` — totais débito/crédito)
Aba **Balancete**: contas do plano com saldo ≠ 0, indentadas por nível, com D/C e total geral; contas sem movimento não aparecem.

## UC-DRE-07 — Troca de aba só re-busca a aba
Status: 🧪 (`DreBalancoBalanceteTest` — partial reload `only: ['aba','balanco','balancete']`; `DreControllerTest` — demonstrativo em `Inertia::defer`)
Trocar de aba não re-carrega o demonstrativo inteiro (D-14). Desde 2026-12-10 o demonstrativo (meta, linhas, margem, top categorias) chega por `Inertia::defer`: a resposta inicial não roda o `montar()`, a tela mostra o esqueleto e o demonstrativo vem numa 2ª request. A troca de aba segue sem pedir essas 4 props, e mantém o mês (`?anchor`) na URL.

## UC-DRE-08 — Tier 0 e read-only
Status: 🧪 (`DreControllerTest` — business_id da session, nunca do query param)
Nenhum `business_id` aceito por querystring ([ADR 0093]); GET não muta; export PDF/Excel não recalcula valor.

## UC-DRE-10 — Ver outro mês sem sair da tela
Status: 🧪 (`tests/Browser/Financeiro/DreIndexTest.php` — "Ver o mês anterior" troca `?anchor` e os links de PDF/Excel exportam o mesmo mês)
Dado o Demonstrativo de um mês · Quando a Eliana clica na seta de mês anterior · Então a tela mostra o mês anterior (`?anchor=YYYY-MM`, já aceito pelo controller e coberto no UC-DRE-03), comparado com o mês antes dele · e PDF, Excel e CSV exportam esse mesmo mês, não o corrente · A seta de mês seguinte fica desativada no mês atual, e "Voltar ao mês atual" aparece fora dele · Mês sem lançamento nos dois meses mostra o aviso com "Ver <mês anterior>" e "Lançar título". Nenhum valor é recalculado na tela: o mês só muda o parâmetro que o `DreService::montar()` já recebia.

## Backlog de casos (sem id)
- **[BACKLOG] Export PDF/Excel bate com a tela** — `DreExport`/`pdf/dre.blade.php` devolvem os mesmos números do demonstrativo exibido.
- **[BACKLOG] Meta de margem 12%** — card inferior compara margem com a meta hardcode F1 (config por tenant é backlog).

## UC-DRE-09 — Devolução em Deduções e parcela de agrupamento fora `[valor]`
Status: 🧪 (`DevolucaoSetoresOnda4Test` — `tests/Feature/Domain/Devolucao/`, lane Domain · Pest)
Dado uma venda de 1.500,00 (título no plano 3.1.01.001) e uma devolução de 250,00 com a escolha "abater" · Quando a devolução gera a parcela a pagar e o Financeiro agrupa as duas (parcela nova de 1.250,00) · Então o DRE do mês mostra Receita bruta 1.500,00, (−) Deduções −250,00 e Receita líquida 1.250,00 · A parcela nova do agrupamento (`origem_chave` agrupamento:…) não entra no DRE, no balancete nem no movimento do mês: ela só junta valores que já contaram · A parcela a pagar da devolução nasce no plano de Deduções (linha `deducoes` do de-para, senão o primeiro 3.1.02.* de receita; Lei 6.404 art. 187) — só para as parcelas criadas de 2026-12-09 em diante; nada antigo é reclassificado · Lido como a outra empresa, nada disso aparece.

## UC-DRE-11 — ICMS-ST cobrado do cliente não é receita `[valor]`
Status: 🧪 (`IcmsStForaDaReceitaContratoTest`, lane Financeiro · Pest)
Dado uma venda de 1.132,00, sendo 132,00 de ICMS-ST, numa empresa que não desligou a regra D9 (ligada por padrão para todas, ADR 0482 e 0513) · Quando a Eliana abre o DRE do mês · Então a Receita bruta é 1.000,00, com a linha "(−) ICMS-ST cobrado do cliente" de −132,00, e o título a receber continua 1.132,00 · Em parcelas, o ST sai uma vez só · Só na empresa em que a regra foi desligada a Receita bruta volta a 1.132,00 · Lido como a outra empresa, nada disso aparece.

## UC-DRE-12 — O mês deu lucro, e cada subtotal mostra o caminho `[valor]`
Status: 🧪 (`DreMicroPequenaContratoTest` — caso 1 do documento "DRE por porte")
Dado receita de 20.000,00, deduções de 500,00, custos de 8.000,00 e despesas de 6.500,00 · Quando o dono abre o Demonstrativo do mês · Então lê Receita líquida 19.500,00, Lucro bruto 11.500,00 e Resultado operacional 5.000,00 · Nada da outra empresa aparece · Sem a permissão de relatórios, a rota recusa.

## UC-DRE-13 — Tirar a compra de "Despesas (a classificar)" `[valor]`
Status: 🧪 (`DreMicroPequenaContratoTest` — caso 2)
Dado 8.000,00 de compra em "Despesas (a classificar)" · Quando troca o plano de contas de todas de uma vez para uma conta de custo · Então o Lucro bruto vai de 19.500,00 para 11.500,00 e o Resultado operacional segue em 5.000,00 · Mais de 500 contas de uma vez são recusadas, e nada muda.

## UC-DRE-14 — A variação aponta a despesa, e o arquivo traz o mês da tela `[valor]`
Status: 🧪 (`DreMicroPequenaContratoTest` — caso 4)
Dado receita líquida de 40.000,00 para 42.000,00 e despesas de 10.000,00 para 13.000,00 · Quando compara com o mês anterior · Então a receita varia 5% e a despesa +30%, em vermelho, porque piora o resultado · E a despesa que cai de 13.000,00 para 10.000,00 sai com sinal negativo, em verde · E a tela, o PDF, o Excel e o CSV trazem o mesmo sinal · PDF, Excel e CSV trazem o mês da tela, mesmo que o mês corrente seja outro.

## Trilha do tempo
- 2026-08-17 · [CC] criado no espelho Cowork (leva 1). A tela é `canon_source` do protótipo, tem 2 arquivos de teste e **não tinha `casos.md`**.

- 2026-12-09 · [W+C] revalidado (bump `last_run`): a barra de abas do Financeiro saiu da linha do título
  para uma linha própria (`FinanceiroAbas` no `below` do PageHeader, PR #12170), com as abas que cabem
  no espaço e o resto no `⋯`. Só o chrome do header mudou — botões, filtros, dados e cálculo intocados;
  nenhum UC desta tela fala da barra de abas, então nenhum muda de status.

- 2026-12-10 · [CC] QA da tela (regrade, meta 97,5): demonstrativo em `Inertia::defer` com esqueleto
  (UC-DRE-07 ganha a prova do defer); navegação de mês com export do mesmo mês (UC-DRE-10, novo);
  UC-DRE-04 sai do backlog com prova no Browser test; tabela com legenda e cabeçalhos de linha/coluna;
  números em pt-BR ("-1.234,00", "12,5%"; antes "- 1.234,00" e "12.5%"); Δ "—" quando o mês anterior
  é zero; aviso de plano de contas no Alert do DS, apontando para `/financeiro/plano-contas`
  (antes `/financeiro/categorias`). Valores e cálculo intocados. Testes alterados/criados não rodados
  (CT 100/CI only).

- 2026-12-11 · [CC] Aviso "sem mapping" reescrito: dizia "ajuste os códigos no plano de contas" e linkava
  `/financeiro/plano-contas`, que é tela só de consulta (o dono não consegue ajustar nada lá). O aviso agora
  explica que a DRE usa a conta do plano escolhida em cada lançamento e leva a `/financeiro/unificado`
  ("Classificar os lançamentos"), onde a conta do plano é escolhida por lançamento ou em lote — é o
  `fin_titulos.plano_conta_id` que o `DreService::detectarSemMapping` lê. Sem UC com id afetado; valores intocados.

[ADR 0264]: ../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
