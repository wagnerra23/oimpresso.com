---
casos: Manufacturing/Index — ordens de produção
irmaos: Index.charter.md (lei) · memory/requisitos/Manufacturing/RUNBOOK-producao.md (F1)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
fonte: handoff "PROTÓTIPO OFICIAL - FABRICAÇÃO V1" §4.5 + §15.1 — os UC abaixo DERIVAM dele
related_us: [US-MANU-004, US-MANU-008, US-MANU-009]
owner: wagner
last_run: "2026-12-30"
---

> ℹ️ **`last_run` 2026-11-25 → 2026-12-14 (G-6): a tela mudou em 2026-11-26 só na forma (#11490).**
> O diff do `Index.tsx` mexe em medidas de botão, cartões e filtro Local, negrito e "ordem"/"ordens";
> filtros, dados e permissões não mudaram. Revalidado: 16 testes jsdom da tela passaram em 2026-12-14
> (UC-OP-06, UC-OP-10, UC-OP-11). Os de servidor passaram na lane do `main` do mesmo dia, menos o
> UC-OP-20 (run 49370585547), que muda neste PR para 10 casas e depende da lane dele.

> ℹ️ **`last_run` 2026-11-17 → 2026-11-25 (G-6): forma e plural do subtítulo, não comportamento.**
> Pendências da Fabricação (medição 2026-11-25), itens R-01 e C-01..C-04: o subtítulo do cabeçalho
> passa a dizer "ordem"/"ordens" conforme o número e põe os números em negrito; o resto é CSS. Nenhum
> UC cita o subtítulo, e os dados, filtros e permissões não mudaram.

> ℹ️ **2026-10-07 — UC-OP-10 novo (regra de VALOR):** os 4 indicadores passam a seguir o filtro de
> local e período (decisão [W] 2026-10-06). O contador da barra de abas não muda (todas as ordens).
> UC-OP-06: o partial reload passa a pedir também `kpis` — o comportamento das datas não muda.

> ℹ️ **2026-10-06 — UC-OP-08 novo (regra de exibição):** o "N ingredientes" da lista passa a contar
> as linhas consumidas da ordem (as do painel), não os ingredientes da receita atual. UC-OP-04 reescrito
> para dizer isso; o teste dele não muda.

> ℹ️ **2026-10-06 — UC-OP-09 novo (rótulo da quantidade):** o número não muda; a lista e o painel
> passam a dizer que é a quantidade em estoque e mostram as perdidas ao lado.

> ℹ️ **`last_run` 2026-10-05 → 2026-10-06 (G-6): só a data.** O `Index.tsx` ganhou data nova pelo merge
> do `main` no branch do #8743 (conflito de empilhamento sobre o #8742), que trouxe o #8745, já validado
> sob o `last_run` 2026-10-05. Nenhum UC mudou; a lane de Fabricação e o build do Vite passaram no head.

> ℹ️ **`last_run` 2026-09-30 → 2026-10-05 (G-6): forma, não regra de negócio.** Os dados, os filtros e
> os totais são os mesmos; o que muda de visível: a lista virou o `shared/DataTable` na anatomia `grid`
> (o par React do `DataGrid` do DS): `<table>`, cabeçalho 10px caixa-alta, linhas listradas, data,
> referência e números em fonte mono à direita. O selo "Rascunho" passa de âmbar a contorno, como o
> protótipo atual. Num segundo PR do mesmo dia, os filtros saem do cartão e ganham as medidas do
> protótipo (rótulo 10,5px/600, campos de 34–36px com canto 8 e texto 13–13,5px); o que eles filtram
> não muda. Num terceiro PR, os 4 indicadores ganham a linha de apoio e o tamanho padrão (como na
> Receitas); os números são os mesmos. Nenhum UC foi reexecutado nesta data.

# Casos de Uso & Aceite — Manufacturing/Index

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra G-2: UC declarado sem teste citando o id = órfão.
>
> A tela existe desde a Wave J (2026-05); estes UC nascem com a **US-MANU-004**, que é emenda
> (5 → 8 colunas). Derivados do handoff, **não do `.tsx`** (§5 tautológico das proibições).
>
> **Revalidação 2026-09-08** (`last_run` bumpado): o `.tsx` mudou por um PR de **FORMA**
> (rótulos dos filtros · subtítulo · âmbar do rascunho) — nenhum dos 5 UC abaixo fala de forma;
> os cinco são de Service/backend, que este PR não toca. Revalidados de fato, não por suposição:
> a lane `PHP / Pest (Manufacturing · MySQL)` rodou no
> [run 34236466226](https://github.com/wagnerra23/oimpresso.com/actions/runs/34236466226)
> — **146 passed · 426 assertions**, com `✓` em UC-OP-01/02/03/04/05 (conferido no log, item a
> item; "0 failed" sozinho não prova execução).

---

## UC-OP-01 · O custo unitário nunca vira infinito numa ordem sem quantidade
- **Persona:** Eliana (produção) — ordem legada com `quantity` zerado não pode explodir a tela.
- **Aceite:** Dado uma ordem cuja linha de compra tem `quantity = 0` · Quando o Service monta a
  linha · Então `custo_unitario` é `0.0` — nunca `INF`, nunca `NaN`.
- **Fonte:** §7.3 do handoff (divisão por zero) + `RUNBOOK-producao.md §2`.
- **Teste:** `Wave32ProducaoColunasTest.php`
- **Regressão que defende:** dividir por `quantity` sem guard — o PHP devolve `INF`, que
  atravessa o JSON como `null`/erro de serialização e quebra a coluna inteira.
- **Status: 🧪**

---

## UC-OP-02 · O custo mostrado é o GRAVADO, não um recalculado novo
- **Persona:** Wagner — o número da lista tem que ser o da ordem, não uma segunda fórmula.
- **Aceite:** Dado o `enrichProductionRows()` · Quando ele monta `final_total` e
  `custo_unitario` · Então os dois derivam de `transactions.final_total` (valor gravado na
  criação) — **sem** chamar `RecipeBomService`, que é a fórmula do Relatório.
- **Fonte:** decisão registrada em `RUNBOOK-producao.md §1` (o `custoSnap` do protótipo não
  existe no banco; US-MANU-007 é quem o introduz).
- **Teste:** `Wave32ProducaoColunasTest.php`
- **Regressão que defende:** alguém "unificar" o custo desta tela com o do Relatório e criar
  uma segunda fórmula de valor na base — §5 2026-06-05 (derivar do lugar errado) + REGRA
  MESTRE de valor.
- **Status: 🧪**

---

## UC-OP-03 · O enriquecimento é em LOTE — não uma query por ordem
- **Persona:** qualquer business com muitas ordens no período.
- **Aceite:** Dado N ordens listadas · Quando o Service enriquece as linhas · Então o nº de
  queries **não cresce com N** (produtos, receitas e usuários são resolvidos em 3 consultas
  `whereIn`, e as linhas de compra vêm por eager-load).
- **Fonte:** padrão do módulo (`listRecipesWithCost`, `reportByProduct`) + ADR 0093 (a cadeia
  de tenant é JOIN, não loop).
- **Teste:** `Wave32ProducaoColunasTest.php` — conta queries com `DB::listen` sobre um
  conjunto sintético.
- **Regressão que defende:** o N+1 clássico (resolver produto/usuário dentro do `map`).
- **Status: 🧪**

---

## UC-OP-04 · Ordem sem receita não some da lista — mostra 0 ingredientes
- **Persona:** Eliana — ordem antiga cujo produto perdeu a receita continua visível.
- **Aceite:** Dado uma ordem cuja variação produzida não tem `mfg_recipes` (e sem linhas
  consumidas gravadas) · Quando a lista carrega · Então a linha aparece com `n_ingredientes = 0`
  e `produto` resolvido (ou `—`), nunca sumindo do resultado. Desde o UC-OP-08 a contagem vem do
  consumo da ordem, não da receita; o caso segue valendo para a ordem que some do join.
- **Fonte:** §4.5 (a lista é de ORDENS, não de receitas) + sintoma catalogado no
  `RUNBOOK-producao.md §4`.
- **Teste:** `Wave32ProducaoColunasTest.php`
- **Regressão que defende:** a contagem de ingredientes (ou o join do produto) filtrar a ordem
  sem receita, fazendo-a desaparecer silenciosamente da tela.
- **Status: 🧪**

---

## UC-OP-05 · Tier 0 — a lista não vaza ordem de outro business
- **Persona:** qualquer tenant.
- **Aceite:** Dado um tenant fictício sem ordens · Quando `listProductions` roda pra ele ·
  Então devolve vazio; e o enriquecimento revalida a cadeia do produto por
  `products.business_id`.
- **Fonte:** [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `Wave32ProducaoColunasTest.php`
- **Status: 🧪**

---

## UC-OP-06 · O intervalo de datas aplica ao escolher, sem botão
- **Persona:** Eliana (produção) — filtra o mês e quer ver a lista mudar, como já acontece com
  Local e "Só finalizadas".
- **Aceite:** Dado a lista de ordens · Quando escolho De **e** Até (datas completas) · Então a
  lista recarrega sozinha por partial reload (`only: productions, summary, kpis, filters`), sem clicar
  em nada. Só uma das duas preenchida **não** aplica; apagar as duas volta a lista inteira;
  digitar o ano à mão (o campo emite `0002-…`, `0020-…` no meio) **não** dispara request.
  O botão "Aplicar intervalo de datas" não existe mais.
- **Fonte:** decisão D-MFG-DATA ([W] 2026-09-25, delegada ao [CC]: "escolha melhor opção e
  iguale os dois") no playbook `cowork-inbox/manufacturing/` — o protótipo já aplica ao escolher.
- **Teste:** `tests/js/manufacturing-index-datas.test.tsx` (vitest/jsdom, lane
  `manufacturing-jsdom-gate`). Mordida provada por mutação: sem o guard de ano → 1 failed;
  sem aplicar no change → 3 failed.
- **Regressão que defende:** voltar ao blur + lupa (2 gestos), ou aplicar a cada tecla do ano.
- **Status: 🧪**

---

## UC-OP-07 · O detalhe da ordem usa as contas da tela antiga, só da própria empresa
- **Persona:** Eliana (produção) — abre uma ordem para ver o que foi consumido e quanto custa hoje.
- **Aceite:** Dado uma ordem com ingredientes gravados · Quando a tela pede o detalhe
  (`?ordem=ID`, partial reload de `ordem_detalhe`) · Então vêm os ingredientes com a quantidade
  GRAVADA na produção e o preço de HOJE; o custo extra pela forma gravada na ordem (percentual
  sobre os ingredientes de hoje · por unidade × produzidas + perdidas · fixo); o total de hoje,
  o custo por unidade e o valor gravado (`final_total`). Os números batem com os do detalhe
  antigo (`ProductionController::show()`). Ordem de outra empresa vem sem detalhe, e a carga
  normal da lista não calcula o detalhe.
- **Fonte:** `ProductionController::show()` (paridade, a tela antiga) + protótipo
  `manufacturing-producao.jsx` (`MfgProducaoDrawer`, "Ingredientes (preço de hoje)") +
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `Modules/Manufacturing/Tests/Feature/DetalheOrdemProducaoTest.php` — cada caso
  confere por dois caminhos (a conta à mão e as variáveis do `show()` legado).
- **Regressão que defende:** o painel inventar uma fórmula de custo diferente da tela antiga, ou
  mostrar ordem de outra empresa.
- **Status: 🧪**

---

## UC-OP-08 · O "N ingredientes" da lista é o número de ingredientes consumidos pela ordem
- **Persona:** Eliana (produção) — lê "2 ingredientes" na lista, abre a ordem e espera ver 2.
- **Aceite:** Dado uma ordem com N linhas gravadas na venda de produção (`production_sell`) ·
  Quando a lista carrega · Então a segunda linha da coluna Produto diz N ingredientes, o mesmo
  número de linhas que o painel lista em "Ingredientes consumidos" — mesmo que a receita do produto
  tenha hoje outro número de ingredientes (ou não exista). Só conta linhas da própria empresa.
- **Fonte:** protótipo `manufacturing-producao.jsx` — a lista mostra `c.linhas.length + " ingredientes"`
  e o drawer itera o mesmo `c.linhas` em "Ingredientes consumidos" + `ProductionController::show()`
  (a tela antiga lista as linhas consumidas). Achado em produção 2026-10-06: ordem 2024/0002 com
  "2 ingredientes" na lista e 1 ingrediente consumido no painel e na tela antiga.
- **Teste:** `Modules/Manufacturing/Tests/Feature/DetalheOrdemProducaoTest.php` — a fixture não tem
  receita (contar pela receita daria 0) e grava 2 linhas; confere à mão e contra o `detalheOrdem`.
- **Regressão que defende:** voltar a contar os ingredientes da receita atual, que mudam depois
  da ordem e desencontram a lista do painel.
- **Status: 🧪**

---

## UC-OP-09 · A quantidade da ordem é a que entrou no estoque, e a perda aparece ao lado
- **Persona:** Eliana (produção) — produziu 2, perdeu 1; quer ver que só 1 entrou no estoque, sem
  achar que a tela "comeu" uma unidade.
- **Aceite:** Dado uma ordem com perda (`mfg_wasted_units > 0`) · Quando a lista e o painel abrem ·
  Então a quantidade mostrada é a gravada na linha do produto (líquida, a que entrou no estoque) e,
  ao lado, quantas se perderam ("+1,00 perdida" na lista; "1,00 UNID em estoque · 1,00 perdida" no
  cabeçalho do painel). A soma das duas é a "Quantidade" bruta da tela antiga. Sem perda, nada muda.
  Dado a ordem lançada numa sub-unidade (pacote de 10) · Então a lista mostra a quantidade e a unidade da
  ordem (3 PCT, não 30 na base), igual ao painel, e as perdidas na mesma unidade.
- **Fonte:** `ProductionController::store()` (grava produzida − perdidas na `purchase_line`) e
  `show()` (mostra a bruta e a desperdiçada). O protótipo `manufacturing-producao.jsx` não modela
  perda na ordem. Achado em produção 2026-10-06: ordem 2021/0001 com "1,00 UNID" na lista e no
  painel contra "Quantidade 2,00 · desperdiçada 1,00" na tela antiga.
- **Teste:** `Modules/Manufacturing/Tests/Feature/DetalheOrdemProducaoTest.php` — confere 5 + 1 à mão
  e contra as variáveis do `show()` legado (`quantity` = 6, `quantity_wasted` = 1).
  `ProducaoSubUnidadeTest.php` — a sub-unidade, à mão e contra o painel.
- **Regressão que defende:** mostrar a líquida sem dizer que é líquida, ou somar a perda no número
  principal e dividir o custo por unidade pelo que não entrou no estoque.
- **Status: 🧪**

---

## UC-OP-10 · Os 4 indicadores seguem o filtro de local e período
- **Persona:** Eliana (produção) — filtra a Filial em setembro e quer que Total, Finalizadas,
  Pendentes e Valor total falem desse recorte, não da empresa inteira.
- **Aceite:** Dado ordens em locais e datas diferentes · Quando escolho um local, um período (De
  **e** Até) ou os dois · Então os 4 indicadores contam só as ordens do recorte, e o Valor total é a
  soma do `final_total` GRAVADO delas — o mesmo que a lista soma com o mesmo filtro. Ordem de outra
  empresa nunca entra. "Só finalizadas" **não** recorta os indicadores (Pendentes não zera), e uma
  data só não recorta o período (mesma regra da lista). Sem filtro, os números são de todas as
  ordens; o contador da barra de abas é sempre de todas. A descrição dos cartões diz de onde o
  número vem ("no filtro de local e data" × "ordens cadastradas").
- **Fonte:** decisão [W] 2026-10-06 no SPEC (US-MANU-004, #8848) + protótipo
  `manufacturing-producao.jsx` (`MfgProducaoView`: os 4 números sobre local + período, sem
  "Só finalizadas"). Regra mestre de valor: dois caminhos (conta à mão × soma da lista).
- **Teste:** `Modules/Manufacturing/Tests/Feature/IndicadoresSeguemFiltroTest.php` (servidor, lane
  MySQL) + `tests/js/manufacturing-index-datas.test.tsx` (os cartões leem `kpis`, lane jsdom;
  mordida provada por mutação: cartões lendo `summary` → 1 failed).
- **Regressão que defende:** cartões voltarem a somar a empresa inteira com o filtro ligado, ou o
  contador da aba mudar conforme o filtro de uma tela só.
- **Status: 🧪**

---

## UC-OP-11 · O painel da ordem monta dentro do `.cockpit` e tem a moldura do protótipo
- **Persona:** Eliana (produção) — abre uma ordem e precisa distinguir, de relance, o que foi consumido
  (caixa dos ingredientes) do que custa (quadro do custo), com os números secundários esmaecidos.
- **Aceite:** Dado a lista de ordens · Quando abro uma ordem · Então o painel monta dentro do `.cockpit`
  (onde moram as cores e a fonte do Design System), com o × do protótipo no canto e sem o "Close" em
  inglês; o rodapé tem "Fechar" e, só em rascunho, "Editar ordem" com o lápis.
- **Fonte:** protótipo `manufacturing-producao.jsx` (`MfgProducaoDrawer`) sobre o `Drawer` do DS +
  `venda-v3.css` (corpo em `--bg-2`, seções em cartão) + `manufacturing-page.css` L166-167 (× no canto).
  Medição de 2026-10-19 em [`Index-visual-comparison.md`](../../../memory/requisitos/Manufacturing/Index-visual-comparison.md).
- **Teste:** `tests/js/manufacturing-ordem-drawer.test.tsx` (lane jsdom). Mordida provada por mutação:
  sem a prop `container` → 1 failed, por `AssertionError`.
- **Regressão que defende:** o portal voltar ao `<body>` — a caixa dos ingredientes e o quadro do custo
  somem, os cinzas viram brancos e a fonte cai para a do sistema, com CI verde.
- **Status: 🧪**
---

## UC-OP-12 · Montar a ordem só lê a receita da minha empresa
- **Persona:** Eliana (produção) — escolhe o produto ao montar a ordem e a tela traz os ingredientes
  e o custo da receita dele.
- **Aceite:** Dado uma receita da minha empresa · Quando peço os detalhes dela
  (GET `/manufacturing/get-recipe-details?variation_id=`) · Então vêm os ingredientes dela · Dado a
  variação de um produto de outra empresa, ou uma variação que não existe · Quando peço os detalhes ·
  Então a resposta é 404 e nada da receita alheia aparece.
- **Fonte:** handoff §9 ("`business_id` pela cadeia `mfg_recipes → variations → products` em toda
  query") · ADR 0093 · hipótese H2 de `PARIDADE-ordem-producao-blade-vs-prototipo.md`.
- **Teste:** `OrdemReceitaEmpresaTest.php`
- **Regressão que defende:** a busca voltar a ser só pelo `variation_id`. Medido no CI: a receita de
  outra empresa já saía 404 antes do conserto, por acidente (`getSubUnits()` procura a unidade só na
  empresa da sessão), então não era vazamento observável; a variação inexistente estourava 500
  (run 39441296307, só com o teste; verde com o conserto na run 39446612104). O conserto deixa a recusa explícita, sem depender do acidente.
- **Status: 🧪**
---

## UC-OP-13 · Gravar a ordem só aceita produto da minha empresa
- **Persona:** Eliana (produção) — grava a ordem de produção de um produto da empresa.
- **Aceite:** Dado um produto da minha empresa com receita · Quando gravo a ordem
  (POST `/manufacturing/production`) · Então a ordem é gravada na minha empresa · Dado a variação de
  um produto de outra empresa · Quando gravo a ordem · Então a resposta é 404 e nenhuma ordem é gravada.
- **Fonte:** handoff §9 · ADR 0093 · hipótese H1 de `PARIDADE-ordem-producao-blade-vs-prototipo.md`.
- **Teste:** `OrdemReceitaEmpresaTest.php`
- **Regressão que defende:** o `store` aceitar `variation_id` de qualquer empresa (o FormRequest só
  confere `exists:variations,id`). Medido no CI (run 39441296307): a ordem com produto de outra
  empresa já saía 404 antes do conserto, por acaso (`getSubUnits()` não acha a unidade do insumo alheio),
  mas DEPOIS de gravar a ordem numa transação deixada aberta (a contagem subiu de 0 para 1 no teste) e de
  incrementar o contador de referência da empresa. O conserto recusa antes de qualquer escrita. Verde na
  run 39446612104.
- **Status: 🧪**

## UC-OP-14 · Gravar e editar a ordem só aceita local e produto da minha empresa
- **Persona:** Eliana (produção) — grava ou corrige o rascunho de uma ordem.
- **Aceite:** Dado um local e um produto da minha empresa · Quando gravo ou edito a ordem (POST
  `/manufacturing/production`, PUT `/manufacturing/production/{id}`) · Então os dados são gravados · Dado o
  local ou o produto de outra empresa, mesmo finalizando · Quando gravo ou edito · Então a resposta é 404, a
  ordem fica como estava e o estoque da outra empresa não muda.
- **Fonte:** SPEC US-MANU-008 H1 · handoff §9 · ADR 0093.
- **Teste:** `OrdemProdutoLocalEmpresaTest.php`
- **Regressão que defende:** o `store` conferir só o produto e o `update` não conferir nada: `location_id`
  era só `required`, e o `update` buscava a variação pelo id.
- **Status: 🧪**
---

## UC-OP-15 · Erro ao gravar a ordem volta com aviso e não deixa meia ordem
- **Persona:** Eliana (produção) — finaliza uma ordem sem saldo de insumo.
- **Aceite:** Dado um insumo sem saldo e a venda sem estoque negativo · Quando finalizo a ordem (POST ou PUT)
  · Então volto para a lista com a mensagem de erro, a ordem e a baixa são desfeitas · Dado a ordem de outra
  empresa · Quando edito · Então a resposta continua 404 · Dado um campo obrigatório faltando · Quando edito ·
  Então o erro aparece no campo.
- **Fonte:** ADR 0093 · regra mestre de estoque (`proibicoes.md`) · relatório de auditoria M2 (2026-11-09).
- **Teste:** `OrdemErroTratadoTest.php`
- **Regressão que defende:** o `catch (Exception $e)` sem import nunca casar (o rollback e o log redigido não
  rodavam), e o conserto dele engolir o 404 e a validação.
- **Status: 🧪**

---

## UC-OP-16 · O consumo baixado é o declarado na linha, na unidade base
- **Persona:** Eliana (produção) — ajusta o consumo real de um insumo e finaliza a ordem.
- **Aceite:** Dado uma linha de insumo com consumo declarado e % de perda gravada · Quando finalizo a
  ordem · Então o estoque do insumo baixa exatamente o consumo declarado, sem descontar nem somar a % da
  linha · Dado o insumo lançado numa sub-unidade (embalagem de 5) e o acabado numa sub-unidade (pacote de
  10) · Quando finalizo · Então a baixa e a entrada acontecem na unidade base (quantidade × multiplicador).
- **Fonte:** handoff Fabricação §7 ponto 4 (o multiplicador da sub-unidade multiplica a linha) ·
  CU-MFG-18 (o operador ajusta o consumo real) · ADR 0448 D4 (o desperdício saiu da composição; a perda
  real vai para a ordem).
- **Teste:** `Modules/Manufacturing/Tests/Feature/OrdemFinalizarEstoqueTest.php` — confere o saldo e o
  consumo registrado na compra do insumo (`mfg_quantity_used`).
- **Regressão que defende:** a % de perda da linha voltar a mexer na baixa, ou a sub-unidade baixar e dar
  entrada sem o multiplicador.
- **Status: 🧪**

---

## UC-OP-17 · Excluir rascunho só apaga ordem da minha empresa
- **Persona:** Eliana (produção) — descarta um rascunho de ordem.
- **Aceite:** Dado um rascunho de ordem da minha empresa · Quando excluo (DELETE
  `/manufacturing/production/{id}`) · Então ele é apagado · Dado o rascunho de outra empresa · Quando
  mando excluir o id dele · Então ele continua lá.
- **Fonte:** ADR 0093 · auditoria do Manufacturing 2026-11-09, eixo 1 §5 (`destroy` sem teste).
- **Teste:** `IsolamentoEscritasEmpresaTest.php`
- **Regressão que defende:** o `destroy` perder o `where('business_id', …)` e apagar ordem de outra empresa
  pelo id.
- **Status: 🧪**

---

## UC-OP-20 · A ordem grava quantidade e custo como informados, sem reconverter número
- **Persona:** Eliana (produção) — lança um consumo fracionado (0,125) e um lote grande de item barato.
- **Aceite:** Dado um consumo de 0,125 · Quando finalizo · Então a linha grava 0,125 e o estoque baixa 0,125
  (não 125) · Dado um insumo com custo de 3 casas (12,345) · Então o preço da linha é 12,345 · Dado 3
  unidades por 100 · Então o custo unitário do acabado é 33,3333333333 (10 casas) e quantidade × custo volta a 100 · Dado 400
  unidades por 2 · Então o custo unitário é 0,005 (não 0,00 nem 0,01) · Dado 2,5 produzidas e 0,375
  perdidas · Então o acabado grava 2,125.
- **Fonte:** handoff Fabricação §7 ponto 6 ("Nada é arredondado no meio da conta") e §9 (custo recalculado no
  servidor) · regra mestre de valor e estoque (`proibicoes.md`, incidente de 2026-06-05).
- **Teste:** `Modules/Manufacturing/Tests/Feature/OrdemNumeroTest.php` — cada caso por dois caminhos.
- **Regressão que defende:** a quantidade e o preço da linha passarem por `num_uf` duas vezes (0,125 vira
  125) e o custo unitário do acabado passar por `num_f` (2 casas).
- **Status: 🧪**

---

## UC-OP-18 · Trocar o local do rascunho leva a ordem inteira para o local novo
- **Persona:** Eliana (produção) — gravou o rascunho na Matriz e vai produzir na Filial.
- **Aceite:** Dado um rascunho gravado no local A · Quando edito para o local B e finalizo · Então o acabado
  entra em B, o insumo sai de B e o local A fica como estava · Quando edito para B sem finalizar · Então a
  venda de produção da ordem também passa para B e o estoque não muda · Dado o mesmo local · Então entrada
  e baixa acontecem nele (âncora positiva).
- **Fonte:** handoff Fabricação §6 (um campo Local por ordem) e §9 (finalizar é atômico; meio caminho deixa
  estoque mentindo).
- **Teste:** `Modules/Manufacturing/Tests/Feature/OrdemTrocaLocalTest.php` — saldo dos dois locais e local da
  venda de produção.
- **Regressão que defende:** o `update` regravar o local da ordem e não o da venda de produção, e a baixa do
  insumo sair do local antigo.
- **Status: 🧪**

---

## UC-OP-19 · O total da ordem é calculado no servidor; o do navegador não entra
- **Persona:** Wagner — o custo gravado na ordem é lançamento contábil; ninguém pode digitá-lo.
- **Aceite:** Dado um POST ou PUT com `final_total` forjado · Quando a ordem é gravada · Então o total gravado
  é ingredientes (Σ consumo × custo do insumo × multiplicador da sub-unidade) + custo extra (% sobre os
  ingredientes · valor × quantidade produzida com as perdidas · valor fixo), e no mesmo dia bate com o "total
  de hoje" do painel. O custo unitário do acabado sai desse total.
- **Fonte:** SDD Fabricação §4 ("o cliente nunca é fonte de `final_total`") · handoff §9 e §6 regra 4 ·
  ADR 0448.
- **Teste:** `Modules/Manufacturing/Tests/Feature/OrdemTotalServidorTest.php` — à mão e contra o
  `detalheOrdem`.
- **Regressão que defende:** voltar a gravar o `final_total` que vem no request.
- **Status: 🧪**

---

## UC-OP-24 · Sem `view_purchase_price`, a lista de ordens não traz custo
- **Persona:** quem acompanha a produção, mas não pode ver preço de compra.
- **Aceite:** Dado esse usuário · Quando abre Ordens de produção · Então o total e o custo unitário de cada ordem, o valor somado e o custo do painel da ordem vêm vazios · Dado o mesmo usuário com `view_purchase_price` · Então os números vêm.
- **Fonte:** decisão B3 de [W] em 2026-11-09 (o custo fica atrás de `view_purchase_price`, a permissão que o núcleo usa para preço de compra) · auditoria do Manufacturing, lote 2.6.
- **Teste:** `CustoPorPermissaoTest.php`
- **Regressão que defende:** o custo da produção entregue a quem só acompanha as ordens.
- **Status: 🧪**

---

## UC-OP-21 · A ordem recusa quantidade que não existe, antes de gravar
- **Persona:** quem grava ou edita a ordem de produção.
- **Aceite:** Dado um POST ou PUT com quantidade produzida zero ou negativa, perda negativa ou igual/maior que a
  produção, custo extra negativo, ou consumo de insumo negativo · Quando a ordem é gravada · Então volta com erro
  no campo e nada é gravado (nem ordem nova, nem mudança no rascunho) · Dado os mesmos dados com números válidos ·
  Então a ordem grava.
- **Fonte:** SDD Fabricação §4 (a ordem produz quantidade positiva; entra no estoque a produzida menos a perdida) ·
  SPEC US-MANU-008 · auditoria do Manufacturing, lote 2.2.
- **Teste:** `Modules/Manufacturing/Tests/Feature/OrdemValidacaoTest.php`
- **Regressão que defende:** quantidade 0 dividindo o total (erro 500) e consumo negativo somando estoque em vez
  de baixar.
- **Status: 🧪**

---

## UC-OP-23 · Excluir o rascunho leva a ordem inteira e deixa trilha
- **Persona:** quem descarta um rascunho de ordem.
- **Aceite:** Dado um rascunho · Quando é excluído · Então somem a ordem e a venda de produção filha (o consumo,
  com as linhas), e a exclusão fica na trilha com a empresa · Dado uma ordem finalizada ou um id que não existe ·
  Então a resposta não diz "excluído", e a finalizada continua.
- **Fonte:** SDD Fabricação §4 (a ordem é a compra de produção mais o consumo dos insumos) · charter de Index (ordem
  finalizada não se exclui) · trilha por empresa (ADR 0127) · auditoria do Manufacturing, lote 2.7.
- **Teste:** `Modules/Manufacturing/Tests/Feature/ExcluirRascunhoTrilhaTest.php`
- **Regressão que defende:** venda de produção órfã depois de excluir o rascunho, exclusão sem registro, e "excluído"
  respondido para ordem que não foi apagada.
- **Status: 🧪**

---

## UC-OP-22 · Quem só pode um local só vê e só grava ordem nesse local
- **Persona:** operador com acesso a um local só (sem `access_all_locations`).
- **Aceite:** Dado um usuário com o local A e sem o B · Quando grava ordem em B, ou edita o rascunho para B ·
  Então recebe 403 e nada muda · Quando abre a lista · Então só vem ordem de A · Quando abre o detalhe de uma ordem
  de B · Então recebe 403 · As mesmas ações em A funcionam.
- **Fonte:** regra de local do sistema (`User::permitted_locations()`), a mesma do dropdown de local e do relatório
  de totais do módulo · auditoria do Manufacturing, lote 2.5.
- **Teste:** `Modules/Manufacturing/Tests/Feature/OrdemLocalPermitidoTest.php`
- **Regressão que defende:** o dropdown esconder o local e o servidor aceitar qualquer um da empresa.
- **Status: 🧪**

---

## UC-OP-25 · A lista mostra todas as ordens em páginas, e o rodapé soma o filtro inteiro
- **Persona:** quem confere a produção do mês em uma empresa com mais de 25 ordens.
- **Aceite:** Dado 60 ordens no filtro · Quando abro a lista · Então vêm 25, com a paginação dizendo "1–25 de 60 ordens" · E nenhuma ordem repete ou some entre as páginas · E o rodapé conta 60 e soma o custo das 60, em qualquer página · E com uma página só não há paginação · E quem não pode ver custo lê só a contagem.
- **Teste:** `Modules/Manufacturing/Tests/Feature/ListaDeOrdensPaginadaTest.php` + `tests/js/manufacturing-index-datas.test.tsx` — `UC-OP-25`.
- **Regressão que defende:** a lista parava nas 25 mais novas sem avisar, e "custo do período" somava só essas 25. O valor é o `final_total` gravado: nada é recalculado nem regravado.
- **Status: 🧪**

## UC-OP-26 · Custo que a pessoa não pode ver aparece como "—", nunca zero
- **Aceite:** Dado um usuário sem a permissão de ver preço de compra · Quando abre a lista de ordens · Então o total, o custo unitário e o custo do período aparecem como "—" · E quem pode ver custo lê o valor gravado.
- **Teste:** `tests/js/custo-escondido.test.tsx` (`UC-OP-26`); o servidor já mandava nulo (`Modules/Manufacturing/Tests/Feature/CustoPorPermissaoTest.php`).
- **Regressão que defende:** nulo na tela virar zero, que se lê como ordem sem custo.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** (D1 · decisão [W] 2026-10-13) A aba "Ordens de produção" é só consulta: nenhum botão leva a `/manufacturing/production/create`; a ordem nasce no módulo Produção. Depende do ADR e do destino em `Modules/Producao`.
- **[BACKLOG]** O sufixo `fix` aparece só em ordem finalizada, com o `title` verbatim (R-21) —
  comportamento de navegador; lugar é spec Playwright.
- **[BACKLOG]** O checkbox "Só finalizadas" e o KPI "Finalizadas" governam o MESMO filtro (um
  reflete o outro).
- **[BACKLOG]** Os 4 indicadores não seguem os locais que o usuário pode ver (a lista e o rodapé seguem): `summary()` não recebe `locais_permitidos`. Visto em 2026-12-22.

## Trilha do tempo
- 2026-09-04 · [F+C] US-MANU-004 (emenda: 5 → 8 colunas). 5 UC com teste Pest. A tela é da
  Wave J; este é o primeiro `casos.md` dela. Refs: UI-0013 · ADR 0264 G-1/G-2 · ADR 0093.
- 2026-09-04 · [F+C] **CUTOVER**: a tela passou a ser servida no endereço CANÔNICO do módulo
  (nasceu em `/manufacturing/v2/*`, que virou 301). Pedido [F]: *"módulo inteiro em produção,
  com os links e vínculos reais, sem rotas alternativas"*, sobre a aprovação [W] da família.
  Pré-condição medida: a regra F5 (cutover exige aviso a cliente) nomeia a ROTA LIVRE, e [F]
  confirmou que ela não usa Fabricação. **Nenhuma rota removida ou renomeada** — `?legacy=1`
  devolve o Blade no MESMO endereço e o ramo AJAX do DataTables segue intacto. Guarda nova:
  `Modules/Manufacturing/Tests/Feature/CutoverRotasCanonicasTest.php` (9 asserts). Nenhum UC
  acima mudou de comportamento; os asserts de ROTA de Wave30/31/33 foram reapontados pro
  canônico porque o `/v2/` agora responde `RedirectController`, não o controller da tela.
- 2026-09-25 · [C] UC-OP-06 (playbook Manufacturing thread 04, D-MFG-DATA): De/Até aplica ao
  escolher. `last_run` bumpado porque o `.tsx` mudou — os UC-OP-01..05 são de Service e não
  foram tocados; o UC-OP-06 roda em vitest (5 passed local, mordida provada por mutação).
- 2026-10-07 · [M+C] UC-OP-10: os indicadores seguem local + período (decisão [W] 2026-10-06).
  Valor total conferido por dois caminhos no teste; o antes→depois em produção vai ao [W] antes do merge.
- 2026-10-20 · [M+C] UC-OP-12 e UC-OP-13 (Tier 0, PR #9652): montar e gravar a ordem só com receita e
  produto da própria empresa. Vermelho só com o teste na run 39441296307 (500 na variação inexistente; ordem
  de outra empresa gravada antes do 404 acidental); verde com o conserto na run 39446612104.
- 2026-11-09 · [C] UC-OP-14 (US-MANU-008 H1): o item H1 do backlog virou caso com teste. A tela não mudou.
- 2026-11-11 · [C] UC-OP-16 (lote 1.1 da auditoria): consumo declarado na linha e sub-unidade, com teste. A entrada e a baixa ao finalizar ficam em UC-EST-08B (`Estoque/Movimentacao.casos.md`). A tela não mudou.
- 2026-11-11 · [C] UC-OP-20 (lote 1.2 da auditoria): quantidade e custo da ordem sem reconversão de número. A tela não mudou.
- 2026-11-11 · [C] UC-OP-18 (lote 1.3 da auditoria): trocar o local do rascunho leva entrada e baixa juntas. A tela não mudou.
- 2026-11-11 · [C] UC-OP-09 ganha o caso da sub-unidade (lote 1.4 da auditoria): a lista fala a unidade do painel. A tela não mudou.
- 2026-11-11 · [C] UC-OP-19 (lote 1.5 da auditoria): total da ordem calculado no servidor. A tela não mudou.
- 2026-12-14 · [W+C] UC-OP-20: 100 por 3 passa de 33,3333 para 33,3333333333. A coluna foi de 4 para 10 casas (UC-V424, PR #12341) e o `numeroParaCore` do controller foi de 8 para 10. São as 10 casas que a NF-e aceita no valor unitário: regra da nota fiscal, não reduzir ([W]). A tela não mudou.
- 2026-12-28 · [W+C] UC-SUPRI-160 a 162 (`resources/js/Pages/Suprimentos/Painel.casos.md`): a ordem finalizada ganha a validade pelo prazo do produto e o botão Etiqueta, na empresa que liga `validade_do_preparo`. Desligada, a tela é a de antes. Revalidado: 44 testes jsdom da fabricação e 3 da etiqueta passaram em 2026-12-28.
