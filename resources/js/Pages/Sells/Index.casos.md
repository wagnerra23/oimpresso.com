---
id: resources-js-pages-sells-index-casos
casos: Lista de vendas · /sells
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2027-01-02"
---

<!-- REVALIDAÇÃO 2027-01-02 (G-6): o nome do cliente cabe numa linha no notebook, e no celular cada venda vira um cartão (UC-SIDX-50, novo). Nenhum dado, filtro ou total muda. Os testes da lista foram reexecutados e passam. -->
<!-- REVALIDAÇÃO 2027-01-01 (G-6): a lista diz a quantidade na unidade do item, e a bonificação sai como "Bonificação", sem pendência (UC-SIDX-48, novo); a gaveta explica o desconto do item (UC-SH-36, novo). Os testes da lista e da gaveta foram reexecutados e passam. -->
<!-- REVALIDAÇÃO 2026-12-31 (G-6): na gaveta, a bonificação deixa de aparecer como "A receber" e a devolução por acertar aparece junto do saldo (UC-VSHOW-49, em `Show.casos.md`). Lista, filtros e totais não mudam. -->

<!-- REVALIDAÇÃO 2026-12-28 (G-6), 2ª: vencer hoje deixa de contar como vencida (UC-SIDX-24, novo). Na gaveta, a venda só de serviço oferece só NFS-e (UC-VSHOW-35, em `Show.casos.md`). Os outros UCs não mudam de texto. -->
<!-- REVALIDAÇÃO 2026-12-29 (G-6): na gaveta, o "Receber" da venda em parcelas propõe o valor da parcela que vai receber, com ou sem a chave `crediario`, diz qual parcela é (UC-SH-30) e trava com aviso o valor acima dela (UC-SH-31).
     Venda sem parcelas, multa e juros e a baixa do Financeiro não mudam. -->
<!-- REVALIDAÇÃO 2026-12-31 (G-6), gaveta: a lista "Pronto para faturar" diz o mesmo que os botões de emitir (UC-SH-35, novo; UC-SH-10, 12, 13, 14 e 17 ajustados), quem decide a natureza é a empresa (UC-NFTR-32),
     o topo e os botões cabem no celular (UC-SIDX-17), e a dica "Clique em Emitir" some com a prévia aberta (UC-VSHOW-46, em `Show.casos.md`). A lista de vendas, os filtros e os valores não mudam. -->

<!-- REVALIDAÇÃO 2026-12-28 (G-6): "PIX hoje" e a coluna Pagamento contam também o que entrou só pelo Financeiro (UC-SH-25); a apresentação, a mensagem e o PDF do resumo dizem a empresa, quem vendeu e a forma pelo nome
     (UC-SH-26); "Criar OS" só para quem trabalha com OS (UC-SH-28); "Atendido por" alinhado na linha (UC-SH-29). Faturado, a receber, filtros e o texto dos UCs anteriores não mudam. -->

<!-- REVALIDAÇÃO 2026-12-25 (G-6): o link da OS na coluna Origem abre a própria OS da oficina (UC-VSHOW-32, em `Show.casos.md`), e não mais o quadro. Lista, filtros e totais não mudam. -->

<!-- REVALIDAÇÃO 2026-12-24 (G-6): a gaveta (`SaleSheet.tsx`), com a chave `cupom_de_presente` ligada, o menu Imprimir ganha "Cupom de presente" (UC-TROCP-03, em `SellReturn/Presente.casos.md`).
     Desligada, o menu é o de antes. Nenhum UC muda de texto ou de status. -->

<!-- REVALIDAÇÃO 2026-12-21 (G-6), 2ª: o link `/sells?open=ID` aceita `&aba=` e a venda abre nessa aba. Quem usa é o
"Abrir a venda" da nota recusada, que manda emitir pela aba Fiscal. Sem `aba`, ou com aba que não existe, abre em
Itens, como antes; pela lista também. Entra no UC-SIDX-17. Dados, filtros e valores não mudam. -->

<!-- REVALIDAÇÃO 2026-12-21 (G-6): "hoje" passou a ser o dia local em toda a tela. O KPI "Faturado hoje", a data
sugerida no pagamento (linha, diálogo e gaveta), os dias de atraso da cobrança, o vencimento sugerido na cobrança nova
e a competência da prévia da NFS-e usavam o dia em UTC, que das 21h à meia-noite de Brasília já é o seguinte. Agora
usam `hojeLocal`, a função que a visão "Hoje" já usava. Nasce UC-SIDX-18. Endpoint, valores e filtros não mudam. -->

<!-- REVALIDAÇÃO 2026-12-18 (G-6), 3ª: na aba Pagamento, o resumo e o título do Financeiro viraram um cartão só
([L] 2026-12-18). O título não repete Total e Saldo do resumo: mostra o vencimento (ou a data em que foi recebido),
a situação e o "Receber". O recebido e o em aberto do Financeiro só aparecem quando discordam da venda. Endpoint,
baixa e regras não mudam; UC-SH-15 ganha a prova do cartão único e do aviso de divergência no Vitest. -->

<!-- REVALIDAÇÃO 2026-12-18 (G-6), 2ª: o a receber com o "Receber" saiu de cima das abas e foi para a aba
Pagamento, logo abaixo do resumo Total/Pago/Saldo. Recebeu pelo "Receber", a gaveta relê a venda e o resumo mostra
o pago (antes o resumo ficava com o saldo velho até reabrir a gaveta). Endpoint e baixa do Financeiro não mudam;
UC-SH-15 ganha a prova do lugar e da releitura no Vitest `sells-sale-sheet-abas`. -->

<!-- REVALIDAÇÃO 2026-12-18 (G-6): na gaveta, o checklist "Pronto para faturar" saiu de cima das abas e foi
para a aba Fiscal, antes das emissões ([L] 2026-12-18): ali ele empurrava as abas para baixo da dobra, e o
protótipo não tem bloco entre a produção e as abas. O a receber com o "Receber" segue acima das abas até o PR
seguinte levá-lo à aba Pagamento. Endpoint, dados e regras não mudam; UC-SH-10 ganha a prova do lugar no Vitest
`sells-sale-sheet-abas`, que passa a rodar no CI. -->

<!-- REVALIDAÇÃO 2026-12-18 (G-6): `Index.tsx` e `SellsTabelaUnificada.tsx` mudaram só na forma, no PR #12726.
O filtro de data em uso virou um chip ao lado de "Filtros avançados", e a faixa larga ficou só para o filtro antigo
que esconde vendas novas (bug de 2026-05-18; `SellsFilterHintStaleTest`). A pílula fiscal e a "Faturada" usam
os tokens do DS. A coluna Pagamento diz "Sem pagamento" e mostra o prazo por extenso só quando há vencimento
(Vitest `sells-index-prazo-pagamento`). Nenhum UC desta lista muda de comportamento: pílulas de status,
filtros, totais, gaveta e permissões seguem como estavam. -->

<!-- REVALIDAÇÃO 2026-12-15 (G-6), 2ª: `SaleSheet.tsx` reescrita na forma do protótipo (cabeçalho, painel Etapa,
abas Itens/Fiscal/Pagamento/Timeline/✦ IA, itens em cartões com lápis para o Editar) e `SaleTimeline.tsx` ganhou a
variante "linha". Dados, ações e valores não mudam: o total continua o `final_total` do backend e as ações de etapa
seguem pelo mesmo endpoint. UC-SIDX-11 reexecutado (Vitest verde); nasce UC-SIDX-17. -->

<!-- REVALIDAÇÃO 2026-12-15 (G-6): o endpoint das ações de etapa (`SaleFsmActionController::actions`) passou a
devolver o processo e a trilha de etapas, e `FsmActionPanel.tsx` ganhou a variante "etapa" (ainda sem uso; o layout
lista segue na gaveta e no Repair/Show). Nada muda na tela; nasce UC-SIDX-16. -->

<!-- REVALIDAÇÃO 2026-12-07 (G-6): `Index.tsx` mudou só num comentário (renumeração UC-SIDX-09 → UC-SIDX-10,
id repetido). `SellsTabelaUnificada.tsx` ganhou caption, scope e aria-busy (UC-SIDX-12) e `SaleSheet.tsx` o título
da gaveta durante a carga (UC-SIDX-11): nenhum dado, filtro, ação ou valor muda, então os demais UCs mantêm o status. -->

<!-- REVALIDAÇÃO 2026-12-03 (G-6, ADR 0465 onda 1 passo 4): `SellsTabelaUnificada.tsx` só trocou o link
do item "Devolução" das ações da venda de `/sell-return/add/{id}` para `/vendas/devolucoes/venda/{id}` (UC-S11,
coberto pelo e2e `sells-venda-balcao.spec.ts`). Nenhum outro UC desta tela muda. -->

> ℹ️ **`last_run` segue 2026-11-21 (G-6), onda 4 da paridade com o protótipo: cabeçalho e linha de filtros.** A
> busca ⌘K voltou ao cabeçalho; na linha de filtros entrou o campo de busca do protótipo, ligado ao mesmo `q` que a paleta
> já usava; a Visão passou para logo depois do Foco, com o mesmo desenho dele (rótulo + segmentos, sem ícones). Nenhum UC
> desta tela trata da busca nem da ordem dos controles; nenhum foi reexecutado. O bump registra a reconciliação do trio.

> ℹ️ **`last_run` segue 2026-11-21 (G-6), onda 3 da paridade com o protótipo.** O card "PIX hoje" ganhou a barra
> da fatia PIX e o "/ faturado" ao lado do valor (mesma conta que o subtítulo já fazia), e o menu ⋮ "Ações da venda" saiu
> da célula de Status para uma coluna própria no fim da linha. UC-S11 e UC-SIDX-08 acham o menu pelo nome "Ações da
> venda", que não mudou; o UC-SIDX-08 foi reexecutado (Vitest, 4/4 verdes) e o UC-S11 roda no e2e do PR.

> ℹ️ **`last_run` segue 2026-11-21 (G-6), onda 2 da paridade com o protótipo: só layout da tabela.** Saiu a moldura
> `.os-table-wrap` duplicada em volta da tabela (ela ficava 24px recuada em relação aos KPIs) e a célula ganhou o respiro
> do protótipo (10px 12px). Nenhum UC desta tela trata de alinhamento ou espaçamento; nenhum foi reexecutado por causa
> disso. O bump registra a reconciliação do trio nesta data, não um re-run.

> ℹ️ **`last_run` 2026-11-05 → 2026-11-21 (G-6), onda 1 da paridade com o protótipo: só cor.** O número da venda passou
> a usar a cor do texto (era cor fixa do tema claro) e o avatar do vendedor ganhou os 4 tons do protótipo (as classes
> `vd-av-a..f` não tinham estilo). Nenhum UC desta tela trata de cor; nenhum foi reexecutado por causa disso. O bump
> registra a reconciliação do trio nesta data, não um re-run.

> ℹ️ **`last_run` 2026-11-04 → 2026-11-05 (G-6): só a fileira de KPIs mudou de largura.** Os 5 KPIs ficam numa linha
> a 1280px (decisão [W] 2026-11-05), e o detalhamento por origem do Faturado hoje passa a 1 item por linha. Nenhum UC desta
> tela trata dos KPIs, então nenhum foi reexecutado; o bump registra a reconciliação do trio nesta data.

> ℹ️ **`last_run` 2026-10-29 → 2026-11-04 (G-6): a tela mudou de LAYOUT, não de comportamento dos UCs.**
> O PR-1d da Onda 1 de Sells moveu blocos do `Index.tsx`: as pílulas ficaram sozinhas na linha; Foco, visão salva, Visão,
> Filtros e busca desceram para a linha de baixo; Imprimir caixa e o menu Visões subiram para o cabeçalho (o link
> "Rascunhos" do UC-SIDX-04 continua no menu Visões). Nenhum UC desta tela trata dos KPIs, e nenhum foi reexecutado por
> causa disso; o UC-SIDX-07 (mesmo dia, PR-1c) tem prova própria na lane do Sells. O bump registra que o trio foi
> reconciliado com a tela nesta data, não um re-run.

> ℹ️ **`last_run` 2026-09-06 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- resources/js/Pages/Sells/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de Uso & Aceite — Lista de vendas

> Tela P0 (mandato ONDAS-QUALIDADE Q2). `Status: ✅` só com veredito `pass` no manifesto G-7.
>
> **Status:** ✅ passa (com prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.
>
> ℹ️ **`last_run` 2026-07-03 → 2026-08-10 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` foi o **bloco de comentário das linhas 53-60**: ele citava
> `Pages/Jana/components/JanaCockpitV2.tsx` como consumidor, e 7 docs canon leram aquela citação
> como prova de consumo — o arquivo tinha 0 imports e foi removido. Zero JSX, zero handler, zero
> prop alterada; nenhum UC desta tela foi reexecutado nem revalidado. O bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run.

> ℹ️ **`last_run` 2026-08-10 → 2026-08-25 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx e os dois componentes de impressao` foi **comentário de ponteiro de design**: a linha citava um
> caminho de protótipo que não existe mais no repo, e passou a citar o vivo (ou a declarar a
> ausência com data). Zero JSX, zero handler, zero prop, zero copy alterada — `git diff --numstat`
> do PR não tem uma linha sequer fora de comentário. **Nenhum UC desta tela foi reexecutado nem
> revalidado**; o bump é o que o campo significa na prática (*trio reconciliado com a tela nesta
> data*), não afirmação de re-run.
---

> ℹ️ **`last_run` 2026-08-25 → 2026-09-06 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` (+ `_components/FiscalSection.tsx` e `_components/SaleAiPanel.tsx`) foi o atributo **`data-contract="<id>"`** no elemento raiz de
> região (menu-visoes · foco-comissao · saved-tree, mais drawer-fiscal e painel-ia nos componentes) — a âncora estável que o `<tela>.map.json` declara em `vivo.ancora`
> (`scripts/governance/design-code-map-check.mjs`). Atributo inerte: nenhum CSS o seleciona
> nestas telas (`grep -rn 'data-contract' resources/css/` → só `.arq-page [data-contract=abas|cabecalho]`)
> e nenhum JS de runtime o lê. Zero JSX estrutural, zero handler, zero prop, zero copy alterada.
> **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo significa na
> prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run.
## UC-S10 · Abrir a lista e enxergar a cobrança num relance
- **Persona:** Larissa / Kamila — "quem está devendo?" sem montar relatório.
- **Aceite:** Dado a tela carregada · Então o título **Vendas** renderiza e as pílulas de status por pagamento aparecem (default **Todas**; pagas/a-receber derivadas de `payment_status`).
- **Teste:** `e2e/sells-index.spec.ts` (Playwright, harness G-3 e2e-gate).
- **Status: 🧪** — prova parcial (rebaixado de verde por G-7 até o manifesto regravar).
- **Nota 🧪 (2026-06-22):** a prova no manifesto (`scripts/casos-test-results.json`, `ran_at: 2026-06-11`) ficou stale após a mudança de navegação de hoje (link "Caixa do dia" no dropdown Visões). O comportamento de UC-S10 (título **Vendas** + pílulas de pagamento) **não** foi tocado — o E2E `sells-index.spec.ts` segue passando no CI. Volta a verde quando `npm run e2e:check` + `npm run casos:results` regravarem o manifesto. Sem fingir prova, sem `casos:baseline:write`.

---

## UC-S11 · Da lista, iniciar a devolução de uma venda
- **Persona:** Larissa / caixa — cliente traz a peça de volta; iniciar o retorno pro estoque a partir da própria linha da venda, sem procurar outra tela.
- **Aceite:** Dado a lista carregada com ≥1 venda · Quando abro o menu **Ações da venda** (⋮) da linha e clico **Devolução** · Então o item aponta pra `/vendas/devolucoes/venda/{id}` (registro das ocorrências daquela venda → retorno pro estoque; ADR 0465, onda 1 passo 4 — até 2026-12-03 era `/sell-return/add/{id}`, que agora só redireciona). · E o clique abre por **visita Inertia** (`X-Inertia`), caindo na tela React `SellReturn/Ocorrencias/Registrar` sem recarregar a página.
- **Teste:** `e2e/sells-venda-balcao.spec.ts` (Playwright, harness G-3 e2e-gate) — roda após UC-S01 (que cria uma venda real, garantindo ≥1 linha na lista) e assere o menu ⋮ + o destino da Devolução por role/nome (L-24, sem classe CSS).
- **Regressão que defende:** o menu de Ações por linha existia (commit `d6f4dddcdc`) e sumiu no rewrite Cowork #1032 — drift que deixou a lista React sem o ponto de entrada da devolução (incidente 2026-07-01). Este UC + teste tornam a remoção uma **falha de CI**, não um sumiço silencioso. Refs: #3488 · #3494 · #3499 · [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md).
- **Status: 🧪** — spec escrito e defendido pelo e2e-gate; volta a ✅ quando `npm run e2e:check` + `npm run casos:results` regravarem o manifesto (G-7, sem fingir prova).

---

## UC-S12 · Da lista, ver que a venda já teve devolução (setinha de retorno)
- **Persona:** Larissa / Guilherme — depois de devolver uma peça, reconhecer num relance, na própria lista, que aquela venda teve retorno — sem abrir a venda pra descobrir.
- **Aceite:** Dado que existe uma transação `sell_return` apontando pra uma venda (`return_parent_id = venda.id AND type = 'sell_return'`) · Quando a lista carrega · Então o payload `/sells-list-json` traz `has_return: true` pra essa venda e o frontend desenha o badge de retorno (`vd-return-flag`, ícone `Undo2`, tooltip "Venda com devolução") ao lado do `#invoice`; vendas sem retorno vêm `has_return: false` e sem badge.
- **Teste:** `tests/Feature/Sells/SellsIndexCoworkPayloadTest.php` (Pest, harness G-2/casos-gate) — assere `has_return` no payload de `inertiaList` ancorado no critério canônico `return_parent_id + type='sell_return'` (o mesmo do JOIN `SR` em `TransactionUtil::getSellsCurrentFy`, L-24 sem classe CSS) + o render do badge em `SellsTabelaUnificada.tsx`.
- **Regressão que defende:** a "setinha de retorno" existia no Blade legado (`SellController@index` → `return_exists`, `fa-undo`) e sumiu no rewrite Cowork #1032 — o payload React nunca selecionava `return_exists`, então a lista mostrava a venda devolvida como normal (incidente 2026-07-03, reportado por Guilherme @ biz=4 ROTA LIVRE). Este UC + teste tornam a remoção da subquery/badge uma **falha de CI**. Ref: [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md).
- **Status: 🧪** — teste de contrato escrito; volta a ✅ quando `npm run casos:results` regravar o manifesto (G-7, sem fingir prova).

---

## UC-SDEV-01 · Na lista, a venda devolvida em parte mostra "2 de 3" e a devolvida inteira mostra "Devolvida" `[must]`
- **Origem:** pedido P-032 (processo "Devolução, troca e garantia" de Fluxos: devolução total ou parcial). Detalha o UC-S12.
- **Persona:** Larissa / Guilherme — saber na lista, sem abrir a venda, se a devolução foi de tudo ou de uma parte.
- **Aceite:** Dado uma venda de 3 unidades (2 + 1) com devolução · Quando 2 já voltaram · Então o Status mostra "Devolução parcial · 2 de 3" · E quando as 3 voltaram, "Devolvida"; o ícone do UC-S12 continua no número.
- **Dados da lista:** `devolucao` = `{devolvida, vendida, total}` no `/sells-list-json`, somando `quantity` e `quantity_returned` (acumulado que `addSellReturn` grava) das linhas da venda, só para venda com devolução e só da mesma empresa. Leitura: não mexe em valor nem estoque.
- **Teste:** `tests/Feature/Sells/SellsIndexTenantContratoTest.php` — `UC-SDEV-01` (lane `PHP / Pest (Sells · MySQL)`).
- **Regressão que defende:** a lista tratar devolução parcial como venda devolvida (ou o contrário).
- **Status: 🧪**

## UC-SDEV-02 · Sem devolução da própria empresa, nada de situação de devolução `[T0]` `[must]`
- **Aceite:** Dado uma venda sem devolução (mesmo com quantidade devolvida gravada na linha) · Então `devolucao` vem `null` · E uma devolução de OUTRA empresa apontando para a venda também não acende.
- **Teste:** `tests/Feature/Sells/SellsIndexTenantContratoTest.php` — `UC-SDEV-02 [T0]`.
- **Regressão que defende:** devolução de outra empresa aparecendo na lista (ADR 0093).
- **Status: 🧪**

---

## UC-SIDX-01 · O indicador de devolução só conta devoluções DO MESMO business `[T0]` `[must]`
- **Persona:** Larissa @ ROTA LIVRE (biz=4) — a lista dela não pode reagir a dado de outro tenant.
- **Como usa:** abre `/sells`. Cada linha mostra (ou não) o indicador de retorno. O que decide isso é o payload `has_return` de `/sells-list-json`.
- **Aceite:** Dado uma venda `final` do business A · E uma transação `type='sell_return'` de **outro** business cujo `return_parent_id` aponta pra essa venda · Quando o payload da lista de A é montado · Então a linha vem com `has_return` **falso** — a derivação considera apenas devoluções do próprio tenant.
- **Âncora de contrato (2 fontes):** `CU-SELL-32` do [SDD §6.3](../../../../memory/requisitos/Sells/SDD-tela-venda-v1.0.md) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) (multi-tenant Tier 0). O critério canônico de devolução (`return_parent_id` + `type='sell_return'`) é o mesmo de UC-S12 — este UC acrescenta a dimensão de **tenant**, que o UC-S12 não afirma.
- **Teste:** `tests/Feature/Sells/SellsIndexTenantContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`).
- **Regressão que defende:** a derivação de `has_return` é uma **subquery crua** (`SellController@inertiaList`) e o irmão legado é um `leftjoin('transactions as SR', …)` (`TransactionUtil::getSellsCurrentFy`) — **nenhum dos dois filtra `business_id`**, e `App\Transaction` não tem global scope. Medido 2026-07-27 (`grep -n "return_parent_id" app/Http/Controllers/SellController.php app/Utils/TransactionUtil.php` + `grep -n "addGlobalScope" app/Transaction.php` = 0). Sem este UC, escopar (ou re-desescopar) a subquery é mudança silenciosa.
- **Limite honesto:** `return_parent_id` não é controlado pelo usuário no fluxo normal → **não há vazamento provado**; o que está medido é a **ausência do escopo** (defesa em profundidade), não uma exploração. Ver [SDD §9 D-1](../../../../memory/requisitos/Sells/SDD-tela-venda-v1.0.md).
- **Força do veredito:** lane `PHP / Pest (Sells · MySQL)` — **advisory**: reprova visível, **não bloqueia merge** (fora do `governance/required-checks-baseline.json`).
- **Status: ⬜** — contrato nasce neste PR; **0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (Sells · MySQL)**.

---

## UC-SIDX-02 · O totalizador de dinheiro do rodapé não soma venda de outro business `[V0]` `[T0]` `[must]`
- **Persona:** Kamila / Larissa — lê o total do rodapé pra saber quanto o filtro corrente representa. É número de dinheiro na tela.
- **Como usa:** abre `/sells` e lê o somatório do rodapé (`sum_final_total` / `sum_total_paid`).
- **Aceite:** Dado uma venda `final` de valor conhecido no business B · Quando o operador do business A carrega `/sells-list-json` · Então o somatório de A **não** varia por causa dela — o agregado herda o mesmo escopo `business_id` da query das linhas.
- **⚠️ O que este UC deliberadamente NÃO afirma:** que o somatório seja igual à soma das linhas **retornadas**. Medido no fonte (`SellController@inertiaList`): o agregado sai de uma `$totalsQuery` **separada**, sem o `limit` da listagem — logo cobre o conjunto filtrado inteiro, não a página. Afirmar "soma == linhas visíveis" produziria **falso-vermelho contra comportamento correto**; o contrato real é o **escopo**, não a paginação.
- **Âncora de contrato (2 fontes):** `CU-SELL-33` do [SDD §6.3](../../../../memory/requisitos/Sells/SDD-tela-venda-v1.0.md) · **REGRA MESTRE valor/estoque** ([proibicoes.md](../../../../memory/proibicoes.md)) — total exibido ao operador é valor · reforçado por [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Sells/SellsIndexTenantContratoTest.php` (Pest, mesma lane).
- **O que o assert mede:** o **comportamento** (o agregado não se move quando existe venda alheia), não o nome da chave — o teste localiza o somatório e compara **valor antes → depois**, do jeito que a REGRA MESTRE pede.
- **Força do veredito:** lane `PHP / Pest (Sells · MySQL)` — **advisory**.
- **Status: ⬜** — contrato nasce neste PR; **0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (Sells · MySQL)**.

---

## UC-SIDX-03 · Filtro de período até um dia inclui as vendas desse dia inteiro `[V0]` `[must]`
- **Persona:** Kamila / Larissa — escolhe "Dia" (ou um período que termina hoje) pra conferir o que vendeu.
- **Como usa:** abre `/sells`, escolhe o preset **Dia** ou um **Personalizado** com data final, e lê a lista e o rodapé.
- **Aceite:** Dado uma venda `final` às 14:30 de um dia D · Quando o filtro vai de D até D · Então a venda aparece na lista e entra no totalizador · E uma venda à 00:00:00 de D+1 continua fora · E um `date_to` que já traz hora é respeitado como veio.
- **Âncora de contrato:** o `SellsDateFilter` manda `date_to` só com a data (`computePresetRange` → `yyyy-MM-dd`, e o `<input type="date">` do Personalizado) — o período escolhido pelo operador é um dia de calendário, não um instante · **REGRA MESTRE valor/estoque** ([proibicoes.md](../../../../memory/proibicoes.md)) — o totalizador da janela é valor na tela.
- **Teste:** `tests/Feature/Sells/SellsIndexFiltroDataFimContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`).
- **O que o assert mede:** a linha da venda na lista e `totals.count`/`sum_final_total` da janela (antes do conserto: fora · 0 · 0; depois: dentro · 1 · 150), mais a borda superior com controle positivo.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane PHP / Pest (Sells · MySQL).

---

## UC-SIDX-04 · A pílula "Rascunhos" mostra só os rascunhos do business, no recorte da permissão `[T0]` `[must]`
- **Persona:** Larissa (ROTA LIVRE) — deixa a venda pela metade quando o telefone toca e volta pra ela pela consulta de vendas.
- **Como usa:** abre `/sells`, clica a pílula **Rascunhos** (ou chega por `/sells?pill=rascunho`, link do menu Visões), e na linha usa **Continuar venda**, **Imprimir** ou **Excluir rascunho**; clicar a linha abre o drawer com o selo "Rascunho", sem "Receber" e sem "Devolução".
- **Aceite:** Dado rascunhos de dois vendedores, uma cotação, uma venda final e um rascunho de outra empresa · Quando a lista pede `status=draft` · Então volta só rascunho comum (`status=draft`, `sub_status` nulo) do business; cotação, venda final e outra empresa nunca aparecem · E com só `draft.view_own` cada vendedor vê o dele · E sem `draft.view_all` nem `draft.view_own` o pedido é 403 e o contador da pílula vem nulo (a pílula some).
- **Âncora de contrato:** US-SELL-060 aceite 2 (escopo `business_id`) e 3 (só `status = draft`; cotação é tela própria, US-SELL-061) · CU-SELL-08 do [SDD](../../../../memory/requisitos/Sells/SDD-tela-venda-v1.0.md) · o rascunho é o 1º estágio do pipeline da venda (`quote_draft`, `InitialStageResolver`, [ADR 0143](../../../../memory/decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md)) · decisão [W] 2026-10-19 (pedido da ROTA LIVRE: "era para estar junta na consulta de vendas").
- **Teste:** `tests/Feature/Sells/SellsIndexRascunhosContratoTest.php` — `UC-SIDX-04 [T0] a pílula Rascunhos traz só rascunho comum do business…` (lane `PHP / Pest (Sells · MySQL)`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane PHP / Pest (Sells · MySQL).

---

## UC-SIDX-05 · Rascunho não entra nas vendas finais nem nos totais de faturado `[V0]` `[T0]` `[must]`
- **Persona:** Larissa / Kamila — leem "Faturado hoje", "A receber" e o rodapé; rascunho não é dinheiro vendido.
- **Aceite:** Dado um rascunho de valor conhecido criado no business · Quando a consulta carrega sem a pílula Rascunhos · Então a lista e o totalizador (`totals`) continuam só com venda final (o valor não se move) · E o contador da pílula sobe exatamente 1 com um rascunho comum do business, e não se move com cotação nem com rascunho de outra empresa. No front, os KPIs derivam só das vendas finais (lista à parte para rascunhos — inclusive quando a tela abre direto em `?pill=rascunho`).
- **Âncora de contrato:** decisão [W] 2026-10-19 ("os totais de faturado continuam só com venda final") · **REGRA MESTRE valor/estoque** ([proibicoes.md](../../../../memory/proibicoes.md)) — total exibido é valor · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Sells/SellsIndexRascunhosContratoTest.php` — `UC-SIDX-05 [V0] [T0] rascunho não entra na lista nem nos totais…` (mede `sum_final_total` antes→depois e o contador por delta).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane PHP / Pest (Sells · MySQL).

---

## UC-SIDX-06 · Totais do filtro abaixo da lista, com os números do servidor `[V0]` `[must]`
- **Persona:** Larissa / Wagner — "quanto vendi neste período e quanto falta receber?" sem somar linha por linha nem montar relatório; no Delphi o total ficava ao pé do grid.
- **Como usa:** filtra por período, busca ou pílula Paga/Pendente e lê, abaixo da lista, a quantidade de vendas, o **Pago**, o **A receber** e o **Total do filtro** — de todas as páginas, não só da que está aberta.
- **Aceite:** Dado `/sells-list-json` devolvendo `totals` para o filtro · Quando a tela termina de carregar sem filtro que rode só no navegador · Então a barra mostra a quantidade e os três valores exatamente como o servidor mandou, em reais com centavos · E com visão salva diferente de "Todas" ou filtro de origem (que filtram só a página carregada) a barra não mostra número e diz por quê · E nas pílulas Faturada e Cancelada a barra mostra os números, porque desde 2026-11-04 o servidor as filtra (UC-SIDX-07; até então elas também escondiam a barra) · E em Rascunhos, durante a busca ou sem vendas, a barra não aparece.
- **Âncora de contrato:** US-SELL-017 (totalizador do filtro inteiro, não da página) · **REGRA MESTRE valor/estoque** ([proibicoes.md](../../../../memory/proibicoes.md)) — a tela só exibe o número calculado no servidor, não soma nada · UC-SIDX-02 (o total do servidor não soma outra empresa) e UC-SIDX-05 (rascunho fora dos totais de faturado) · forma do protótipo `prototipo-ui/cowork/Wagner/vendas-page.jsx` (`vd-totalbar`).
- **Teste:** `tests/js/sells-index-totais.test.tsx` — `UC-SIDX-06 …` (lane Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane Vitest.

---

## UC-SIDX-07 · As pílulas Faturada e Cancelada filtram todas as páginas, no servidor `[T0]` `[must]`
- **Persona:** Larissa / Wagner — "quais vendas já têm nota?" e "quais notas foram canceladas?", com o número certo de vendas e o total delas.
- **Como usa:** clica na pílula **Faturada** (ou **Cancelada**); a lista traz só essas vendas, de todas as páginas, e o rodapé soma só elas.
- **Aceite:** Dado vendas da empresa com nota autorizada, cancelada, pendente, sem nota, com nota apagada e com nota de outra empresa apontando para ela · Quando peço `/sells-list-json?fiscal_status=autorizada` · Então vem só a venda de nota autorizada, e `meta.total` e `totals.count` são 1 · E com `fiscal_status=cancelada` vem só a de nota cancelada · E outro valor qualquer não filtra · E a nota de outra empresa não marca a venda, e a outra empresa vê só as faturadas dela. Controle no mesmo teste: sem a pílula vêm as 6 vendas da empresa.
- **Âncora de contrato:** US-SELL-017 (total do filtro inteiro, não da página) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) · mesmo critério do `fiscal_status` da linha em `SellController::inertiaList` (emissão única por venda, sem a apagada). Antes de 2026-11-04 as duas pílulas filtravam só a página carregada (`Index.tsx`, "filtra client-side").
- **Mudança de contagem esperada:** com a pílula ativa, total e paginação passam a contar só as vendas da pílula em todas as páginas (antes contavam todas as vendas do período).
- **Teste:** `tests/Feature/Sells/SellsIndexPilulaNotaContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SIDX-07 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SIDX-08 · Excluir pelo menu da linha avisa quando o servidor recusa `[must]`
- **Persona:** Larissa / Guilherme — exclui uma venda ou um rascunho pelo menu ⋮ e precisa saber se excluiu ou não.
- **Como usa:** menu ⋮ da linha → **Excluir** (ou **Excluir rascunho**) → confirma.
- **Aceite:** Dado o destroy respondendo 200 com `{success:false, msg}` (ex.: venda que já teve devolução) · Quando a pessoa confirma a exclusão · Então a tela mostra a mensagem do servidor e não recarrega a lista · E o mesmo vale para rascunho · E com 403 (sem permissão) também avisa · Controle: com `{success:true}` a lista recarrega e nenhum aviso aparece.
- **Âncora de contrato:** `SellController::destroy` → `TransactionUtil::deleteSale`, que devolve `success:false` em vez de erro HTTP (`lang_v1.return_exist`) · mesmo tratamento do Excluir do detalhe da venda (`Show.tsx`), da tela de Rascunhos (`Drafts.tsx`) e da lista de POS (`Pos/Index.tsx`). Antes de 2026-11-12 a lista olhava só o status HTTP e a recusa passava calada.
- **Teste:** `tests/js/sells-index-excluir-recusa.test.tsx` — `UC-SIDX-08 …` (lane Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane Vitest.

## UC-SIDX-09 · O ícone de imprimir da linha reimprime o recibo `[must]`
- **Persona:** balcão (Larissa, ROTA LIVRE) — cliente volta pedindo a segunda via do recibo.
- **Como usa:** acha a venda na lista e clica no ícone de impressora da linha ("Imprimir recibo (R)").
- **Aceite:** Dado uma venda na lista · Quando a pessoa clica no ícone de imprimir da linha · Então o recibo da venda é pedido a `/sells/{id}/print` e impresso, sem abrir a venda · E quando o servidor não devolve o recibo a tela mostra a mensagem dele.
- **Também pelo menu:** "Imprimir nota" do menu "Ações" da linha faz a mesma impressão. Até 2026-12-18 era um link com `target="_blank"` para `/sells/{id}/print`, que só responde a AJAX, e abria uma aba em branco (queixa da ROTA LIVRE, reproduzida em produção na empresa 1: a URL aberta como página devolve corpo vazio, e a mesma URL por AJAX devolve o recibo).
- **Âncora de contrato:** teste de usabilidade por tarefa T6 (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md`, conserto 2: o botão não tinha ação) · mesma ação do Imprimir do detalhe da venda (`Show.tsx::handlePrint` → `printSaleReceipt`, `SellPosController::printInvoice`).
- **Teste:** `tests/js/sells-index-imprimir-recibo-linha.test.tsx` — `UC-SIDX-09 …` (lane Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane Vitest (local, 2026-12-06: 2/2 verdes com o conserto e 2/2 vermelhos com o `SellsTabelaUnificada.tsx` de `origin/main`).

---

## UC-SIDX-10 · A busca acha a venda que a visão salva esconde, e a tela avisa `[should]`
- **Id:** nasceu como `UC-SIDX-09`, número já usado pelo ícone de imprimir da linha (os dois PRs saíram no mesmo dia). Renumerado em 2026-12-07 para que um teste não credite o outro.
- **Persona:** quem precisa reimprimir ou consultar uma venda de dias atrás.
- **Como usa:** digita o número ou o cliente na busca da lista.
- **Aceite:** Dado a lista na visão "Hoje" (a inicial de quem nunca escolheu outra) · Quando busco o número de uma venda de semana passada e o servidor a devolve · Então aparece acima da tabela "1 venda encontrada está fora da visão Hoje" com o botão "Mostrar em Todas" · E clicar troca a visão para "Todas" e a venda aparece · E sem busca, ou já em "Todas", o aviso não aparece · E o filtro de origem escolhido continua valendo na contagem.
- **Origem:** teste de usabilidade por tarefa (Playwright, tenant 98, 1280px, 2026-12-06): a tarefa "reimprimir uma venda antiga" travou em "achar a venda na lista" — a visão filtra no navegador depois da busca do servidor.
- **Teste:** `tests/js/sells-index-busca-fora-da-visao.test.tsx` — `UC-SIDX-10 …` (contagem, aviso e ligação na tela; a ligação é conferida no fonte, não renderizando a tela inteira). Até 2026-12-07 o arquivo não rodava em lane nenhuma; passou a rodar no Vitest do `Frontend / Vite build`.
- **Status: 🧪**

## UC-SIDX-11 · A gaveta da venda tem título enquanto carrega `[must]`
- **Persona:** balcão (Larissa) e quem usa leitor de tela — abre uma venda da lista.
- **Como usa:** clica na linha; a gaveta abre e carrega a venda.
- **Aceite:** Dado a gaveta aberta enquanto a venda ainda carrega · Então ela tem o nome "Carregando a venda" · E se a carga falha o nome passa a "Não foi possível carregar a venda" · E nos dois casos o console não acusa "DialogContent requires a DialogTitle" · E com a venda carregada o nome segue "Venda <número>", como antes.
- **Âncora de contrato:** teste de usabilidade por tarefa T6 (`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` §5: 2 erros de console na tela, um deles `DialogContent` sem `DialogTitle`) · WCAG 2.1 4.1.2 (nome, função, valor) · UX target do charter "0 erros JS console".
- **Teste:** `tests/js/sells-sale-sheet-titulo-carregando.test.tsx` — `UC-SIDX-11 …` (lane Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; local 2026-12-07: 2/2 verdes com o conserto e 2/2 vermelhos com o `SaleSheet.tsx` de `origin/main`. O 2º erro de console da T6 (um 404 de recurso não identificado) não foi tocado.

## UC-SIDX-12 · A tabela de vendas se anuncia para o leitor de tela `[should]`
- **Persona:** quem usa leitor de tela ou navegação por teclado na lista.
- **Aceite:** Dado a lista de vendas · Então a tabela tem o nome "Vendas — N vendas na visão atual" · E todo cabeçalho declara que é de coluna · E enquanto carrega a tabela diz que está ocupada (`aria-busy`), e deixa de dizer quando termina.
- **Âncora de contrato:** scorecard da tela (`memory/governance/scorecards/screens/sells-index.yaml`, gap A11y-WCAG) · WCAG 2.1 1.3.1 (informação e relações).
- **Teste:** `tests/js/sells-index-tabela-acessivel.test.tsx` — `UC-SIDX-12 …` (lane Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; local 2026-12-07: 2/2 verdes com o conserto e 2/2 vermelhos com o `SellsTabelaUnificada.tsx` de `origin/main`.

## UC-SIDX-13 · Quem só vê as próprias vendas não abre a de outro vendedor trocando o número `[T0]` `[must]`
- **Persona:** vendedor ou comissionado com "ver só as próprias vendas"; o dono, que deu essa permissão para separar as carteiras.
- **Como usa:** clica numa linha da lista e a gaveta abre. A gaveta só abre o que a lista mostra a ele, mesmo digitando outro número no endereço.
- **Aceite:** Dado quem só vê as próprias (`view_own_sell_only`) ou as de comissão (`view_commission_agent_sell`) · Quando abre a venda que criou ou em que é o comissionado · Então a gaveta abre · Quando pede a de outro vendedor da mesma empresa · Então 404, igual à de outra empresa · E detalhe, IA, linha do tempo, auditoria, cobrança, pagamento e criar OS também recusam, sem gravar nada, e o histórico de etapas volta vazio · Dado `direct_sell.view` · Então abre qualquer venda da empresa · Dado `draft.view_all`/`quotation.view_all` · Então rascunho/orçamento de outro abre, como na lista deles.
- **Locais:** a lista padrão de Vendas não filtra por local permitido, então a gaveta também não filtra (só em rascunho e orçamento, cujas listas filtram).
- **Âncora de contrato:** recorte de `SellController::inertiaList` e `getDraftDatables`, num lugar só em `Transaction::scopeQueAListaMostraPara` · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Sells/SellsGavetaSoAsPropriasContratoTest.php` — os oito `UC-SIDX-13 …` (lane `Sells · Pest (MySQL)`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-14 · Quem só vê as próprias vendas não imprime, não baixa e não copia a de outro vendedor `[T0]` `[must]`
- **Persona:** vendedor ou comissionado com "ver só as próprias vendas"; o caixa, que imprime o recibo logo depois de vender.
- **Como usa:** clica em imprimir na linha, na gaveta ou no POS. Trocar o número no endereço não entrega o recibo de outro vendedor.
- **Aceite:** Dado quem só vê as próprias ou as de comissão · Quando imprime a venda que criou ou em que é o comissionado · Então o recibo sai · Quando pede a de outro vendedor · Então a resposta é a mesma de uma venda que não existe, sem recibo · E o PDF, o link público e Duplicar respondem 404, sem gravar cópia · Dado quem não tem permissão de "só as próprias" (caixa de POS) · Então imprime como antes · Dado o comissionado que lançou a venda para outro · Então imprime, porque o POS a lista para ele · Dado `repair.view` · Então imprime o reparo de qualquer pessoa, como na lista de reparos · E a venda de outra empresa não sai para ninguém, nem no PDF.
- **Âncora de contrato:** UC-SIDX-13 (`Transaction::scopeQueAListaMostraPara`) com as telas que também imprimem, em `Transaction::scopeQueImprimePara` · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Sells/SellsImpressaoSoAsPropriasContratoTest.php` — os `UC-SIDX-14 …` (lane `Sells · Pest (MySQL)`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SDUP-04 · A venda duplicada mostra na linha de qual venda veio `[must]`
- **Persona:** vendedor que repete o pedido de um cliente (recompra) — Sabor Brasil, Zoom, Techpress.
- **Como usa:** no menu ⋮ da linha escolhe **Duplicar**; a venda nova aparece na lista com "Duplicada de #V-150" embaixo do número.
- **Aceite:** Dado a V-200 duplicada da V-150 · Quando a lista é montada · Então a linha da V-200 traz a V-150 como origem (`duplicated_from`) e a linha da V-150 não traz origem.
- **Âncora de contrato:** pedido P-031 (backlog abaixo) · `SellController::duplicateSell`.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-04 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SDUP-05 · O drawer mostra o vínculo de duplicação nos dois sentidos `[must]`
- **Persona:** quem abre a venda e quer saber de onde ela saiu, ou em que vendas ela foi repetida.
- **Como usa:** clica na linha; no bloco do cliente o drawer mostra "Duplicada de #V-150" na cópia e "Duplicada em #V-200" na origem, com link.
- **Aceite:** Dado a V-200 duplicada da V-150 · Quando abro o drawer da V-200 · Então ele mostra "Duplicada de V-150" e nenhuma cópia · Quando abro o drawer da V-150 · Então ele mostra "Duplicada em V-200" e nenhuma origem.
- **Âncora de contrato:** pedido P-031 · `SellController::sheetData`.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-05 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SDUP-06 · Duplicar e o vínculo ficam dentro da empresa `[T0]` `[must]`
- **Persona:** qualquer empresa — a lista e o drawer não podem mostrar venda de outra.
- **Como usa:** não usa: é a garantia por trás do UC-SDUP-04 e 05.
- **Aceite:** Dado uma venda de outra empresa · Quando peço para duplicá-la · Então a resposta é 404 e nada é gravado · E Dado um vínculo gravado à força entre empresas · Quando abro o drawer · Então nem a origem nem a cópia da outra empresa aparecem. Controle positivo no mesmo teste: a venda da própria empresa duplica.
- **Âncora de contrato:** [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) — `App\Transaction` não tem global scope, então a consulta do vínculo filtra `business_id` nos dois lados.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-06 [T0] …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SIDX-15 · O PDF do transcript responde, e só para quem vê a venda `[T0]` `[must]`
- **Persona:** vendedor que manda o resumo da venda ao cliente; o dono, que separa as carteiras.
- **Como usa:** na gaveta abre o Resumo e clica em "Baixar PDF". Sem o gerador de PDF no servidor, a tela esconde o botão e fica o Imprimir.
- **Aceite:** Dado a própria venda · Quando pede o PDF · Então recebe o PDF, ou 503 `browsershot_not_installed` onde o gerador não existe, nunca erro 500 · Dado quem só vê as próprias ou as de comissão · Quando pede a de outro vendedor · Então 404 · E a de outra empresa é 404 para todos · Dado `direct_sell.view` · Então qualquer venda da empresa passa.
- **Âncora de contrato:** UC-SIDX-13 (`Transaction::scopeQueAListaMostraPara`) · US-SELL-COWORK-R4-C1 (503 no lugar do erro) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Sells/SellsTranscriptSoAsPropriasContratoTest.php` — os `UC-SIDX-15 …` (lane `Sells · Pest (MySQL)`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SIDX-16 · A gaveta sabe o processo e a ordem das etapas da venda `[must]`
- **Persona:** vendedor ou gerente que abre a venda e quer ver em que ponto do fluxo ela está e o que vem depois.
- **Como usa:** abre a gaveta; o painel Etapa mostra o nome do processo e a trilha das etapas, com a atual destacada.
- **Aceite:** Dado uma venda no pipeline · Quando a gaveta pede as ações da etapa · Então recebe o nome do processo e as etapas na ordem do processo (`sort_order`, depois `id`) · E a etapa lateral de perda/cancelamento vem marcada (`is_cancelled`), para ficar fora da trilha.
- **Âncora de contrato:** `SaleFsmActionController::actions` (campos `process`, `stages`, `current_stage.is_cancelled`) · [ADR 0143](../../../../memory/decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md) · protótipo `fsm-etapa.jsx` (`OiEtapaPainel`).
- **Teste:** `tests/Feature/Sells/FsmMarcarPerdidoContratoTest.php` — `UC-SIDX-16 …` (lane `Sells · Pest (MySQL)`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SIDX-17 · A gaveta da venda segue o protótipo: cabeçalho, Etapa e abas `[must]`
- **Persona:** vendedor que confere a venda antes de faturar ou cobrar.
- **Como usa:** clica na linha; vê no alto o nº, o cliente e o total; logo abaixo a etapa; e troca entre Itens, Fiscal, Pagamento, Histórico e ✦ IA sem rolar a gaveta inteira.
- **Aceite:** Dado uma venda com 2 itens no pipeline · Quando abro a gaveta · Então o cabeçalho mostra o nº e o cliente, e a gaveta continua se chamando "Venda <nº>" · E a trilha mostra as etapas do processo na ordem, sem a lateral de perda · E as abas são Itens(2) · Fiscal · Pagamento · Histórico · ✦ IA, abrindo em Itens com os itens em cartões · E cada item tem um lápis que abre a tela Editar da venda · Quando vou em Pagamento · Então vejo o saldo e os itens saem de vista · Quando vou em Histórico · Então vejo a linha do tempo do protótipo, do evento mais antigo pro mais novo.
- **Âncora de contrato:** protótipo `prototipo-ui/cowork/Wagner/vendas-page.jsx` (`VendaDetailDrawer`) + `fsm-etapa.jsx` · eixo FORMA, [ADR UI-0029](../../../../memory/requisitos/_DesignSystem/adr/ui/0029-prototipo-soberano-sobre-adr-ui.md).
- **No celular:** o nome do cliente e a data usam a largura toda, com o total e o "Editar" na linha de baixo · E os botões da gaveta têm altura de dedo (44 px) · No computador nada muda.
- **Pelo link:** Dado `/sells?open=ID&aba=fiscal` · Quando a tela carrega · Então a venda abre na aba Fiscal · E, fechada e reaberta, volta a abrir em Itens · E aba que não existe abre em Itens.
- **Teste:** `tests/js/sells-sale-sheet-abas.test.tsx` — os `UC-SIDX-17 …` (Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR (4/4 verdes no Vitest local em 2026-12-15); veredito pendente da lane.

---

## UC-SIDX-21 · A gaveta da venda fala português e o botão de cobrança segue o tema `[must]`
- **Persona:** vendedor que nunca ouviu falar em "pipeline FSM" nem em "transcript".
- **Aceite:** Dado uma venda fora das etapas · Quando abro a gaveta · Então leio que ela "ainda não segue as etapas" e o botão é "Iniciar etapas" · E as abas e os botões do rodapé não têm palavra em inglês · E o botão de cobrança é igual aos vizinhos, com a situação no marcador e no texto, legível no claro e no escuro.
- **Teste:** `tests/js/sells-gaveta-portugues.test.tsx` — os `UC-SIDX-21 …` (Vitest do `Frontend / Vite build`).
- **Regressão que defende:** avaliação de gavetas em produção 2026-12-22.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SIDX-18 · Depois das 21h, "hoje" ainda é hoje `[V0]` `[must]`
- **Persona:** o balcão que fecha tarde e registra o pagamento às 22h; o dono que olha o "Faturado hoje" à noite.
- **Como usa:** registra o pagamento pela linha ou pela gaveta sem mexer na data sugerida; confere o KPI do dia; abre uma cobrança vencida.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando abro o pagamento pela linha, pelo diálogo ou pela gaveta · Então a data sugerida é 20/12, e é ela que vai no envio · E o "Faturado hoje" soma as vendas de 20/12 · E a cobrança que venceu em 19/12 está vencida há 1 dia · E a cobrança nova sugere vencimento em 27/12 · Dado o último dia do mês às 22h · Então a competência da prévia da NFS-e é a do mês corrente.
- **Âncora de contrato:** `hojeLocal` em `_components/visaoSalva.ts`, a mesma conta da visão "Hoje" · Goal do charter "5 KPI cards … Faturado hoje" · teste de usabilidade por tarefa T6, que caía quando rodava depois da meia-noite UTC.
- **Teste:** `tests/js/sells-hoje-no-fuso-do-brasil.test.tsx` — os `UC-SIDX-18 …` (Vitest do `Frontend / Vite build`), com o relógio fixo e o fuso do processo em `America/Sao_Paulo`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SBON-02 · A lista de vendas mostra a bonificação `[must]`
- **Persona:** quem bonifica cliente (Sabor Brasil → supermercado) e precisa achar a bonificação depois de gravar.
- **Aceite:** Dado uma venda comum, uma bonificação, um reparo e uma fatura de projeto · Quando a lista é montada · Então aparecem a venda comum e a bonificação · E o reparo e a fatura de projeto continuam fora.
- **Âncora de contrato:** pedido P-154 (`Create.casos.md`, UC-SBON-01) · decisão [W] 2026-10-30: a bonificação continua em `sub_type = 'bonificacao'` e aparece em Vendas; o critério único é `Transaction::scopeVendaComumOuBonificacao`.
- **Teste:** `tests/Feature/Sells/SellsBonificacaoVisivelContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-02 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SBON-03 · O drawer abre a bonificação (onde se emite a NF-e) `[must]`
- **Persona:** o mesmo vendedor, que emite a NF-e de bonificação pelo botão do drawer (`FiscalSection`).
- **Aceite:** Dado uma bonificação · Quando abro o drawer · Então ele abre · E o drawer de reparo e de fatura de projeto continua sem abrir.
- **Âncora de contrato:** pedido P-154 (`Create.casos.md`, UC-SBON-01) · decisão [W] 2026-10-30: a bonificação continua em `sub_type = 'bonificacao'` e aparece em Vendas; o critério único é `Transaction::scopeVendaComumOuBonificacao`.
- **Teste:** `tests/Feature/Sells/SellsBonificacaoVisivelContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-03 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SBON-04 · Exportação e impressão em lote incluem a bonificação `[must]`
- **Persona:** quem imprime ou exporta as vendas do dia.
- **Aceite:** Dado as quatro vendas selecionadas · Quando exporto · Então o arquivo traz a venda comum e a bonificação, sem reparo nem fatura de projeto · E a impressão em lote aceita a bonificação.
- **Âncora de contrato:** pedido P-154 (`Create.casos.md`, UC-SBON-01) · decisão [W] 2026-10-30: a bonificação continua em `sub_type = 'bonificacao'` e aparece em Vendas; o critério único é `Transaction::scopeVendaComumOuBonificacao`.
- **Teste:** `tests/Feature/Sells/SellsBonificacaoVisivelContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-04 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SBON-05 · Pagamento rápido fica fora da bonificação; a de outra empresa não aparece `[T0]` `[must]`
- **Persona:** qualquer empresa. A bonificação não é cobrada, então o pagamento rápido não a aceita.
- **Aceite:** Dado uma bonificação · Quando peço pagamento rápido · Então a resposta é 404 · E Dado uma bonificação de outra empresa · Quando abro o drawer ou a lista · Então ela não aparece.
- **Âncora de contrato:** decisão [W] 2026-10-30 (pagamento rápido e criar OS ficam de fora) · [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Sells/SellsBonificacaoVisivelContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-05 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SBON-06 · O rodapé da lista deixa a bonificação fora dos valores `[V0]` `[must]`
- **Persona:** quem lê o total do filtro (UC-SIDX-06) e não pode ver a bonificação como venda a receber.
- **Aceite:** Dado uma venda comum e uma bonificação de 100,00 cada, sem pagamento · Quando a lista é montada · Então o rodapé conta 2 vendas · E Total = 100,00, Pago = 0,00, A receber = 100,00.
- **Âncora de contrato:** pedido P-154 · decisão [W] 2026-10-30: a bonificação não é receita nem dívida · **REGRA MESTRE valor** ([proibicoes.md](../../../../memory/proibicoes.md)) — cada medida conferida antes e depois de uma venda comum e uma bonificada de 100,00.
- **Teste:** `tests/Feature/Sells/SellsBonificacaoNaoEReceitaContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-06 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SBON-07 · Faturamento do dia não inclui bonificação `[V0]` `[must]`
- **Persona:** dono que olha o faturado de hoje no painel de vendas.
- **Aceite:** Dado uma venda comum e uma bonificação de 100,00 hoje · Quando o painel calcula o faturado · Então ele sobe 100,00, não 200,00.
- **Âncora de contrato:** pedido P-154 · decisão [W] 2026-10-30: a bonificação não é receita nem dívida · **REGRA MESTRE valor** ([proibicoes.md](../../../../memory/proibicoes.md)) — cada medida conferida antes e depois de uma venda comum e uma bonificada de 100,00.
- **Teste:** `tests/Feature/Sells/SellsBonificacaoNaoEReceitaContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-07 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SBON-08 · Relatórios de venda e lucro do core não contam bonificação `[V0]` `[must]`
- **Persona:** contador / dono que tira o relatório de vendas e o de lucro.
- **Aceite:** Dado uma venda comum e uma bonificação de 2 × 50,00 no mesmo dia · Quando calculo total de vendas, valor a receber e lucro bruto do dia · Então cada um sobe 100,00, não 200,00.
- **Âncora de contrato:** pedido P-154 · decisão [W] 2026-10-30: a bonificação não é receita nem dívida · **REGRA MESTRE valor** ([proibicoes.md](../../../../memory/proibicoes.md)) — cada medida conferida antes e depois de uma venda comum e uma bonificada de 100,00.
- **Teste:** `tests/Feature/Sells/SellsBonificacaoNaoEReceitaContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-08 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## UC-SBON-09 · A bonificação não entra no saldo em aberto do cliente `[V0]` `[T0]` `[must]`
- **Persona:** financeiro que cobra o cliente; o supermercado bonificado não deve aparecer devendo a mercadoria dada.
- **Aceite:** Dado um cliente com uma venda comum e uma bonificação de 100,00 a receber, e outro só com bonificação · Quando a lista de clientes calcula os indicadores · Então o valor em aberto sobe 100,00, um cliente a mais fica com venda em aberto e em atraso · E a linha do cliente só bonificado mostra 0,00 · E venda de outra empresa não muda nada aqui.
- **Âncora de contrato:** pedido P-154 · decisão [W] 2026-10-30: a bonificação não é receita nem dívida · **REGRA MESTRE valor** ([proibicoes.md](../../../../memory/proibicoes.md)) — cada medida conferida antes e depois de uma venda comum e uma bonificada de 100,00.
- **Teste:** `tests/Feature/Sells/SellsBonificacaoNaoEReceitaContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) — `UC-SBON-09 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão. Itens SEM token de UC até existir teste real.

- **[BACKLOG] Filtrar pela pílula muda as linhas** — clicar "A receber" mostra só vendas `due/partial`; exige venda semeada com status variados no harness.
- **[BACKLOG] Drawer da venda (documento vivo)** — clicar na linha abre o drawer com FSM/pagamentos; espelhar âncoras pós-DS v6.
- **[BACKLOG] Imprimir resumo do caixa de hoje** — botão no header; exige stub de print (mesmo padrão UC-11 Oficina).

### Pesquisa de concorrentes 2026-10-20 — núcleo e comunicação visual

> Origem: pesquisa em 5 ERPs brasileiros e 7 sistemas de gráfica/comunicação visual, com fontes, em
> [`memory/sessions/2026-10-20-pesquisa-consulta-venda-concorrentes-cv.md`](../../../../memory/sessions/2026-10-20-pesquisa-consulta-venda-concorrentes-cv.md).
> São **propostas**, não contrato: cada item só ganha id quando tiver teste que o defenda (G-2), e os de
> comunicação visual dependem do fluxo da venda registrar a informação. Premissa: a mesma tela atende o
> vestuário; o que é de comunicação visual entra na visão **Produção** e só aparece para empresa com o
> módulo Comunicação Visual.

**Núcleo (3 ou mais ERPs brasileiros têm):**
- **[BACKLOG] Filtrar por vendedor** — Tiny, Omie, Conta Azul. Não há esse filtro na tela hoje.
- **[BACKLOG] Duplicar a venda (recompra)** — Bling, Tiny, Omie, Conta Azul.
- **[BACKLOG] Enviar a venda ao cliente por e-mail ou WhatsApp pela lista** — Bling, Tiny, Omie, Conta Azul.
- **[BACKLOG] Mudar situação ou etapa de várias vendas de uma vez** — Bling, Tiny, Omie. Passa pelo FSM, nunca por update direto.
- **[BACKLOG] Exportar a lista para planilha** — Bling, Tiny, Omie. Hoje o botão em lote diz "Em breve".
- **[BACKLOG] Imprimir várias vendas ou etiquetas de uma vez** — Bling, Tiny, Omie.
- **[BACKLOG] Gerar ordem de produção a partir de vendas** — Bling, Tiny, Nomus.
- **[BACKLOG] Faturar só parte da venda** — Tiny, Omie, Nomus.

**Comunicação visual:**
- **[BACKLOG] Ver na linha a etapa da produção** (arte, impressão, acabamento, instalação, entrega) — shopVOX, CoreBridge, Printavo, DecoNetwork, Ordant. A coluna Pipeline hoje mostra a etapa do fluxo da venda.
- **[BACKLOG] Atrasadas pela data de entrega, com dias de atraso** — shopVOX, CoreBridge, DecoNetwork, Calcgraf. A visão "Atrasadas" de hoje olha o pagamento (`sla_kind`).
- **[BACKLOG] Situação da arte na linha** (aguardando cliente, ajuste pedido, aprovada com data e quem aprovou) — 6 dos 9 sistemas de gráfica.
- **[BACKLOG] Sinal pago e saldo a receber** — Printavo; colunas Pago e A receber já existem na visão Financeira, falta o sinal.
- **[BACKLOG] Instalação: data, se está confirmada e equipe** — shopVOX, CoreBridge.
- **[BACKLOG] Segunda data: fim da produção, além da data prometida** — shopVOX. Decisão de produto: campo novo ou derivado da etapa de instalação.
- **[BACKLOG] Urgência e retrabalho/cortesia como marcadores** — Printavo e Calcgraf (urgência); retrabalho não confirmado em nenhum. Etiqueta genérica (como no Tiny) cobre os dois.
- **[BACKLOG] Venda parada com motivo** (sem material, esperando cliente) — shopVOX. Diferente de cancelada e de atrasada.
- **[BACKLOG] Status de cada nota da venda** (NF-e do material e NFS-e da instalação) — Calcgraf. Conferir se a coluna Fiscal já mostra as duas.
- **[BACKLOG] Recompra levando a arte já aprovada** — shopVOX.
- **[BACKLOG] Totais da operação** (em produção, atrasadas, aguardando arte, a receber) — Calcgraf, Printavo.

**Casos pedidos em 2026-10-23 — como a consulta mostra cada regra**

> Sem id: entram quando tiverem teste. As regras em si serão revistas na revisão dos fluxos (modelos,
> configurações e estados da FSM); estes casos dizem só o que a consulta mostra delas. O protótipo da
> consulta (PR #9771) já desenha o sinal e a arte.

- **[BACKLOG] Sinal de entrada na linha (UC-FLX-28)** `[V0]` — detalha o "Sinal pago e saldo a
  receber" acima. Aceite: Dado a empresa com sinal mínimo de 30% e uma venda aprovada de 1.000,00 sem
  nada pago, Então a coluna Sinal mostra "Abaixo do mínimo · 0,00 de 300,00" e a coluna Produção
  "Aguardando liberação"; pago o sinal, a coluna Sinal mostra "Pago · falta o saldo" e a OS sai da
  espera. Empresa sem sinal mínimo não mostra a coluna por padrão. Fonte: US-PCP-025 (a OS espera o
  sinal; UC-PCLIB-04 a 08 no Apontamento).
  - Pedido: P-001
  - Âncora: `UC-FLX-28` · US-PCP-025
  - Fazer: Levar o sinal exigido × pago e a situação da OS para a consulta; esconder a coluna em empresa sem sinal mínimo.
  - Hoje: part | Em parte | A OS já espera o sinal (`UC-PCLIB-04` a `08`); a consulta não mostra. Desenhado no protótipo
  - Comunicação visual: ok | Sim | sinal em serviço sob encomenda
  - Clientes: Ecopias, Fixar
  - Etiquetas: valor, part, cv
- **[BACKLOG] Situação da arte na linha (UC-FLX-02)** — detalha o item "Situação da arte na linha"
  acima. Aceite: Dado uma venda com OS em Arte, Então a coluna Arte mostra "Aguardando cliente · link
  enviado", "Ajuste pedido" com o comentário do cliente ou "Aprovada em <data> por <nome>", lidos da
  aprovação por link da OS. Venda sem arte não mostra nada. Fonte: US-COMVIS-NEW-004 (UC-PCART no
  Apontamento).
  - Pedido: P-002
  - Âncora: `UC-FLX-02` · US-COMVIS-NEW-004
  - Fazer: Ler a aprovação por link da OS e levá-la à consulta; nada em venda sem arte.
  - Hoje: part | Em parte | Aprovação por link existe na OS (`UC-PCART`); a consulta não mostra. Desenhado no protótipo
  - Comunicação visual: ok | Sim | nos 3 modelos de CV
  - Clientes: Plakart
  - Etiquetas: part, cv
- **[BACKLOG] Item que deixou o estoque abaixo do mínimo (UC-FLX-19)** — Aceite: Dado a regra
  "Requisição pelo estoque mínimo" ligada e uma venda cujo item deixou o produto abaixo do mínimo,
  Quando abro a venda no drawer, Então o item mostra "abaixo do mínimo · requisição <número> aberta".
  Regra desligada (padrão), nada aparece. Fonte: US-COM-027 (a requisição nasce sozinha; UC-REQMIN-01 a
  08 em Requisição de compra).
  - Pedido: P-003
  - Âncora: `UC-FLX-19` · US-COM-027
  - Fazer: Buscar a requisição aberta do produto e mostrar na linha do item, no drawer.
  - Hoje: part | Em parte | A requisição já nasce sozinha (`UC-REQMIN-01` a `08`); a venda não mostra
  - Comunicação visual: part | Em parte | modelo CV média com PCP
  - Clientes: Martinho
  - Etiquetas: part, cv
- **[BACKLOG] Saldo a favor usado na venda** `[V0]` — Aceite: Dado uma venda de 500,00 que usou 120,00
  do saldo a favor do cliente, Então a coluna Pagamento mostra "120,00 do saldo a favor", a aba
  Pagamento do drawer mostra de onde veio o saldo (devolução, troca ou pagamento a mais, com a data) e o
  A receber dos totais conta 380,00. Fonte: o adiantamento do cliente já paga a venda pela forma
  "Adiantamento"; US-VEST-021.
  - Pedido: P-004
  - Âncora: Forma Adiantamento · US-VEST-021
  - Fazer: Identificar o pagamento por Adiantamento e a origem do saldo; mostrar na coluna e no drawer.
  - Hoje: part | Em parte | Pagar com Adiantamento existe; a consulta não diz de onde veio
  - Comunicação visual: gray | Pouco | veio do vestuário
  - Clientes: NewPrint
  - Etiquetas: valor, part
- **[BACKLOG] Venda que passou do limite de crédito** `[V0]` — Aceite: Dado um cliente com limite de
  2.000,00 e uma venda a prazo salva com o aviso de limite, Então o Status mostra "Acima do limite ·
  300,00", e o filtro "Acima do limite" lista só essas vendas. Fonte: US-CRM-081.
  - Pedido: P-005
  - Âncora: US-CRM-081
  - Fazer: Gravar na venda que ela passou do limite e quanto; selo e filtro.
  - Hoje: miss | Não tem | 
  - Comunicação visual: part | Cliente empresa | venda a prazo
  - Clientes: Madereira Spilere
  - Etiquetas: valor, miss, cv
- **[BACKLOG] Número do pedido de compra do cliente** — Aceite: Dado uma venda com o pedido do
  cliente "4500012345", Quando busco "4500012345", Então a venda aparece, e a linha mostra "Ped.
  cliente 4500012345" abaixo do nome do cliente. A coluna "Pedido do cliente" fica disponível no botão
  Colunas. Fonte: campo `xPed` da NF-e e da NFS-e (o mesmo número vai na nota).
  - Pedido: P-006
  - Âncora: NF-e e NFS-e (`xPed`)
  - Fazer: Incluir o número na busca, na linha e no botão Colunas.
  - Hoje: miss | Não tem | 
  - Comunicação visual: part | Cliente empresa | redes e construtoras
  - Clientes: Zoom, Techpress
  - Etiquetas: miss, cv
- **[BACKLOG] Venda com ISS retido: total do serviço × o que o cliente paga (UC-FLX-30)** `[V0]` —
  Aceite: Dado uma venda de 1.000,00 com a NFS-e autorizada e 96,50 retidos (ISS + federais), Então o
  drawer mostra "Total do serviço 1.000,00 · retido 96,50 · cliente paga 903,50", o Total da linha
  segue 1.000,00, a coluna Pagamento diz "retido 96,50" e o A receber dos totais conta só o que falta
  do líquido. Fonte: US-FIN-072 (a retenção é baixa sem caixa; UC-CRISS-01 a 03 em Contas a receber).
  - Pedido: P-007
  - Âncora: `UC-FLX-30` · US-FIN-072
  - Fazer: Ler o pagamento de retenção da venda; mostrar os três valores e tirar o retido do A receber.
  - Hoje: part | Em parte | A retenção já vira baixa (`UC-CRISS-01` a `03`); a consulta não separa. Desenhado no protótipo
  - Comunicação visual: ok | Sim | NFS-e com retenção
  - Clientes: Techpress
  - Etiquetas: valor, part, cv
- **[BACKLOG] Venda sem comissionado** — Aceite: Dado vendas com vendedor, com representante ou
  agência, e vendas sem ninguém vinculado, Quando filtro "Comissionado: nenhum", Então só aparecem as
  vendas sem ninguém vinculado, e no Foco Comissão elas mostram "sem comissionado" em vez de 0,00.
  Fonte: Comissionados (`sales_commission_agents`); UC-FLX-05.
  - Pedido: P-008
  - Âncora: `UC-FLX-05`
  - Fazer: Filtro novo e o texto "sem comissionado" no Foco Comissão.
  - Hoje: miss | Não tem | 
  - Comunicação visual: ok | Sim | modelo CV média com PCP
  - Clientes: Techpress
  - Etiquetas: miss, cv
- **[BACKLOG] Venda agrupada (US-SELL-024)** — várias vendas do mesmo cliente juntadas numa cobrança
  só. Aceite: Dado três vendas de um cliente agrupadas, Então cada uma mostra o selo "Agrupada" com o
  número da cobrança, o filtro "Agrupadas" lista só elas e o selo leva às outras vendas do grupo. Venda
  fora de grupo não mostra selo. Fonte: US-SELL-024 (coluna `is_grouped_invoice`, já no banco) e o
  Delphi (`CODFINANCEIRO_GRUPO`, em 34% a 65% das vendas dos clientes medidos).
  - Pedido: P-009
  - Âncora: US-SELL-024
  - Fazer: Selo, filtro e link para as outras vendas do grupo, depois do agrupamento existir em Contas a receber.
  - Hoje: part | Em parte | A coluna `is_grouped_invoice` existe; agrupar não
  - Comunicação visual: ok | Sim | agrupamento do Delphi
  - Clientes: Techpress, Vargas, Gold, EBG Comunicação Visual, ArtLaser
  - Etiquetas: part, cv
- **[BACKLOG] Faturar só parte da venda** `[V0]` — detalha o "Faturar só parte da venda" acima.
  Aceite: Dado uma venda de 10 placas, Quando faturo 4 · Então nasce a parte "<venda>/1" com as 4
  placas, a nota e o título dela, e a venda mostra "4 de 10 faturadas · faltam 6"; cancelar a nota da
  parte devolve as 4 à venda. Mexe em valor e estoque: Regra Mestre. Fonte: Omie (pedido parcial).
  - Pedido: P-023
  - Âncora: Omie (pedido parcial)
  - Fazer: Ação de faturar parte da venda, com a quantidade de cada item; dupla confirmação do cálculo e do estoque.
  - Hoje: miss | Não tem | 
  - Comunicação visual: ok | Sim | entrega e instalação em etapas
  - Clientes: GP
  - Etiquetas: valor, miss, cv
- **[BACKLOG] Venda duplicada mostra de onde veio** — Aceite: Dado a V-200 duplicada da V-150, Então
  a linha e o drawer da V-200 mostram "Duplicada de V-150" com link, e o drawer da V-150 mostra
  "Duplicada em V-200"; vale também para orçamento duplicado. Hoje `SellController::duplicateSell`
  copia a venda para um rascunho e não guarda a origem (medido em 23/10/2026). Fonte: o backlog
  "Duplicar a venda (recompra)" acima.
  - Pedido: P-031
  - Âncora: `SellController::duplicateSell`
  - Fazer: Gravar a origem na cópia; mostrar o vínculo nos dois sentidos.
  - Hoje: part | Em parte | Lista e drawer de vendas mostram o vínculo (UC-SDUP-04..06); a lista de orçamentos mostra a origem da cópia (UC-QUO-11/12 em `Quotations.casos.md`)
  - Comunicação visual: ok | Sim | recompra do mesmo serviço
  - Clientes: Zoom, Techpress, Sabor Brasil, Display Paraná, Estilo
  - Etiquetas: part, cv
- **[BACKLOG] Venda devolvida no todo ou em parte** — detalha o UC-S12. Aceite: Dado uma venda de 3
  itens com 2 devolvidos, Então o Status mostra "Devolução parcial · 2 de 3"; com os 3 devolvidos,
  "Devolvida"; o ícone de devolução do UC-S12 continua. Fonte: processo "Devolução, troca e garantia"
  de Fluxos (devolução total ou parcial).
  - Pedido: P-032
  - Âncora: `UC-S12` · processo de devolução de Fluxos
  - Fazer: Status de devolução parcial e total, ao lado do ícone que já existe.
  - Hoje: ok | Tem | Status mostra "Devolução parcial · 2 de 3" ou "Devolvida" ao lado do ícone (UC-SDEV-01/02)
  - Comunicação visual: gray | Pouco | sob encomenda quase não volta
  - Clientes: Fixar, Safety, Estilo, Max Comunicação, Ciasul, Extreme, Mecânica Casa Grande, Wow Comunicação, Litoral Comunicação, Placa Fácil, Makan, Lamac, Zoom, Lessa Cortinas, Movesul, Sabor Brasil, DMB, Mecânica Lebrinha, Jo Painéis, CyberStudio, GP, GSX, Molas Patrício, Display Paraná, Ntrogen, MidiaOff, Quimeco, Vargas
  - Etiquetas: part
- **[BACKLOG] Garantia aberta pela venda** `[E0]` — Aceite: Dado uma venda entregue com um item na
  garantia, Quando abro a garantia pelo menu da venda, Então a troca sai sem cobrança, com a nota de
  remessa em garantia ligada à venda, e a venda mostra "Garantia aberta"; fora do prazo, a troca pede
  aprovação do gerente. Fonte: SPEC de Garantia (planejado, cenários A a E) e o processo "Devolução,
  troca e garantia" de Fluxos.
  - Pedido: P-033
  - Âncora: SPEC de Garantia (planejado) · processo de garantia de Fluxos
  - Fazer: Ação "Abrir garantia" na venda, ligada à nota de remessa em garantia.
  - Hoje: miss | Não tem | 
  - Comunicação visual: ok | Sim | banner que descolou (SPEC de Garantia, cenário C)
  - Clientes: Martinho, Molas Patrício, Vargas
  - Etiquetas: valor, miss, cv, decisao
- **[BACKLOG] Venda para entrega futura: o que falta entregar** — Aceite: Dado uma venda para entrega
  futura de 1.000 folhetos com 400 entregues, Então a linha mostra "Entrega futura · faltam 600" e o
  drawer lista as notas de remessa já emitidas. Fonte: UC-TRB-24 do protótipo fiscal (falta).
  - Pedido: P-034
  - Âncora: `UC-TRB-24` (protótipo fiscal)
  - Fazer: Saldo a entregar na linha e notas de remessa no drawer.
  - Hoje: miss | Não tem | 
  - Comunicação visual: ok | Sim | entrega em lotes
  - Clientes: Mil Letras
  - Etiquetas: miss, cv
- **[BACKLOG] Emitir a nota com imposto faltando** — Aceite: Dado uma venda com um item sem NCM e
  outro com a natureza fiscal "a decidir pelo contador", Quando clico em emitir a nota no drawer,
  Então a tela confere a nota antes de enviar: o item sem NCM aparece "vai sair com o NCM padrão da
  empresa", com "Informar NCM agora" ou "Emitir assim"; o item com natureza a decidir não sai, com o
  motivo e o link para a Tributação; a venda continua salva. A conferência usa as mesmas regras do
  card de Saúde fiscal e do simulador da Tributação. Fonte: UC-TRB-33 do protótipo fiscal (decidido:
  o bloqueio nunca é beco sem saída; sem NCM, a saída é o NCM padrão da empresa, marcado para
  revisão), UC-FNFSE-12 (natureza pendente bloqueia as duas notas) e CU-PROD-18 (aviso no cadastro).
  Pedido da PraMoto (2026-10-27): os produtos comprados sem nota entram sem NCM, e o problema só
  aparece na emissão.
  - Pedido: P-045
  - Âncora: `UC-TRB-05` · `UC-FNFSE-12` · `CU-PROD-18`
  - Fazer: Conferir a nota inteira antes de emitir, com as mesmas regras da Saúde fiscal e do simulador da Tributação, e corrigir ali mesmo. Sem NCM a nota sai com o NCM padrão da empresa (decisão do Wagner de 06/10).
  - Hoje: part | Em parte | A NFS-e já bloqueia natureza pendente; a NF-e não lista o que falta
  - Comunicação visual: ok | Sim | mercadoria × serviço em cada item
  - Clientes: PraMoto, Estilo
  - Etiquetas: part, cv
- **[BACKLOG] Emitir a nota com dados do cliente faltando** — Aceite: Dado um cliente empresa sem
  endereço completo (CEP e município) ou sem a indicação de contribuinte do ICMS, Quando clico em
  emitir a nota, Então a nota não sai e a tela lista o que falta, com link para o cadastro do cliente;
  a venda a consumidor final sem identificação segue como hoje. Fonte: grupo do destinatário da NF-e
  (documento, nome, endereço com município e indicador de IE).
  - Pedido: P-046
  - Âncora: Grupo do destinatário da NF-e
  - Fazer: Conferir o cliente antes de emitir e listar o que falta.
  - Hoje: miss | Não tem | 
  - Comunicação visual: part | Cliente empresa | nota para empresa
  - Clientes: Techpress, PraMoto
  - Etiquetas: miss, cv
- **[BACKLOG] Em que etapa da produção está cada venda** — detalha o "Ver na linha a etapa da
  produção" acima. Aceite: Dado uma venda com 2 OS, uma em Impressão e outra em Acabamento, Então a
  linha mostra "Produção: 0 de 2 prontas · mais atrasada: Impressão", e o filtro "Etapa da produção"
  lista as vendas com alguma OS na etapa escolhida; venda sem OS não mostra nada. Hoje a coluna
  Pipeline mostra a etapa da venda (`pipeline_label`), não a da OS (medido em `Index.tsx`,
  23/10/2026). Fonte: processo "OS e produção por item" de Fluxos; o protótipo da consulta (PR #9771)
  desenha a coluna Produção (OS).
  - Pedido: P-053
  - Âncora: Processo "OS e produção por item" de Fluxos · protótipo da consulta (PR #9771)
  - Fazer: Levar à consulta a etapa das OS de cada venda e criar o filtro por etapa.
  - Hoje: part | Em parte | A coluna Pipeline mostra a etapa da venda, não a da OS (medido em `Index.tsx`, 23/10/2026)
  - Comunicação visual: ok | Sim | arte, impressão, acabamento, instalação
  - Clientes: Extreme, Zoom, Max Comunicação, Copylan
  - Etiquetas: part, cv
- **[BACKLOG] Pedidos em aberto** — Aceite: Dado vendas aprovadas ainda não entregues e outras já
  entregues ou canceladas, Quando escolho a visão "Em aberto", Então aparecem só as não entregues e
  não canceladas, pagas ou não, com a etapa de cada uma, e o total da visão soma só elas. Hoje as
  visões "Pendentes" e "Pendentes pgto." olham o pagamento, não a entrega (medido em `Index.tsx`,
  23/10/2026).
  - Pedido: P-054
  - Âncora: Visões da consulta (`Index.tsx`)
  - Fazer: Visão "Em aberto" pela etapa da venda, separada das visões de pagamento.
  - Hoje: part | Em parte | "Pendentes" e "Pendentes pgto." olham o pagamento (medido em `Index.tsx`, 23/10/2026)
  - Comunicação visual: ok | Sim | pedido sob encomenda em andamento
  - Clientes: *
  - Etiquetas: part, cv
- **[BACKLOG] Vendas que falta emitir nota** — Aceite: Dado uma venda paga sem nota e outra a receber
  sem nota, Quando escolho "Falta emitir nota", Então as duas aparecem; a venda com nota autorizada e
  a venda marcada para não emitir nota ficam de fora, e a nota rejeitada aparece com o motivo. Hoje a
  visão "Aguardando faturamento" exige `payment_status !== 'paid'`, então a venda paga sem nota não
  aparece em nenhuma visão de nota (medido em `Index.tsx`, 23/10/2026).
  - Pedido: P-055
  - Âncora: Visão "Aguardando faturamento" (`Index.tsx`)
  - Fazer: Visão que inclui a venda paga sem nota.
  - Hoje: part | Em parte | "Aguardando faturamento" exige venda não paga: a paga sem nota não aparece (medido em `Index.tsx`, 23/10/2026)
  - Comunicação visual: ok | Sim | nota no faturamento
  - Clientes: *, Techpress
  - Etiquetas: part, cv
- **[BACKLOG] Tipos de venda lançadas** — Aceite: Dado o período escolhido, Então a consulta mostra
  quantas vendas e quanto de cada tipo (balcão, oficina, online, reparo, entrega futura, venda
  agrupada), e clicar num tipo filtra a lista. Hoje a visão Origem conta e soma só balcão, oficina e
  online (medido em `Index.tsx`, 23/10/2026); reparo não entra, e assinatura fica numa tela à parte.
  - Pedido: P-056
  - Âncora: Visão Origem (`Index.tsx`)
  - Fazer: Incluir reparo, entrega futura e venda agrupada na contagem por tipo.
  - Hoje: part | Em parte | Origem conta só balcão, oficina e online (medido em `Index.tsx`, 23/10/2026)
  - Comunicação visual: ok | Sim | balcão, sob encomenda e instalação
  - Clientes: *
  - Etiquetas: part, cv

## Decisões pendentes [W]

Perguntas do documento "Casos de uso por tela" que só o [W] responde. Cada uma diz quais pedidos ela destrava.

- **[DECISÃO] D-01 · Saldo a favor vira regra no catálogo de Fluxos?**
  - Estado: Em aberto
  - Texto: Os casos propõem oferecer o saldo na próxima venda, e o vendedor pode recusar. A regra fica para a revisão dos fluxos, junto com os modelos e as configurações.
  - Destrava: P-004, P-011, P-015, P-017
  - Ligação: o documento não cita caso para esta decisão; a ligação com P-004, P-011, P-015, P-017 é inferida pelo assunto.
- **[DECISÃO] D-02 · Acima do limite de crédito: avisar ou bloquear?**
  - Estado: Em aberto
  - Opção: Avisar — A venda salva e mostra quanto passou do limite. É o que o sistema faz hoje, e é o que a Madereira Spilere quer.
  - Opção: Bloquear — A venda não salva e o carrinho fica como estava. A proposta é deixar a escolha por empresa.
  - Destrava: P-005, P-029, P-030
  - Ligação: o documento não cita caso para esta decisão; a ligação com P-005, P-029, P-030 é inferida pelo assunto.
- **[DECISÃO] D-03 · "Venda agrupada" é juntar várias vendas numa cobrança só?**
  - Estado: Em aberto
  - Texto: Os casos 9 e 19 seguem o agrupamento do Delphi. Se for outra coisa, os dois mudam.
  - Destrava: P-009
  - Ligação: também destrava P-019, que ainda não está no git.

## Como rodar a suíte
1. **E2E:** `npm run e2e:check` no harness do CI (e2e-gate) — vereditos viram manifesto via `npm run casos:results` (merge per-UC).
2. **Cadência:** rodar ao fim de toda mexida em Sells/Index. UC ❌ = regressão → lição + conserto.

## Trilha do tempo
- 2026-12-25 · [CC] +UC-VAPI-03 e 04: pela API, o que o pedido não traz fica como está (venda e despesa). A lista não muda. `last_run` 2026-12-24 → 2026-12-25 (G-6).
- 2026-11-26 · [W+C] Forma, sem UC novo: o menu "Visões" saiu e a lista passou a mostrar a barra de abas do módulo (`AbasVendas`, aba "Todas as vendas" ativa), a mesma das outras telas de Vendas. O subtítulo do cabeçalho passou a contar as vendas e o faturado de hoje e o estado das cobranças (estouradas, atrasando ou "tudo em dia"), como no protótipo. Decisões [W] 2026-11-25, itens 06 e 07 da conferência lista × protótipo. Teste `tests/js/sells-abas-modulo.test.tsx`.
- 2026-11-26 · [W+C] Forma, sem UC novo: botão "Colunas (N)" na linha de controles, como no protótipo (decisão [W] 2026-11-25, item 08). A pessoa liga, desliga e reordena as colunas que a tabela já tem (item 10: sem colunas novas); cada visão guarda a própria escolha; sem escolha, a tabela é a mesma de antes. Seleção e Venda são fixas; Comissão só com comissão ligada. Testes `tests/js/sells-colunas-lista.test.ts` e `tests/js/sells-colunas-modal.test.tsx`.
- 2026-11-26 · [W+C] Forma, sem UC novo: a visão salva "Hoje" passa a existir de verdade (vendas do dia, como no protótipo) e é com ela que a lista abre para quem nunca escolheu uma visão (decisão [W] 2026-11-25, item 08). Até aqui o id `hoje` carregava o rótulo "Pendentes pgto."; esse par virou o id `pendentes-pgto`. Quem já tinha uma visão gravada continua nela: a ROTA LIVRE pediu "Todas" em 2026-05-21 (#1311). Teste `tests/js/sells-visao-salva.test.ts`.
- 2026-11-12 · [F+C] **UC-SIDX-08** — o Excluir do menu ⋮ passa a avisar quando o servidor recusa (resposta 200 com `success:false`, ex.: venda com devolução). Antes a linha ficava sem explicação. Teste `tests/js/sells-index-excluir-recusa.test.tsx`.
- 2026-10-30 · [W+C] P-154: a bonificação fica fora do rodapé da lista, do faturado do dia, dos relatórios de venda e lucro e do saldo do cliente (UC-SBON-06..09).
- 2026-10-30 · [W+C] P-154: a bonificação aparece na lista, no drawer e na impressão/exportação em lote (UC-SBON-02..05). Pagamento rápido, criar OS, Caixa do dia e os totais de cliente na IA seguem só com venda comum.
- 2026-10-29 · [W+C] **UC-SDUP-04..06** (P-031): duplicar guarda a origem em `transactions.duplicated_from_id`; a linha mostra "Duplicada de" e o drawer mostra o vínculo nos dois sentidos, escopado por empresa. Menu ⋮ ganha **Duplicar**. Teste `SellsDuplicarContratoTest.php`.
- 2026-10-28 · [W+C] Decisões pendentes D-01, D-02, D-03 do documento "Casos de uso por tela", sem id de caso.
- 2026-10-27 · [F+C] Backlog "Emitir a nota com imposto faltando": a conferência antes de emitir segue o UC-TRB-33 (sem NCM sai com o NCM padrão, marcado para revisão), pedido da PraMoto. Sem id.
- 2026-10-23 · [M+C] Backlog "Casos pedidos em 2026-10-23": sinal, arte, estoque mínimo, saldo a favor, limite de crédito, pedido de compra do cliente, ISS retido, venda sem comissionado e venda agrupada, sem id e sem mudança de comportamento da tela.
- 2026-10-23 · [M+C] Backlog: faturar só parte da venda, da comparação com concorrentes (Omie), sem id.
- 2026-10-23 · [M+C] Backlog de venda duplicada com a origem, devolução total ou parcial, garantia e entrega futura, sem id.
- 2026-10-23 · [M+C] Backlog: emitir a nota com imposto ou dados do cliente faltando, sem id.
- 2026-10-23 · [M+C] Backlog: etapa da produção, pedidos em aberto, vendas que falta emitir nota e tipos de venda lançadas, sem id.
- 2026-10-23 · [M+C] Revalidado (G-6): a única mudança em `Index.tsx` depois do last_run 2026-10-20 é a barra de totais do #9672, que já é o UC-SIDX-06 desta tela. Nenhum UC foi reexecutado; last_run 2026-10-20 → 2026-10-23.
- 2026-10-20 · [M+C] **UC-SIDX-06 `[V0]`** — barra de totais do filtro abaixo da lista (US-SELL-017): os `totals` que o servidor já calculava passam a aparecer. A barra não mostra número quando a visão salva, a pílula Faturada/Cancelada ou a origem filtram só a página carregada. Teste `tests/js/sells-index-totais.test.tsx` na lane Vitest do `Frontend / Vite build`.
- 2026-10-20 · [M+C] Backlog da pesquisa de concorrentes (núcleo + comunicação visual), sem id e sem mudança de comportamento da tela; fontes no [registro da sessão](../../../../memory/sessions/2026-10-20-pesquisa-consulta-venda-concorrentes-cv.md).
- 2026-10-19 · [CC] **UC-SIDX-04 `[T0]` + UC-SIDX-05 `[V0]`** — pílula "Rascunhos" na consulta de vendas (pedido da ROTA LIVRE: a tela `/sells/drafts` não tinha ações e "era para estar junta na consulta de vendas"; decisão [W]: filtro dentro da consulta, mesmas ações da venda, totais de faturado só com venda final). Teste `SellsIndexRascunhosContratoTest.php` na lane Sells. A tela `/sells/drafts` segue no ar até ser aposentada em PR próprio (só ganhou o conserto do "Itens NaN").
- 2026-07-27 · [CC] **UC-SIDX-01 `[T0]` + UC-SIDX-02 `[V0]`** derivados pelo agent `sdd-from-source` ([ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md)) junto com o [SDD do módulo](../../../../memory/requisitos/Sells/SDD-tela-venda-v1.0.md) (`CU-SELL-32`/`CU-SELL-33`) + o teste `SellsIndexTenantContratoTest.php` + a lane nova `sells-pest.yml`. Achado que motivou o UC-SIDX-01: a derivação de `has_return` **não é escopada por `business_id`** em nenhum dos 2 sites medidos. **Convenção de id:** os novos usam 3 segmentos (`UC-SIDX-*`) porque o extrator de `scripts/governance/requisitos-status.mjs` exige `UC-XXX-NN` — os antigos `UC-S1x` ficam (renomear quebraria a citação dos testes que já os defendem, G-2). Ver SDD §9 D-4.
- 2026-07-03 · [CC] UC-S12 "ver que a venda já teve devolução (setinha de retorno)" + contrato em `SellsIndexCoworkPayloadTest.php` — restaura o indicador `has_return`/badge perdido no rewrite Cowork #1032 (payload React nunca selecionava `return_exists`). Incidente reportado por Guilherme @ biz=4 ROTA LIVRE. Ancorado no critério canônico `return_parent_id + type='sell_return'` (ADR 0264 G-2).
- 2026-07-01 · [CC] UC-S11 "Da lista, iniciar devolução" + spec no `sells-index.spec.ts` — fecha o gap por onde o menu de Ações sumiu no #1032 (adversário ancorado em ADR 0264/0256 + L-24: o que pega a regressão é UC+teste de comportamento, não gate de presença de charter). Refs #3488/#3494/#3499.
- 2026-06-11 · [CL] criado na Onda Q2 (mandato ONDAS-QUALIDADE) com UC-S10 + spec `sells-index.spec.ts`.
- 2026-06-22 · [CL] link "Caixa do dia" (`/vendas/caixa`) adicionado ao dropdown Visões de `Index.tsx` (tela viva órfã de navegação — `SellController@inertiaCaixa` → `Sells/Caixa/Index`, ADR 0192 Onda 6). `last_run` bumpado e UC-S10 rebaixado ✅→🧪 (G-7: prova e2e stale, não re-rodável fora do harness CI). Refs ADR 0264, ADR 0192.
- 2026-12-06 · [CL] UC-SIDX-09 (lote ux-vendas): aviso de busca fora da visão salva. Os UCs anteriores não mudam.
- 2026-12-10 · [L+C] revalidação G-6: a barra de abas do módulo ganhou a linha de cima e o recuo de 24px da Fabricação (`AbasVendas`), fecha com a linha de baixo (`linhaInferior`), e os KPIs ganharam 14px de respiro abaixo dela (`.os-kpis`). Só espaçamento; nenhum UC desta tela descreve o cabeçalho nem a barra, então nenhum muda. PR #12201.
- 2026-12-11 · [L+C] revalidação G-6: o cabeçalho da tabela ganhou a faixa `--bg-2` do protótipo (`prototipo-ui/cowork/Wagner/styles.css`, `.vd-aplus-table thead th`), a mesma nas 9 telas de Vendas; antes era da cor das linhas. O bloco do cabeçalho fixo em `sells-cowork.css` trocava o fundo para `--surface`. Só cor de fundo; nenhum UC muda.

---

## Núcleo da gráfica V3: painel da produção na gaveta da venda (US-SELL-083)

Bloco da frente F3 do núcleo da gráfica na Venda V3. A gaveta da venda (`SaleSheet.tsx`) ganhou o cartão do gerente
(`sale-sheet/CartaoDoGerente.tsx`), o painel das OS do PCP (`sale-sheet/ProducaoDaVenda.tsx`) e a vaga de faturar e
receber (`sale-sheet/FaturarReceber.tsx`, vazia até outra frente preencher). Os casos do cartão são UC-MOTOR-280..283
(`Modules/Forja/Resources/js/Pages/Forja/Motor/Index.casos.md`). Registrado em 2026-12-13 por [C], sem tela nova.

## UC-SH-01 · A gaveta mostra cada OS da venda com a etapa, a prova da arte e o material `[must]`
- **Persona:** balcão e vendedor da gráfica que abre a venda para responder "como está meu pedido?".
- **Como usa:** clica na linha da venda; abaixo do pipeline aparece "Produção (N OS)" com uma linha por OS.
- **Aceite:** Dado a venda V-900 com a OP 5 pronta (prova v2 aprovada, 3,75 m² de lona baixados) e a OP 6 na etapa "Aprovação do cliente" · Quando abro a gaveta · Então cada OS mostra a situação, a etapa atual com feitas × total (etapa cancelada não conta), o prazo, a prova mais recente e o material somado por material, só a quantidade · E venda sem OS não mostra o painel.
- **Âncora de contrato:** `App\Contracts\Producao\ProducaoDaVenda` · `Modules\Producao\Services\ProducaoDaVendaService` · `GET /sells/{id}/producao`.
- **Teste:** `tests/Feature/Sells/ProducaoDaVendaPainelTest.php` — `UC-SH-01 …` (lista sqlite do CI).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-02 · "Entregue" travado diz quantas OS faltam `[must]`
- **Persona:** quem tenta passar a venda para Entregue e recebe a recusa sem saber por quê.
- **Como usa:** abre a gaveta; acima das OS aparece "\"Entregue\" travado: 1 de 2 OS prontas".
- **Aceite:** Dado a venda num processo de venda de modelo com 1 de 2 OS prontas · Quando abro a gaveta · Então o painel diz que Entregue está travado e o motivo é o mesmo texto da guarda (`OsDaVenda::guardar`) · E com a OS que faltava cancelada o painel libera (cancelada não segura) · E no processo legado só conta as prontas, sem travar · E abrir o painel não muda etapa nenhuma.
- **Âncora de contrato:** `Modules\Producao\Services\OsDaVenda::placar` e `::guardar` (decisão do processo de venda do protótipo: "OS pronta ou entregue").
- **Teste:** `tests/Feature/Sells/ProducaoDaVendaPainelTest.php` — `UC-SH-02 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-03 · "Gerar link da prova" usa a Produção e a loja manda o link `[must]`
- **Persona:** vendedor ou arte-finalista que precisa mandar a prova ao cliente sem sair da venda.
- **Como usa:** na OS sem prova clica "Gerar link da prova", cola o link do arquivo e gera; depois copia o link ou clica "Abrir no WhatsApp", que abre a conversa do cliente com a mensagem pronta. Esperando o cliente: "Gerar link novo" (o anterior deixa de valer). Ajuste pedido: "Enviar nova prova", com o arquivo novo.
- **Aceite:** Dado uma OS sem prova com a etapa "Aprovação do cliente" pendente · Então a ação é `solicitar` com essa etapa · E esperando o cliente é `reenviar`, vencido sem resposta mostra "Link vencido" e segue `reenviar`, ajuste é `nova_prova` com o comentário do cliente, aprovada ou OS encerrada não tem botão · E o botão só aparece para quem tem `producao.access` · E a tela chama `POST /producao/ordens/{id}/aprovacao-arte` (ou `/reenviar`) da Produção, sem endpoint novo · E nada vai ao cliente sozinho: o envio automático segue a flag `PRODUCAO_ARTE_WHATSAPP` da Produção, desligada por padrão.
- **Âncora de contrato:** `Modules\Producao\Http\Controllers\AprovacaoArteController` · `EnvioDaProva` · regra 2 do núcleo da gráfica ("link é gerado e a loja copia ou abre o wa.me").
- **Teste:** `tests/Feature/Sells/ProducaoDaVendaPainelTest.php` — `UC-SH-03 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-04 · A produção da venda fica dentro da empresa e de quem vê a venda `[T0]` `[must]`
- **Persona:** qualquer empresa; o vendedor que só vê as próprias vendas.
- **Como usa:** não usa: é a garantia por trás do UC-SH-01..03.
- **Aceite:** Dado uma OS de outra empresa apontando para o mesmo número de venda · Quando abro a gaveta · Então ela não aparece · E venda de outra empresa ou inexistente responde 404 · E sem permissão de ver venda responde 403 · E quem só vê as próprias abre a dele e recebe 404 na de outro vendedor; o comissionado abre a venda em que comissiona.
- **Âncora de contrato:** [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) · as permissões do `SellController::sheetData` (`direct_sell.view`, `view_own_sell_only`, `view_commission_agent_sell`).
- **Teste:** `tests/Feature/Sells/ProducaoDaVendaPainelTest.php` — `UC-SH-04 [T0] …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-05 · Sem a Produção instalada a gaveta segue como antes `[must]`
- **Persona:** empresa que não usa o PCP (oficina, varejo).
- **Como usa:** abre a gaveta; nada de produção aparece.
- **Aceite:** Dado o módulo Producao desligado · Quando abro a gaveta · Então o contrato vazio do núcleo (`SemProducaoDaVenda`, `bindIf` no `AppServiceProvider`) responde sem OS e o painel não aparece · E o mesmo vale para o cartão do gerente sem a Forja (UC-MOTOR-283).
- **Âncora de contrato:** padrão dos contratos do núcleo com implementação no módulo (`App\Contracts\Motor\ConversaDoMotor` e o seu `Nulo`).
- **Teste:** `tests/Feature/Sells/ProducaoDaVendaPainelTest.php` — `UC-SH-05 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-06 · O dono decide o cartão do gerente na gaveta da venda e do orçamento `[must]`
- **Persona:** dono da gráfica que abre a venda (ou o orçamento) e vê ali o que o gerente propõe.
- **Como usa:** na gaveta, o bloco "O gerente propõe" mostra cada cartão com a mensagem exata que sairia; o dono aprova com o texto que viu, edita o texto e aprova, parqueia ou recusa escolhendo o motivo, sem ir à tela do motor. Decidido, o cartão continua ali com o estado novo.
- **Aceite:** Dado a venda V-70 com o lembrete do orçamento e o atraso da OP 6 · Quando o dono abre a gaveta · Então vê os dois cartões inteiros (texto, destinatário mascarado, estado) · E aprovar grava o mesmo recibo da tela do motor, com o hash do que ele viu · E o texto editado é o que vale · E hash de mensagem que mudou não aprova · E o vendedor não vê o bloco, outra empresa recebe 404 e o grupo de controle nunca aparece. Onda D do gerente (UC-MOTOR-300..310).
- **Âncora de contrato:** `App\Contracts\Motor\CartoesDoTrabalho` (passo 1: `GET /sells/{id}/cartoes-do-gerente`) · `GET /forja/motor/cartoes-do-trabalho` (passo 2) · `POST /forja/motor/{id}/decidir` · componente `Modules/Forja/Resources/js/Pages/Forja/Motor/_components/CartoesNoTrabalho.tsx` dentro de `sale-sheet/CartaoDoGerente.tsx`.
- **Teste:** `Modules/Forja/Tests/Feature/Motor/CartaoQueDecideNoTrabalhoTest.php` — `UC-MOTOR-300 …` a `UC-MOTOR-306 …` (lista sqlite do CI).
- **Status: ⬜** — Pest escrito em 2026-12-14; veredito pendente da lane.

<!-- Núcleo da gráfica V3: faturar e receber (frente F4, US-SELL-084). Bloco próprio, no fim do arquivo, para não
cruzar com os casos de outras frentes da gaveta. Faixa UC-SH-10..17 (começa 10 acima do último UC-SH, que não havia). -->

## Núcleo da gráfica V3 · faturar e receber na gaveta (US-SELL-084)

Faturar e receber na gaveta da venda (`Sells/_components/sale-sheet/FaturarReceber.tsx`): o checklist "Pronto para faturar" na aba Fiscal e o a receber na aba Pagamento, lidos de
`GET /sells/{id}/faturar-receber`. Aparece só com a flag da venda V3 (`useV3SellsGravar`). Teste de todos:
`tests/Feature/Sells/SellsFaturarReceberContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`).

## UC-SH-10 · O checklist diz o que falta para a nota, cada linha com onde arrumar `[must]`
- **Persona:** dona da gráfica (Wagner) ou o balcão — abre a venda entregue e quer saber se já dá para emitir a nota.
- **Como usa:** abre a venda na lista; na gaveta, vai na aba Fiscal, onde o bloco "Pronto para faturar" lista o que está certo e o que falta, antes das emissões.
- **Aceite:** Dado um orçamento sem entrega e a empresa sem certificado A1 · Quando abro a gaveta · Então as linhas "venda finalizada" e "certificado" aparecem como falta, cada uma com onde arrumar, e o resumo conta as faltas · E a entrega aparece como aviso, sem contar, porque não impede a nota (UC-SH-35) · E a linha "Nota fiscal emitida manualmente: emissão automática desligada." aparece como aviso, sem contar como falta · Quando a venda está finalizada, entregue, com a natureza fiscal decidida e certificado no prazo · Então o bloco diz "Tudo certo para emitir a nota." e nenhuma linha traz onde arrumar.
- **Âncora de contrato:** pedido do núcleo da gráfica na V3, frente F4 (2026-12-13) · porte do `ProntidaoDoFaturamento` (US-COMVIS-027).
- **Teste:** `SellsFaturarReceberContratoTest.php` — `UC-SH-10 …` (o checklist) · `tests/js/sells-sale-sheet-abas.test.tsx` — `UC-SH-10 …` (o lugar: só na aba Fiscal).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-11 · A linha da produção só aparece com OS do PCP e fica pronta com todas as OS concluídas `[must]`
- **Persona:** gráfica que produz por OS (banner, adesivo) e só fatura o que saiu da produção.
- **Aceite:** Dado uma venda sem OS · Então não há linha de produção · Dado a venda com 3 OS, uma concluída, uma em produção e uma cancelada · Então a linha diz "Produção por terminar: 1 de 2 OS prontas." com o painel da produção para acompanhar · Quando a segunda OS conclui · Então a linha fica pronta ("2 de 2").
- **Âncora de contrato:** `App\Contracts\Producao\ProducaoDaVenda::placar`, que a Produção responde com `Modules/Producao/Services/OsDaVenda::placar` (cancelada não conta), lido sem mudar a Produção.
- **Teste:** `SellsFaturarReceberContratoTest.php` — `UC-SH-11 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-12 · Os dados fiscais do cliente que faltam aparecem por nome, com o cadastro para arrumar `[must]`
- **Persona:** balcão que cadastrou o cliente às pressas e só descobre na emissão que falta o CEP.
- **Aceite:** Dado o cliente sem CPF/CNPJ, com UF escrita por extenso e CEP incompleto · Então a linha diz "Faltam dados fiscais do cliente: CPF/CNPJ, UF, CEP." e abre o cadastro do cliente · Dado um cliente contribuinte sem inscrição estadual · Então falta a inscrição estadual · Dado o consumidor final · Então a linha pede um cliente cadastrado · Dado o cliente completo · Então a linha fica pronta.
- **Âncora de contrato:** os campos que a NF-e lê do cliente (`NfeService::destinatarioDoContato`).
- **Teste:** `SellsFaturarReceberContratoTest.php` — `UC-SH-12 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-13 · Entregue vale pela entrega marcada ou pela etapa Entregue do processo `[must]`
- **Aceite:** Dado a entrega "Enviada" · Então a linha "entregue" vem como aviso e diz onde marcar, sem impedir a nota · Dado a entrega "Entregue" · Então fica pronta · Dado a venda sem entrega marcada mas na etapa `entregue` do processo · Então também fica pronta.
- **Teste:** `SellsFaturarReceberContratoTest.php` — `UC-SH-13 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-14 · Natureza fiscal, local com série e certificado A1 dizem o que falta e onde `[must]`
- **Aceite:** Dado o local da venda sem série desta empresa e sem série padrão · Então a linha do local avisa e abre as séries de numeração · Dado um produto da venda com natureza pendente · Então a linha diz o nome do produto, que na nota ele vai como mercadoria, e que quem decide é a empresa, no cadastro do produto, sem nome de permissão · Dado o certificado A1 vencido (e um válido só em outra empresa) · Então a linha diz a data em que venceu e abre a configuração fiscal.
- **Âncora de contrato:** `NaturezaFiscalService` (D-NATUREZA; quem decide é a empresa, UC-NFTR-32) · regra do local com série do `OsViraVenda`.
- **Teste:** `SellsFaturarReceberContratoTest.php` — `UC-SH-14 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-15 · A receber, vencido, recebido em parte e recebido saem do Financeiro, e "Receber" é a baixa de lá `[V0]` `[must]`
- **Persona:** quem cobra o cliente na retirada do banner.
- **Como usa:** na aba Pagamento da gaveta, no mesmo cartão do resumo Total/Pago/Saldo, vê o vencimento e a situação do título (o recebido e o em aberto do Financeiro só aparecem quando discordam da venda); com acesso ao Financeiro, informa valor e forma e clica em "Receber".
- **Aceite:** Dado a venda de 60,00 com título aberto vencendo em 10 dias · Então "A receber", 60,00 em aberto · Com o vencimento ontem · Então "Vencido" · Quando o Financeiro baixa 25,00 · Então "A receber (recebido em parte)", 35,00 em aberto e 25,00 recebidos, conferido também pela soma das baixas gravadas · Quitado · Então "Recebido" com a data da baixa · Dado a venda paga no caixa, sem título vivo · Então "Recebido no caixa.".
- **Âncora de contrato:** baixa do Financeiro (`UnificadoController::baixar`, baixa parcial vira título filho quitado) · porte do `RecebimentoDaOs` (US-COMVIS-027).
- **Teste:** `SellsFaturarReceberContratoTest.php` — os dois `UC-SH-15 …` (leitura e o POST real da baixa) · `tests/js/sells-sale-sheet-abas.test.tsx` — os três `UC-SH-15 …` (o cartão único na aba Pagamento, o aviso quando o Financeiro discorda e a gaveta relida depois do "Receber").
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-30 · O campo Valor vem com a parcela que o "Receber" vai receber `[V0]` `[must]`
- **Persona:** quem recebe a parcela do cliente pela gaveta da venda.
- **Como usa:** abre a venda em parcelas, aba Pagamento; vê "Parcela 1 de 3", o vencimento e o valor dela já no campo; clica em "Receber" e a próxima parcela aparece no lugar.
- **Aceite:** Dado a venda de 80,00 em 26,67 · 26,67 · 26,66, com a chave `crediario` desligada ou ligada · Quando abro a gaveta · Então diz "1 de 3" e propõe 26,67, e não 80,00 · Quando recebo o proposto três vezes · Então propõe 26,67, 26,67 e 26,66, as baixas gravadas são essas e o aberto fica em zero · Dado 10,00 recebidos da 1ª · Então propõe 16,67 · Dado a 1ª vencida há 30 dias e a chave `juros_no_crediario` com 2% e 8% · Então propõe 29,33 (26,67 + 0,53 + 2,13) · Dado a venda sem parcelas · Então propõe o aberto inteiro e não fala em parcela.
- **Âncora de contrato:** `RecebimentoDaVenda::aCobrar()` e `parcelaDaVez()`: o título do botão, o valor e o número da parcela saem do mesmo título, o primeiro em aberto pelo vencimento.
- **Regressão que defende:** até 2026-12-29 a venda da V3 em parcelas, sem a chave `crediario`, propunha a soma das parcelas em aberto, e o botão recebia só a primeira.
- **Teste:** `tests/Feature/Sells/SellsRecebeNaContaDaParcelaContratoTest.php` — os três `UC-SH-30 …` · `tests/js/sells-sale-sheet-abas.test.tsx` — os dois `UC-SH-30 …` · `tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php` (a mesma proposta sem a chave da loja).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-31 · Valor acima da parcela não é registrado pela metade em silêncio `[V0]` `[must]`
- **Persona:** quem recebeu do cliente mais que uma parcela e digita o total no campo.
- **Aceite:** Dado a parcela de 500,00 de uma venda com 1.520,00 em aberto · Quando digito 1.520,00, ou 500,01 · Então a gaveta avisa que falta receber 500,00 desta parcela, que esse valor vem primeiro e que a próxima aparece em seguida, o "Receber" fica travado e nada é enviado · Quando volto para 500,00 ou menos · Então o aviso some e o botão recebe · Na última parcela, ou na venda sem parcelas, o aviso só pede para digitar até o que falta.
- **Por que travar, e não só avisar:** a baixa do Financeiro corta no aberto do título o que vier a mais. Deixar clicar seria registrar menos do que entrou no caixa. A regra da baixa não muda, porque outras telas a usam.
- **Âncora de contrato:** `BaixaManual::gravar()` (`min` do informado com o aberto) · `aReceberAgora()` em `FaturarReceber.tsx`, o mesmo número para o campo e para o limite.
- **Teste:** `tests/js/sells-sale-sheet-abas.test.tsx` — os dois `UC-SH-31 …` (o aviso e a trava) · `tests/Feature/Sells/SellsRecebeNaContaDaParcelaContratoTest.php` — `UC-SH-31 …` (80,00 enviados numa parcela de 26,67 gravam 26,67).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-33 · O aviso da emissão automática diz a verdade da empresa `[T0]` `[must]`
- **Persona:** quem confere a venda antes de emitir a nota.
- **Aceite:** Dado a emissão automática ligada no sistema e desligada na empresa · Quando abro a ficha da venda · Então leio "Nota fiscal emitida manualmente: emissão automática desligada.", o mesmo que a tela Tributação · Dado as duas ligadas · Então leio "Emissão automática da nota ligada nesta empresa." · E a escolha de outra empresa não muda o aviso desta.
- **Âncora de contrato:** `RecebimentoDaVenda::emissaoLigada()`, com as duas chaves que `EmitirNfceAoFinalizarVenda` exige.
- **Teste:** `SellsFaturarReceberContratoTest.php` — `UC-SH-33 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-35 · A lista "Pronto para faturar" diz o mesmo que os botões de emitir `[must]` `[fiscal]`
- **Persona:** quem abre a venda para emitir a nota e lê a lista antes de tocar no botão.
- **Aceite:** Dado uma venda que a NF-e e a NFC-e aceitam, ainda não entregue e com produto sem natureza dita · Então leio "Tudo certo para emitir a nota.", e a entrega e a natureza vêm como aviso, sem a palavra "falta" · Dado a empresa sem certificado e sem NCM padrão · Então leio "Faltam 2 itens", com as duas de uma vez, cada uma com o botão que resolve, e nenhum dos dois botões deixa emitir · Dado o cliente sem CPF ou CNPJ · Então a NFC-e está certa e falta 1 item para a NF-e, na lista e na prévia · Dado só serviço · Então a lista responde pela NFS-e · E ver a lista não grava nota nem gasta número.
- **Regressão que defende:** até 2026-12-31 a lista tinha conta própria e dizia "Faltam 2 itens para emitir a nota" com o botão ligado e a nota saindo. E a NF-e para cliente sem CPF ou CNPJ passava na prévia, gastava o número e falhava na assinatura como erro nosso.
- **Âncora de contrato:** `App\Contracts\Fiscal\RecusasDoEmitir`, que a NF-e e a NFS-e respondem montando a nota como a emissão monta · `RecusaDaNota::de()`, a frase única das recusas · `ClienteDaNfe::exigir()`.
- **Teste:** `Modules/NfeBrasil/Tests/Feature/ConferenciaDasNotasTest.php` — os oito `UC-SH-35 …` (lista e botões de verdade) · `Modules/NFSe/Tests/Feature/NfseSemAjudaTest.php` — `UC-SH-35 …` · `SellsFaturarReceberContratoTest.php` — `UC-SH-35 …` · `tests/js/sells-sale-sheet-abas.test.tsx` — `UC-SH-35 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-16 · Venda e título de outra empresa não aparecem `[T0]` `[must]`
- **Aceite:** Dado uma venda de outra empresa · Quando peço o faturamento dela · Então 404 · E um título gravado na outra empresa com o id desta venda não vira a receber aqui. Controle positivo: a venda da própria empresa abre.
- **Âncora de contrato:** [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `SellsFaturarReceberContratoTest.php` — `UC-SH-16 [T0] …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-17 · Permissão e flag: quem não vê vendas não lê; o botão Receber segue o Financeiro; o bloco segue a V3 `[must]`
- **Aceite:** Dado um usuário sem permissão de ver vendas · Então 403 · Dado quem só vê as próprias vendas · Então a venda de outro vendedor é 404 e a dele abre · Dado um vendedor sem acesso ao Financeiro · Então o botão "Receber" não aparece · E com a flag `useV3SellsGravar` desligada (padrão) o bloco não aparece; ligada, aparece · E a lista só é montada para a aba Fiscal, e some na empresa sem o fiscal no pacote.
- **Teste:** `SellsFaturarReceberContratoTest.php` — `UC-SH-17 …` · `tests/js/sells-sale-sheet-abas.test.tsx` — `UC-SH-17 …` (sem o fiscal no pacote).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-18 · Orçamento abre na Venda V3 pela gaveta `[must]`
- **Desde 2026-12-21 (UC-V442 de `CreateV3.casos.md`):** o rascunho também tem "Abrir na V3".
- **Aceite:** Dado um orçamento gravado e quem pode alterar venda · Quando abro a venda na gaveta · Então aparece "Abrir na V3", que reabre o orçamento na V3 com as medidas de cada item (UC-V419) · E numa venda final o botão não aparece · E sem permissão de alterar venda também não.
- **Teste:** `SellsEditV3MedidasContratoTest.php` — `UC-SH-18 …` (cobre orçamento × venda final; a permissão de alterar segue `direct_sell.update`/`so.update`, sem teste próprio).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-19 · Recebeu no Financeiro, a venda fica paga (ou paga em parte) na lista, sem pagamento inventado `[V0]` `[T0]` `[must]`
- **Persona:** quem cobra pelo Financeiro (Visão Unificada ou o botão "Receber" da gaveta) e depois olha a lista de vendas.
- **Como usa:** baixa o título da venda no Financeiro; a lista de vendas, os KPIs "a receber" e o filtro de pagamento passam a mostrar a venda paga ou paga em parte.
- **Aceite:** Dado a venda final de 60,00 com título de 60,00 · Quando o Financeiro baixa 60,00 · Então `payment_status = paid`, a soma das baixas é 60,00 e a venda não ganha `transaction_payments` · E o título segue quitado (não é cancelado) · Quando baixa só 25,00 · Então `partial`, e o título original fica em 35,00 mesmo depois de o núcleo recalcular a venda · Quando a baixa é estornada · Então volta a `due` · Dado 20,00 já pagos no caixa (que viraram baixa) · Quando o Financeiro baixa os 40,00 restantes · Então `paid`, com 60,00 de baixas (não 80,00) e só o pagamento do caixa na venda · E título ou venda de outra empresa nunca muda.
- **Âncora de contrato:** `App\Services\Sells\PagamentoDaVendaPeloFinanceiro` (só grava a situação, pela mais avançada entre Financeiro e núcleo, por UPDATE direto sem evento de modelo) · chamado por `UnificadoController::baixar` e pela baixa em lote · `TransactionUtil::updatePaymentStatus` mantém a situação que o Financeiro gravou e ainda sustenta. Fecha a lacuna do passo 8 do UC-V421.
- **Teste:** `tests/Feature/Sells/SellsPagamentoPeloFinanceiroContratoTest.php` — os cinco `UC-SH-19 …`; e o passo 8 do `GraficaVirtualJornadaTest.php` (UC-V421).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-21 · Venda recebida no Financeiro mostra o valor pago em toda tela, e sai do "a receber" `[V0]` `[T0]` `[must]`
- **Persona:** quem recebeu pelo Financeiro e abre a venda, a lista ou a Visão geral.
- **Aceite:** Dado a venda de 60,00 recebida no Financeiro em 25,00 · Então a lista, a gaveta e a página da venda mostram pago 25,00 e falta 35,00, e o "a receber" conta 35,00 · Quando entram os outros 35,00 · Então pago 60,00, falta 0,00, "a receber" 0,00 e a venda segue sem pagamento inventado · Dado 20,00 pagos no caixa · Então contam uma vez só · E perda e compensação não viram pago · E outra empresa não vê nada. · Dado um dia com venda à vista, parcial, recebida, com recebimento desfeito, paga metade no caixa e devolvida em parte · Então a lista (rodapé e linhas), a Caixa do dia, a Visão geral e o relatório de compras e vendas dão o mesmo "a receber", igual aos títulos abertos do Financeiro mais a devolução que abateu a parcela (a devolução tem linha própria nessas telas). · Dado a mesma venda no recibo impresso, na fatura e no link de pagamento do cliente, na mensagem pronta e na ficha · Então pago e falta são os mesmos, e o link não cobra o que já entrou · Dado as seis contas de um cliente, ou de um fornecedor (à vista, em parte, paga no Financeiro, estornada, metade em cada lado, em aberto) · Então o saldo, o extrato (com a linha de cada baixa), a ficha, o relatório de clientes e fornecedores, a lista antiga, as compras, as despesas e o painel dão a mesma falta. · E a aba Vendas da ficha e o total em aberto da lista de clientes também.
- **Âncora de contrato:** `PagamentoDaVendaPeloFinanceiro::pagos()` (o maior entre o núcleo e o Financeiro, a mesma conta da situação do UC-SH-19) e `recebidoSoNoFinanceiro()`, usado por todo total; `pagoNaTela()` e `completarPago()` para a linha, `lancamentosSoNoFinanceiro()` para o extrato. Nenhuma tela refaz a conta.
- **Origem:** ensaio nas telas em 2026-12-25: a venda dizia "Pago" e "Falta" o total ao mesmo tempo.
- **Teste:** `tests/Feature/Sells/SellsPagamentoPeloFinanceiroContratoTest.php` — os quatro `UC-SH-21 …`; `tests/Feature/Sells/PagoNoFinanceiroEmTodasAsTelasContratoTest.php` — os `UC-SH-21 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-20 · A venda abre ao lado da conversa da Jana, sem o menu e cabendo em 576px `[must]`
- **Persona:** quem conversa com a Jana na tela única e pede para ver a venda de que ela fala.
- **Como usa:** no registro aberto ao lado, troca "Resumo" por "Tela"; aparece esta tela, pelo link da ficha (`/sells?open={id}`) com `lado=1`, num quadro de cerca de 576px.
- **Aceite:** Quando a tela abre com `lado=1` a 576px · Então não há o menu do sistema (moldura `lado`, UC-SHELL-09) · E a gaveta da venda abre sozinha, inteira na largura do quadro · E não há rolagem lateral · E não há erro de JS nem falha crítica ou séria de acessibilidade. Mesma rota, mesmo controlador e mesma gravação da tela inteira (UC-JUNICA-32).
- **Teste:** `tests/Browser/Sells/VendaAoLadoBrowserTest.php` — os dois `UC-SH-20 …` (step "E2E de render · venda ao lado" do `visual-regression.yml`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-22 · O cliente paga a venda pela página do link `[V0]`
- **Persona:** cliente da empresa que recebeu o link de pagamento da venda.
- **Aceite:** Dado o link de pagamento ligado e uma venda finalizada em aberto · Quando o cliente abre a página e paga · Então o valor cobrado é o que falta, entra um pagamento só e ele volta à mesma página, com a venda paga · E, com o cartão recusado, volta à página com o aviso e nada é gravado · E sem o link da venda, com a função desligada ou com a venda não finalizada, a resposta é "não encontrado".
- **Teste:** `tests/Feature/Sells/PagamentoPeloLinkContratoTest.php` — os três `UC-SH-22 …` (operadora de cartão simulada).
- **Status: 🧪**

## UC-SH-23 · O link cobra o cartão uma vez só, e diz a verdade quando não há o que cobrar `[V0]` `[must]`
- **Persona:** cliente que abriu o link em duas telas, tocou duas vezes, ou cuja venda foi juntada a outra cobrança.
- **Aceite:** Dado três envios do mesmo link no mesmo instante · Então o cartão é cobrado uma vez e entra um pagamento · E a cobrança vai em centavos inteiros, com a chave de repetição da venda com aquele cartão · Dado uma venda de 100,00 juntada com a devolução de 30,00 numa cobrança de 70,00 em aberto · Então a página mostra que faltam 70,00 e manda falar com a loja, sem botão de pagar e sem dizer que está paga · Dado o cartão cobrado e o pagamento que não gravou · Então o cliente recebe o código da cobrança e o aviso de não pagar de novo, e o registro do servidor guarda o mesmo código · Dado que a primeira gravação falhou por disputa no banco · Então grava de novo, uma vez, sem cobrar outra · Dado que a operadora demora a responder · Então venda, compra e despesa novas da empresa gravam na hora, quem recebe a mesma venda no Financeiro espera e não recebe em dobro, e cada chamada à operadora espera no máximo 20 segundos.
- **Teste:** `tests/Feature/Sells/LinkDePagamentoJuntoTest.php` (os dois, com processos de verdade) e os `UC-SH-23 …` de `tests/Feature/Sells/PagoNoFinanceiroEmTodasAsTelasContratoTest.php`; operadora de cartão simulada.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-24 · Quem vai mexer na dívida espera o cartão do link acabar `[V0]`
- **Persona:** quem agrupa, renegocia ou dá destino a um pagamento no Financeiro enquanto o cliente paga a mesma venda pelo link.
- **Aceite:** Dado uma venda de 60,00 sendo paga no cartão pelo link · Quando alguém agrupa ou renegocia essa conta com outra de 30,00, ou aplica nela um pagamento sem destino · Então espera a operadora responder e é recusado, porque a conta já está paga · E entram 60,00 uma vez só, a outra conta segue com 30,00 em aberto e o pagamento sem destino segue pendente.
- **Âncora de contrato:** `PagamentoDaVendaPeloFinanceiro::origensDosTitulos()` antes da transação e `travarConta()` dentro dela.
- **Teste:** `tests/Feature/Sells/LinkDePagamentoJuntoTest.php` — `UC-SH-24 …` (dois processos de verdade, nas três ações); operadora de cartão simulada.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-25 · O que entrou só pelo Financeiro conta no "PIX hoje" e diz a forma na lista `[V0]` `[T0]` `[must]`
- **Persona:** quem recebe pelo Financeiro e acompanha o dia pela lista de vendas.
- **Aceite:** Dado três vendas de hoje: uma de 60,00 recebida em PIX pelo Financeiro, uma de 60,00 com 20,00 em dinheiro na venda e 40,00 em PIX pelo Financeiro, e uma de 30,00 paga em PIX na própria venda · Então "PIX hoje" soma 130,00 · E a coluna Pagamento diz "PIX", "Dinheiro + PIX" e "PIX" · Dado o boleto que já lançou o pagamento na venda · Então conta uma vez só · E baixa desfeita, perda, venda de ontem e venda de outra empresa não entram · E a lista lê a página inteira de uma vez, sem uma consulta por linha.
- **Âncora de contrato:** `PagamentoDaVendaPeloFinanceiro::recebimentosForaDaVenda()`, com a mesma regra do boleto de `entradasForaDaVenda()`. Segue sendo o PIX das vendas feitas hoje, como era.
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` — os três `UC-SH-25 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-32 · O que se recebe pelo Financeiro aparece no Histórico da venda `[V0]` `[T0]` `[must]`
- **Persona:** quem abre a venda para saber quando, como e com quem o cliente pagou.
- **Aceite:** Dado uma venda de 60,00 · Quando recebo 25,00 pelo "Receber" da gaveta, ou pela tela do Financeiro · Então o Histórico da gaveta e da página da venda ganha "Recebimento" com 25,00, a forma, "Pelo Financeiro", a hora da empresa e o nome de quem recebeu · E a parcela recebida em parte também aparece · E o valor é o mesmo da aba Pagamento; multa, juros, desconto e o dia do recebimento, quando não é o do registro, vão na linha de baixo · Quando o recebimento é desfeito · Então entra "Recebimento desfeito", em vermelho, com quem desfez, e o recebimento continua na lista · Dado um pagamento feito na própria venda, corrigido depois, ou um boleto que já lançou o pagamento nela · Então aparece uma vez só, como antes · E perda e compensação não são recebimento · E baixa, título ou venda de outra empresa não aparecem, e quem não pode ver o histórico é recusado na rota.
- **Âncora de contrato:** `PagamentoDaVendaPeloFinanceiro::historicoForaDaVenda()`, com a mesma busca de `recebimentosForaDaVenda()` (UC-SH-25), lido por `SaleHistoryController::timelineUnified()`. Só leitura.
- **Fora:** o recebido na parcela de um agrupamento é do grupo, não da venda, como na aba Pagamento.
- **Teste:** `tests/Feature/Sells/SellsPagamentoPeloFinanceiroContratoTest.php` — os quatro `UC-SH-32 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-26 · A apresentação, a mensagem e o PDF da venda dizem a empresa, quem vendeu e a forma pelo nome `[must]`
- **Persona:** vendedor que apresenta ou manda o resumo ao cliente.
- **Aceite:** Dado uma venda paga em duas formas · Quando abro a apresentação, o PDF ou a mensagem pronta · Então leio as formas pelo nome ("PIX + Boleto"), sem `custom_pay_1`, também a recebida pelo Financeiro · E a apresentação e o PDF dizem o nome da empresa (nunca o do sistema) · E o PDF diz quem vendeu e o valor pago de verdade, sem o troco · E o botão "Baixar PDF" tem o fundo dos vizinhos, sem o texto de trás aparecendo.
- **Fora:** o resumo impresso na gaveta é o UC-VSHOW-42 e o UC-VSHOW-43 (`Show.casos.md`).
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` e `tests/js/sells-tela-da-venda.test.tsx` — os `UC-SH-26 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-28 · "Criar OS" só para a empresa que trabalha com ordem de serviço `[must]`
- **Persona:** loja de roupa, clínica ou escritório, que não abre OS a partir da venda.
- **Aceite:** Dado um plano sem oficina, produção, comunicação visual, assistência nem fabricação · Quando abro a gaveta · Então não há a seção "Ordem de Serviço" · Dado qualquer um deles no plano, uma empresa sem licença para ler, ou que já criou OS de uma venda · Então a seção aparece, com o texto em português simples.
- **Âncora de contrato:** `App\Services\Sells\OrdemDeServicoNaVenda` (o plano da empresa, quem quer que esteja olhando).
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` e `tests/js/sells-tela-da-venda.test.tsx` — os `UC-SH-28 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-29 · Quem atendeu fica na linha da venda, mesmo com o nome do cliente em duas linhas
- **Persona:** balconista que lê a lista na horizontal.
- **Aceite:** Dado um cliente de nome comprido, que ocupa duas linhas · Quando olho a lista · Então "Atendido por" fica no meio da linha, alinhado com as outras colunas, e a linha que separa uma venda da outra é contínua.
- **Teste:** `tests/js/sells-index-tabela-acessivel.test.tsx` — `UC-SH-29`; o alinhamento em si se confere na tela.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-19 · Filtro que terminou ontem não é "antigo" `[must]`
- **Persona:** quem abre a lista com um filtro personalizado salvo.
- **Aceite:** Dado hoje 20/12 · Quando o filtro salvo termina em 20/12 ou 19/12 · Então a faixa "Filtro antigo escondendo vendas novas" não aparece e o chip fica normal, de manhã ou à noite · Quando termina em 18/12 · Então a faixa aparece e o chip fica marcado.
- **Revalidação 2026-12-21 (G-6):** a tela lia a data final em UTC (21h do dia anterior em Brasília) e marcava como antigo o filtro que terminou ontem. Agora compara o dia local (`hojeLocal`). Os demais UCs não mudam.
- **Teste:** `tests/js/sells-filtro-de-data-antigo.test.tsx` — `UC-SIDX-19` (Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-20 · A gaveta "Emitir cobrança" dá para ler nos dois temas `[must]`
- **Persona:** quem cobra pela gaveta da venda, no balcão, com o sistema no tema escuro.
- **Como usa:** abre a venda, clica em "Emitir cobrança", confere pagador e valor, escolhe o tipo e o vencimento; ou reabre uma cobrança em aberto para mostrar o código ao cliente.
- **Aceite:** Dado o tema claro ou o escuro · Quando abro a gaveta · Então a superfície e o texto seguem o tema (nada de cor fixa) · Quando aperto Esc · Então fecha só a cobrança, a venda continua aberta e o foco volta ao botão · Dado uma cobrança em aberto por qualquer gateway, mesmo um que a tela não conhece · Então ela aparece com o código para pagar.
- **Âncora de contrato:** gaveta do DS (`@/Components/ui/sheet`) · [ADR UI-0013](../../../../memory/requisitos/_DesignSystem/adr/ui/0013-constituicao-ui-v2-camadas.md) · defeito visto em produção em 2026-12-22 (texto claro sobre fundo branco no tema escuro).
- **Não muda:** o que é enviado ao emitir (tipo, vencimento, chave de idempotência) nem o valor.
- **Teste:** `tests/js/sells-cobranca-gaveta-tema.test.tsx` — os `UC-SIDX-20 …` (Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-41 · Emitir NF-e em lote emite de verdade e diz o resultado de cada venda `[V0]` `[must]`
- **Persona:** quem fatura no fim do dia, com várias vendas prontas.
- **Aceite:** Dado três vendas marcadas · Quando mando emitir · Então cada uma passa pela mesma emissão da nota única, uma por vez, e a lista mostra o número da nota autorizada ou o motivo de cada recusa · Quando mando parar · Então as que faltam não são emitidas · Dado uma nota sem resposta · Então ela não conta como autorizada.
- **Regressão que defende:** até 2026-12-24 a janela sorteava o resultado e inventava o protocolo; nenhuma nota saía.
- **Teste:** `tests/js/sells-emitir-nota-lote.test.tsx` — os `UC-SIDX-41 …` (Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-43 · Cancelar a venda pelo menu da linha `[must]`
- **Persona:** quem atende o balcão e precisa cancelar sem procurar o botão na gaveta.
- **Aceite:** Dado uma venda que segue as etapas · Quando clico em "Cancelar venda…" no menu da linha · Então a gaveta abre já perguntando, com a mesma ação, permissão e motivo do painel Etapa, e só cancela em "Cancelar a venda" (o outro botão é "Voltar") · E a pergunta diz em português o que acontece com o estoque e a conta a receber · Dado dinheiro recebido ou nota que não se cancela · Então nada muda e o motivo aparece · E sem permissão, ou numa etapa sem cancelamento, a tela avisa · E rascunho, venda cancelada e venda fora das etapas não mostram o item.
- **Teste:** `tests/js/sells-cancelar-pela-lista.test.tsx` — os `UC-SIDX-43 …` (Vitest do `Frontend / Vite build`).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-49 · Editar e Excluir só para quem pode `[must]`
- **Fonte:** percurso das telas com pessoas que erram, 01/01/2027, a pedido de [W].
- **Aceite:** Dado quem não edita, ou não exclui, aquela venda · Quando abro o menu da linha · Então a opção não aparece · E a resposta da lista segue as permissões que o servidor confere ao gravar (rascunho e cotação têm as delas) · E o resto do menu não muda.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` e `tests/js/sells-index-excluir-recusa.test.tsx` — `UC-SIDX-49`.
- **Regressão que defende:** a pessoa confirmava a exclusão e só então lia "Falha ao excluir a venda.".
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-47 · A gaveta abre com os itens da venda à vista `[must]`
- **Persona:** quem atende o telefone e precisa dizer o que tem na venda sem rolar a tela.
- **Aceite:** Dado uma venda com ordens de serviço, num monitor de 720 px de altura · Quando abro a gaveta · Então a produção vem numa linha ("Produção (2 OS) · 0 de 2 prontas", e "Entregue" travado quando está), um clique abre as OS, e o primeiro item aparece sem rolar · E se o cliente pediu ajuste na arte, ou o link venceu, ela já abre sozinha · E no rodapé ficam cobrança, Imprimir, Ver tela e Devolução; Resumo em A4 e Apresentar em tela cheia ficam em "Mais ações" · E o botão da etapa não repete o destino: "Ir para Faturado", e não "Ir para Faturado → Faturado" · E a gaveta usa a letra e o tema (claro ou escuro) do resto do sistema · E Esc com um menu aberto fecha só o menu · E no celular o nome do item ocupa a linha inteira, com quantidade e valores embaixo.
- **Vale para todas as empresas** que abrem a gaveta da venda; a linha da produção, só para quem usa a Produção.
- **Teste:** `tests/js/sells-gaveta-itens-a-vista.test.tsx` — os `UC-SIDX-47 …` (Vitest do `Frontend / Vite build`); a altura, na foto de 1280 × 720.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-34 · A gaveta mostra o total de cada linha como o cliente pagou `[V0]` `[must]`
- **Persona:** quem confere a venda com o cliente ao telefone.
- **Aceite:** Dado uma linha de 259,50 com 10% e outra de 4 × 80,00 com 5,00 a menos por peça · Quando abro a gaveta · Então leio 233,55 e 300,00, e a soma é o total da venda.
- **Regressão que defende:** a gaveta tirava o número do desconto como se fosse sempre reais da linha inteira (249,50 no lugar de 233,55).
- **Âncora de contrato:** `PrecoPagoDaLinha::daPropriaLinha()`, a mesma conta do orçamento em PDF e da ordem de entrega (UC-V465). Só leitura.
- **Teste:** `tests/Feature/Sells/GraficaVendaComMedidaTest.php` — `UC-SH-34 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SH-36 · A gaveta explica o desconto do item `[should]`
- **Persona:** quem confere a venda com o cliente ao telefone.
- **Aceite:** Dado 5,19 m² a 50,00 com 20% no item · Quando abro a gaveta · Então leio 50,00, "desconto de R$ 51,90" e 207,60. Antes, 50,00 × 5,19 = 207,60, sem explicação. Item sem desconto, ou com o preço já líquido, fica como sempre.
- **E** com o acesso de suporte aberto, a gaveta começa embaixo da faixa vermelha.
- **Teste:** `tests/js/sells-tela-da-venda.test.tsx` — `UC-SH-36 …` · `tests/Feature/Sells/GraficaVendaComMedidaTest.php` — `UC-VSHOW-54 …` (o valor).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-48 · A lista diz a unidade certa, e bonificação não é pendência `[V0]` `[must]`
- **Persona:** quem acompanha as vendas do dia numa gráfica.
- **Aceite:** Dado uma venda de 5,19 m² e uma bonificação a prazo · Quando abro a lista · Então leio "Lona · 5,19 m²" (antes, "5un"), e a bonificação diz "Bonificação" e "Sem cobrança", sem botão de receber, fora de Pendentes e de Atrasadas, como o número das abas já contava. Quem vende por unidade segue lendo "2un". Venda com devolução abatida da conta e sem dinheiro diz "Abatida por devolução", e não "No Financeiro".
- **E** o cliente padrão que nasceu "Walk-In Customer" aparece como "Consumidor final", na lista, na gaveta e na página da venda. O cadastro não muda.
- **E** "Cancelar venda…" só aparece no menu da linha para quem a gaveta deixa cancelar.
- **Âncora de contrato:** `QuantidadeNaLista`, `Transaction::filtrarSemBonificacao()`, `StageActionPolicy`.
- **Teste:** `tests/Feature/Sells/GraficaVendaComMedidaTest.php` — `UC-SIDX-48 …` e `UC-VCAN-20 …` (a permissão) · `tests/js/sells-cancelar-pela-lista.test.tsx` — `UC-SIDX-48 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-50 · O cliente aparece inteiro na lista, no computador e no celular `[must]`
- **Persona:** quem procura uma venda pelo nome do cliente, no balcão ou no celular.
- **Aceite:** Dado uma venda de "Padaria Fictícia Ltda" · Quando abro a lista num notebook de 1366 · Então o nome sai numa linha só, até umas 26 letras, e em duas acima disso (antes, em três ou quatro). No celular · Então cada venda é um cartão: número com a data embaixo, total e menu em cima, na mesma linha mesmo com "2026-0001" e total de R$ 1.000 ou mais, o cliente inteiro embaixo, depois a situação e o pagamento, sem rolar para o lado.
- **E** no celular saem do cartão quem atendeu e a origem, que continuam na venda aberta; os ícones que só apareciam com o mouse ficam no menu da linha, com botão de tamanho para o dedo. Pago, A receber, loja e comissão aparecem quando a visão os tem.
- **E** venda de dois itens diz "(+1 item)", e não "(+1 itens)".
- **Teste:** `tests/js/sells-index-tabela-acessivel.test.tsx` — os `UC-SIDX-50 …`; "(+1 item)", em `tests/Feature/Sells/GraficaVendaComMedidaTest.php` (UC-SIDX-48); a largura, nas fotos de 1366 e 390.
- **Status: 🧪**

## UC-SIDX-44 · Os cartões do dia não mudam com o filtro da lista `[V0]` `[must]`
- **Persona:** quem deixa a lista em "Pendente" para cobrar e olha quanto vendeu hoje.
- **Aceite:** Dado vendas de hoje e a lista em qualquer pílula, busca ou página · Quando a tela abre · Então "Faturado hoje", "Ticket médio", "Pagos hoje" e a divisão por origem somam todas as vendas de hoje, e o "vs ontem" compara esse mesmo total · E as vendas contadas são as que a pessoa vê na lista · E orçamento, bonificação e venda de outra empresa ficam fora · E depois de um pagamento os números são pedidos de novo.
- **Regressão que defende:** até 2026-12-31 o número saía das linhas carregadas e a comparação saía do dia inteiro: em "Pendente" lia-se "R$ 0,00, +86% vs ontem", e acima de 50 vendas no dia o total parava na primeira página.
- **Teste:** `tests/Feature/Sells/SellsCartoesDoDiaContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) e `tests/js/sells-hoje-no-fuso-do-brasil.test.tsx` — os `UC-SIDX-44 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-45 · "A receber" e "Notas fiscais" somam o filtro inteiro `[V0]` `[must]`
- **Persona:** quem filtra o mês para saber quanto falta receber e quantas notas foram recusadas.
- **Aceite:** Dado um filtro que alcança mais vendas do que cabem na página · Quando a lista abre, em qualquer página · Então "A receber" é o mesmo do rodapé, as contagens de prazo (estourado, atrasando, em dia) e as de nota (autorizadas, processando, rejeitadas) contam todas as vendas do filtro · E as faixas de atraso seguem o rótulo: até 30 dias, 31 a 60, mais de 60 · E bonificação não entra em prazo, nem venda de outra empresa ou que a pessoa não vê · E em "Rascunhos" os cartões seguem os das vendas.
- **Regressão que defende:** até 2026-12-31 os cartões somavam só as linhas carregadas (50 por página), e a barra punha 1 a 30 dias de atraso na faixa "31 a 60".
- **Custo medido:** junto com o UC-SIDX-46, numa leitura só: 60 mil vendas com 30 mil notas, sem filtro, 0,36 s a mais; com a aba Pendente aberta, 0,42 s; no mês, 0,02 s.
- **Teste:** `tests/Feature/Sells/SellsCartoesDoFiltroContratoTest.php` (Pest, lane `PHP / Pest (Sells · MySQL)`) e `tests/js/sells-hoje-no-fuso-do-brasil.test.tsx` — os `UC-SIDX-45 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-46 · O número de cada aba conta o filtro inteiro `[V0]` `[must]`
- **Persona:** quem escolhe a aba pelo número para saber quantas vendas faltam cobrar ou faturar.
- **Aceite:** Dado um filtro que alcança mais vendas do que cabem na página · Quando a lista abre, em qualquer aba e em qualquer página · Então Todas, Paga, Pendente, Faturada e Cancelada mostram quantas vendas cada uma traz ao ser aberta com o mesmo filtro · E o número não muda com a aba que está aberta · E não conta venda de outra empresa nem que a pessoa não vê.
- **Regressão que defende:** até 2026-12-31 os números contavam as 50 linhas da página; com Pendente aberta, "Todas" virava o total de pendentes e "Paga" ia a zero.
- **Teste:** `tests/Feature/Sells/SellsCartoesDoFiltroContratoTest.php` e `tests/js/sells-hoje-no-fuso-do-brasil.test.tsx` — os `UC-SIDX-46 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-51 · A aba Pendente, as linhas, o rodapé e a barra dizem o mesmo que falta `[V0]` `[must]`
- **Persona:** quem abre a aba Pendente para cobrar.
- **Aceite:** Dado vendas a prazo de 50,00 sem pagamento, 20,25 com 0,45 recebidos no Financeiro, 90,00 com 30,00 pagos na venda e 100,00 juntada com uma devolução de 30,00 · Quando abro a aba Pendente · Então ela traz as quatro, que é o número da aba · E a soma do que falta nas linhas, o "A receber" do cartão e do rodapé e a barra de atraso dão 199,80.
- **E** a bonificação não entra no número da aba, como já não entrava na lista dela.
- **E** as ações que a Jana sugere (cobrar atrasados, negociar com o maior devedor) usam o que falta, e não o valor cheio.
- **Conta à mão:** 50,00 + 19,80 + 60,00 + 70,00 = 199,80.
- **Regressão que defende:** a aba trazia só a venda sem nenhum pagamento e contava as bonificações; a barra e a Jana somavam o valor cheio da venda paga em parte (260,25).
- **Teste:** `tests/Feature/Sells/SellsFaltaNaListaContratoTest.php` e `tests/js/sells-hoje-no-fuso-do-brasil.test.tsx` — os `UC-SIDX-51 …`.
- **Status: 🧪**

> Excluir venda (UC-VEXC): a conferência fica em `app/Services/Sells/ExclusaoDaVenda.php` e vale na lista, no caixa, na API e ao reverter importação.

## UC-VEXC-01 · Venda cancelada não se exclui `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado uma venda de 3 unidades cancelada, com saldo de volta em 10 · Quando mando excluir · Então a exclusão é recusada, a venda fica no histórico e o saldo segue 10.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VEXC-01`.
- **Regressão que defende:** o estoque voltar duas vezes (10 virava 13).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VEXC-02 · Venda com nota autorizada não se exclui `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado uma venda com NF-e, NFC-e ou NFS-e válida · Quando mando excluir · Então é recusada e a mensagem manda cancelar a venda, que cancela a nota junto.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VEXC-02`.
- **Regressão que defende:** nota valendo na Receita sem venda no sistema.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VEXC-03 · Venda recebida pelo Financeiro não se exclui `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado uma venda com o título recebido na tela do Financeiro · Quando mando excluir · Então é recusada e o título continua quitado.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VEXC-03`.
- **Regressão que defende:** título cancelado com o dinheiro dentro.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VEXC-04 · Venda com boleto ou Pix em aberto não se exclui `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado uma venda com cobrança pendente, emitida ou vencida, ligada à venda ou ao título dela · Quando mando excluir · Então é recusada; com a cobrança cancelada, exclui e o estoque volta uma vez só (7 vira 10).
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VEXC-04`.
- **Regressão que defende:** cliente pagar boleto de venda que não existe mais.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VEXC-05 · Pedido de venda não mexe no estoque `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado um pedido de 10 unidades e saldo 50 · Quando mudo para 4 ou excluo o pedido · Então o saldo segue 50, porque o pedido nunca baixou estoque.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VEXC-05`.
- **Regressão que defende:** saldo inventado (56 ao editar, 60 ao excluir).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VEXC-06 · Venda com pagamento lançado não se exclui `[V0]` `[must]`
- **Fonte:** decisão de [W] em 24/12/2026, textual: *"Fazer as quatro"*.
- **Aceite:** Dado uma venda de 60,00 paga em dinheiro na própria venda · Quando mando excluir · Então é recusada, a venda e o pagamento ficam e o saldo segue 7; removido o pagamento, exclui e o saldo volta a 10.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VEXC-06`.
- **Regressão que defende:** dinheiro recebido que some junto com a venda.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

> API do Connector (UC-VAPI): integrações externas lançam e editam vendas por `/connector/api/sell`.

## UC-VAPI-01 · Pela API valem as permissões da tela `[T0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado um token de usuário sem permissão de venda · Quando ele cria, edita, exclui ou devolve venda pela API · Então recebe 403 e nada é gravado.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VAPI-01`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VAPI-02 · Pela API valem as travas da venda com nota `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado uma venda com nota autorizada · Quando a API manda editar ou excluir · Então nada muda: itens, valor e saldo ficam como estavam.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VAPI-02`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-SIDX-22 · Trinta dias são trinta dias `[V0]` `[must]`
- **Fonte:** ensaio da demonstração da loja de roupa pelas telas, 24/12/2026, a pedido de [W] ("Pode fazer as demonstrações acima de 9.75").
- **Aceite:** Dado uma venda em 30 dias feita às 19h04 · Quando abro a lista na mesma hora · Então a pílula diz "vence em 30d", de manhã ou à noite.
- **Teste:** `PrazoDaVendaNaListaTest` — `UC-SIDX-22`.
- **Regressão que defende:** a hora da venda somando um dia ao prazo (31d) depois do meio-dia.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-23 · Pagamento em duas formas não parece compra em duas vezes `[V0]` `[must]`
- **Fonte:** avaliação da demonstração da loja de roupa, 24/12/2026, a pedido de [W] ("Pode fazer as demonstrações acima de 9.75").
- **Aceite:** Dado uma venda paga parte em dinheiro e parte no cartão · Quando abro a lista · Então leio "Cartão e mais 1" e "2 pagamentos", nunca "Cartão 2×".
- **Teste:** `PrazoDaVendaNaListaTest` — `UC-SIDX-23`.
- **Regressão que defende:** a lista contava pagamentos e mostrava como parcelas do cartão.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-SIDX-24 · Quem vence hoje ainda está no prazo `[V0]` `[must]`
- **Fonte:** visita à demonstração de software, 28/12/2026: a venda que vencia no dia já aparecia vencida.
- **Aceite:** Dado uma venda feita às 9h que vence hoje · Quando abro a lista de manhã ou às 23h59 · Então ela não está vencida, nem na linha, nem na contagem do PDV, nem nas telas clássicas de venda e compra · E no dia seguinte está, em todas.
- **Teste:** `PrazoDaVendaNaListaTest` — `UC-SIDX-24`.
- **Regressão que defende:** a venda virava vencida na hora em que foi feita, no próprio dia do vencimento, e o filtro "Vencidas" não a achava.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-VAPI-03 · Pela API, o que o pedido não traz fica como está `[V0]` `[must]`
- **Fonte:** o mesmo defeito do UC-SEDIT-24, procurado na API a pedido da coordenação em 25/12/2026.
- **Aceite:** Dado uma venda com itens, despesa extra e entrega · Quando a API manda só uma observação · Então itens, campos, total e estoque ficam iguais · E o item vendido em caixa não multiplica a quantidade que o pedido não trouxe.
- **Teste:** `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` — `UC-VAPI-03`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VAPI-04 · Pela API, alterar a despesa fixa não a faz parar de se repetir `[V0]` `[must]`
- **Fonte:** a mesma procura do UC-VAPI-03.
- **Aceite:** Dado uma despesa que se repete todo mês · Quando a API muda só a observação · Então ela continua se repetindo · E mandar que não se repete continua valendo.
- **Teste:** `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` — `UC-VAPI-04`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-SIDX-42 · No lote, cada venda recebe a nota dela `[must]` `[fiscal]`

- **Dado** vendas marcadas, umas de mercadoria, outras de serviço, outras das duas
- **Quando** toco em Emitir notas em lote
- **Então** mercadoria sai na NF-e, serviço na NFS-e, e a mista nas duas, a NF-e primeiro. Se a NF-e é recusada, a NFS-e espera. Produto a decidir não envia nada. Cada linha traz o motivo com o botão que resolve
- **Por quê:** antes eram dois lotes, e a pessoa tinha que saber qual usar. [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né."
- **Teste:** `tests/js/sells-emitir-nota-lote.test.tsx`
- **Status:** 🧪 local, 2026-12-31

## UC-JUROF-03 · Pagar venda em atraso
- **Persona:** vendedora
- **Aceite:** Dado uma venda vencida · Quando abre o pagamento rápido · Então o valor só muda com a chave ligada, e sem permissão não há dispensa
- **Teste:** `tests/js/loja-juros-na-ficha.test.tsx`
- **Regressão que defende:** loja sem a regra passar a cobrar
- **Status: ⬜** (contrato nasce neste PR)

- 2026-12-25 · [W+C] defeitos do percurso da loja de roupa, casos UC-VLOJ em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`. **UC-VLOJ-724 e 725**: "Faturado hoje" inteiro até 99.999,99, e a venda paga em mais de uma forma diz todas. Os outros UCs não mudam.
