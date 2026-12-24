---
id: resources-js-pages-estoque-movimentacao-casos
casos: Movimentação de estoque (domínio) · núcleo UltimatePOS + Modules
irmaos: memory/requisitos/Estoque/DOC-RAIZ-ESTOQUE.md (contrato — matriz §3 + invariantes §7)
tecnica: Caso de uso = fluxo de negócio que MOVE saldo + critério de aceite (Dado/Quando/Então) verificável por Pest que QUEBRA quando o saldo não move certo.
por_que: os movimentos do dia-a-dia (venda, compra, devolução, ajuste, transferência, opening, fabricação) não tinham UM teste sequer afirmando o delta de qty_available. Isto é o contrato de não-regressão do estoque (pedido Wagner 2026-07-02).
owner: wagner
last_run: "2026-07-02"
---

# Casos de Uso & Aceite — Movimentação de Estoque

> **casos.md de DOMÍNIO (não de tela).** O estoque é transversal (muitos controllers/telas,
> boa parte ainda Blade). O contrato vive no [DOC-RAIZ-ESTOQUE](../../../../memory/requisitos/Estoque/DOC-RAIZ-ESTOQUE.md)
> (matriz de movimentação §3 + invariantes INV-1..6 §7) — os UCs abaixo são DESTILADOS desse
> contrato, **não derivados do código** (anti-tautológico, proibicoes §ideias-descartadas).
>
> Cada UC tem um Pest que MONTA saldo conhecido (via `Tests\Support\EstoqueFixture`, biz=1
> dogfood — ADR 0101), executa o fluxo e ASSERTA o `qty_available` final. Roda na lane MySQL
> (`estoque-pest.yml`) + CT 100 — em sqlite faz skip gracioso (o gate é o MySQL, não o skip).
>
> **Status:** ✅ passa (com prova no manifesto G-7) · 🧪 em teste/prova parcial (verde ainda
> não capturado no manifesto) · ⬜ não verificado · ❌ quebrou.
>
> **2026-08-04 — por que os 🧪 abaixo nunca viravam ✅ (a causa era outra):** a nota anterior
> dizia "falta rodar `npm run casos:results`" — atribuía à cadência de bookkeeping. MEDIDO:
> a causa era ESTRUTURAL. O `casos-results-collect.mjs` lê o UC-id do atributo `name` do
> `<testcase>` do JUnit — ou seja, do **título** do `it()`. Os 12 UCs daqui citavam o id só em
> docblock/`@covers-us`: satisfaziam o G-2 (string-match) e eram **inalcançáveis** pelo G-7
> por construção, rodando verdes na lane e valendo 0 no painel. Rodar `casos:results` mil
> vezes não mudaria. Conserto: id no título (`it('UC-EST-01 · …')`), mesma receita do
> Financeiro/Conciliacao (#5177/#5180) — nenhuma asserção mudou.
>
> Seguem 🧪 aqui de propósito: o ✅ é derivado do manifesto (G-7), não declarado à mão —
> quem bumpa é o `casos-results-publish` depois da lane verde em main.

---

## UC-EST-01 · Venda vira FINAL → SAI do estoque
- **Fluxo:** venda de balcão/POS. Ao transicionar RASCUNHO→FINAL, o saldo de cada item vendido baixa pela quantidade vendida (DOC-RAIZ §3 `sell` → `decreaseProductQuantity` via `adjustProductStockForInvoice`). Estornar (FINAL→RASCUNHO) devolve.
- **Aceite:** Dado produto com `qty_available=10` na location · Quando a venda de 3 vira FINAL · Então `qty_available=7`. E: estorno (FINAL→RASCUNHO de linha existente) volta pra 10. E: numa variável, vender a variação A não mexe o saldo da B.
- **Teste:** `tests/Feature/Estoque/EstoqueMovimentacaoVendaTest.php`.
- **Status: 🧪** _(3 asserts escritos; verde a capturar na lane MySQL — `casos:results` bumpa pra ✅)._

---

## UC-EST-02 · Compra recebida → ENTRA no estoque
- **Fluxo:** recebimento de compra. Ao virar `received`, o saldo soma a quantidade recebida no local de destino e na variação comprada (DOC-RAIZ §3 `purchase` → `updateProductQuantity`, chamado por `createOrUpdatePurchaseLines`).
- **Aceite:** Dado produto com `qty_available=10` · Quando recebe +5 · Então `qty_available=15`. E: recebimento ACUMULA sobre o saldo (não sobrescreve). E: produto sem VLD prévia cria a linha. E: numa variável, entra só na variação recebida.
- **Teste:** `tests/Feature/Estoque/EstoqueMovimentacaoCompraTest.php`.
- **Status: 🧪** _(nível do mutador de entrada; ver UC-EST-02b pra reforço de fluxo)._

---

## UC-EST-03 · Devolução de venda → ENTRA (volta pro estoque)
- **Fluxo:** cliente devolve item de uma venda. A devolução reintegra `qty_available` no local da venda, pela quantidade devolvida (DOC-RAIZ §3 `sell_return` → `addSellReturn` → `updateProductQuantity`, TransactionUtil.php:6229 (verificado@01c20fa)). Caminho NÚCLEO UltimatePOS.
- **Aceite:** Dado venda de 5 com saldo pós-venda `qty_available=8` · Quando devolve 2 · Então `qty_available=10`. E: devolução parcial reintegra só o devolvido (devolve 1 de 5 → +1).
- **Teste:** `tests/Feature/Estoque/EstoqueDevolucaoVendaTest.php`.
- **Status: 🧪** _(fluxo núcleo `addSellReturn`; o caminho Vestuario `DevolucaoService` é o UC-EST-04 abaixo)._

---

## UC-EST-04 · Devolução Vestuario → REINTEGRA estoque (bug Tier 0 CORRIGIDO)
- **Fluxo:** devolução pelo módulo Vestuario (`DevolucaoService::registrarDevolucao` — estorno_dinheiro / crédito ficha / troca). O item físico volta pra loja, então o saldo do sistema volta (DOC-RAIZ §3 `sell_return` → ENTRA), como o núcleo faz em `addSellReturn`.
- **Era bug (RED-SPEC), CORRIGIDO 2026-07-02 (Wagner-aprovado, regra mestre VALOR/ESTOQUE):** o service reintegra a quantidade devolvida no local da venda via `ProductUtil::updateProductQuantity` (auditável — INV-1/INV-5), no `DB::transaction` (INV-3), com guard Tier 0 cross-tenant (ADR 0093). Reason-agnostic (todos os tipos).
- **Aceite:** Dado saldo pós-venda `qty_available=8` · Quando `registrarDevolucao(estorno_dinheiro, quantidade_devolvida=2)` · Então `qty_available=10`. E: credito_ficha reintegra igual. E: devolver sell_line de outro business é rejeitado (não reintegra).
- **Teste:** `tests/Feature/Estoque/EstoqueDevolucaoVestuarioTest.php`.
- **Status: 🧪** _(fix aplicado + 3 asserts verdes na lane MySQL; `casos:results` bumpa pra ✅)._

---

## UC-EST-05 · Ajuste de estoque → SAI (normal) / reverte ao deletar
- **Fluxo:** ajuste manual de estoque. Um ajuste de saída baixa `qty_available` pela quantidade ajustada (DOC-RAIZ §3 `stock_adjustment` → `decreaseProductQuantity`); deletar o ajuste reverte (devolve) o saldo.
- **Aceite:** Dado `qty_available=10` · Quando ajuste de saída de 4 · Então `qty_available=6`. E: deletar o ajuste devolve → 10.
- **Teste:** `tests/Feature/Estoque/EstoqueAjusteTest.php`.
- **Status: 🧪** _(nível do mutador; verde a capturar na lane MySQL)._

---

## UC-EST-06 · Transferência entre locais → SAI origem + ENTRA destino
- **Fluxo:** transferência de estoque entre duas locations. Decrementa o saldo da ORIGEM e incrementa o do DESTINO pela mesma quantidade, conservando o total (DOC-RAIZ §3 `sell_transfer`+`purchase_transfer` → `decreaseProductQuantity`+`updateProductQuantity`).
- **Aceite:** Dado origem=10 e destino=2 · Quando transfere 3 · Então origem=7, destino=5, total conservado=12. E: um TERCEIRO local do mesmo produto não é tocado.
- **Teste:** `tests/Feature/Estoque/EstoqueTransferenciaTest.php`.
- **Status: 🧪** _(prova o par de 2 lados + especificidade por local — não-tautológico)._

---

## UC-EST-07 · Estoque inicial (opening) → ENTRA
- **Fluxo:** informar estoque inicial de um produto num local cria o saldo pela quantidade informada (DOC-RAIZ §3 `opening_stock` → `addSingleProductOpeningStock` → `updateProductQuantity` + Transaction `opening_stock`). Fluxo REAL.
- **Aceite:** Dado produto sem VLD · Quando opening de 10 no local · Então `qty_available=10`.
- **Teste:** `tests/Feature/Estoque/EstoqueOpeningStockTest.php`.
- **Status: 🧪** _(fluxo real `addSingleProductOpeningStock`)._

---

## UC-EST-08 · Fabricação / kit → consome componentes + produz acabado
- **Fluxo:** montar um kit / produzir um acabado consome o saldo de cada componente pela quantidade da receita (`decreaseProductQuantityCombo`) e entra o saldo do acabado (`updateProductQuantity`).
- **Aceite:** Dado compA=20 e compB=20 · Quando fabrica com receita [A×2, B×1] · Então A=18, B=19 (quantidades distintas). E: produzir 5 do acabado → acabado=5.
- **Teste:** `tests/Feature/Estoque/EstoqueFabricacaoTest.php`.
- **Status: 🧪** _(decomposição de combo/kit; fluxo completo Modules/Manufacturing = UC-EST-08B follow-up)._

---

## UC-EST-08B · Ordem de fabricação: finalizar dá entrada no acabado e baixa os insumos; rascunho não mexe
- **Fluxo:** a ordem de produção da Fabricação (`Modules/Manufacturing`, `ProductionController` store e update) grava a ordem; só ao finalizar o acabado entra no local (`createOrUpdatePurchaseLines` → `updateProductQuantity`), cada insumo baixa no mesmo local (`decreaseProductQuantity`) e a compra de onde ele sai registra o consumo (`mapPurchaseSell` → `purchase_lines.mfg_quantity_used`). Unidades perdidas na ordem não entram no estoque.
- **Aceite:** Dado insumo com 20 em estoque · Quando finalizo uma ordem de 3 que consome 6 (POST, ou PUT de um rascunho) · Então acabado=3, insumo=14 e a compra do insumo registra 6 consumidos · Quando gravo como rascunho · Então nada muda · Dado 5 produzidas e 1 perdida · Então acabado=4.
- **Fonte:** handoff Fabricação §6 regra 3 e §9 (finalizar é atômico: ordem + entrada + baixa).
- **Teste:** `Modules/Manufacturing/Tests/Feature/OrdemFinalizarEstoqueTest.php`.
- **Status: 🧪**

---

## UC-EST-09 · Transferência CONCLUÍDA é terminal → repetir NÃO movimenta de novo
- **Fluxo:** a transferência move o saldo no instante em que vira terminal (`final`/`received`). Repetir a conclusão — `POST /stock-transfers/update-status/{id}` ou `PUT /stock-transfers/{id}` — tem de ser RECUSADO, senão o saldo é movido outra vez, sem teto (`decreaseProductQuantity` usa `decrement()` puro, então a origem atravessa o zero). Contrato R-XFER-003 do `StockTransfer/Index.charter.md`; complementa UC-EST-06, que cobre UMA transferência mas não a repetição.
- **Aceite:** Dado origem=7 e destino=3 numa transferência já `final` · Quando repete a conclusão pelos DOIS caminhos · Então origem=7 e destino=3 (intocados). E: 3 repetições seguidas não levam a origem a −2.
- **Teste:** `tests/Feature/Estoque/EstoqueTransferenciaIdempotenciaTest.php`.
- **Status: 🧪** _(2 controles positivos provam que ambos os caminhos movimentam quando DEVEM — sem eles o verde seria vácuo. Defeito confirmado em 2026-09-04 e corrigido no mesmo PR: o guard comparava o status persistido com `'completed'`, que é vocabulário de ENTRADA e nunca é gravado desde a migration `2020_09_07_171059`. Dano em produção no dia do achado: ZERO — nenhuma transferência existia.)_

---

## UC-EST-20 · Quantidade com três casas entra igual no lote e no saldo
- **Fluxo:** importação de estoque inicial e de produtos (único e com variações). O lote e o saldo gravam o mesmo número; a planilha usa ponto decimal.
- **Aceite:** Dado a planilha com 1.125 · Quando importa · Então lote=1,125 e saldo=1,125.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-21 · Kit devolvido: as peças voltam ao estoque e só o kit tem valor
- **Fluxo:** devolução de venda. O kit não tem saldo próprio, então as peças voltam na proporção do kit devolvido (saldo, lote e `quantity_returned`), e cancelar a devolução desfaz. A peça não é devolvida em separado.
- **Aceite:** Dado 1 kit de 100,00 = 2 A + 1 B, com A=4 e B=4 depois da venda · Quando devolve o kit · Então crédito=100, A=6, B=5 · Quando pede a peça em separado · Então recusa e nada muda.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-22 · Finalizar rascunho em caixa baixa as unidades da caixa
- **Fluxo:** `adjustProductStockForInvoice` converte a quantidade da tela pela unidade escolhida, como a gravação da linha já faz.
- **Aceite:** Dado saldo 100 e rascunho de 2 caixas de 12 · Quando finaliza · Então linha=24, lote=24, saldo=76.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-23 · Ajuste de vários produtos: cada linha liga uma vez ao seu lote
- **Fluxo:** `mapPurchaseSell` do ajuste. Sem lote de origem, a ligação aponta para a linha do ajuste, nunca para uma venda.
- **Aceite:** Dado 3 produtos com lote de 10 · Quando ajusta 3 de cada · Então uma ligação por lote e 3 ajustados em cada · Quando exclui · Então 0 em cada lote e saldo 10.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-24 · Reduzir a venda que saiu de dois lotes devolve só a diferença
- **Fluxo:** edição da venda (`mapDecrementPurchaseQuantity`): cada lote recebe só o que cedeu.
- **Aceite:** Dado venda de 5 (3 do lote antigo + 2 do novo) e saldo 8 · Quando reduz para 1 · Então antigo=1, novo=0, saldo=12.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-25 · Reserva já consumida não baixa de novo ao virar venda
- **Fluxo:** a etapa do processo pode dar saída no material ainda no rascunho. Ao finalizar (conversão ou edição), a saída da reserva volta e a venda faz a baixa única, com lote. A devolução da reserva é idempotente (`ReservaConsumidaDaVenda`).
- **Aceite:** Dado saldo 10 e rascunho de 5 já consumido (saldo 5) · Quando converte ou finaliza · Então saldo=5 e lote=5 vendidos.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-26 · Abrir o histórico não grava saldo nem mostra outra empresa
- **Fluxo:** `/products/stock-history/{id}` só lê. Ordem de produção pendente não entra na conta.
- **Aceite:** Dado saldo 10 e uma ordem pendente de 100 · Quando abre o histórico · Então saldo=10 e a soma dos movimentos=10. Dado variação e local de outra empresa · Então nada dela aparece nem muda.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-27 · Excluir transferência que saiu de vários lotes devolve todos
- **Fluxo:** `StockTransferController@destroy` percorre todas as ligações da linha; material já usado no destino (vendido, ajustado, devolvido ou consumido) segura a exclusão.
- **Aceite:** Dado lotes de 3 e 10 e transferência de 5 · Quando exclui · Então os dois lotes voltam a 0 vendidos, origem=13, destino=0.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-28 · Excluir venda cancelada não devolve o estoque de novo
- **Fluxo:** o cancelamento já devolveu o material. A exclusão depois dele é recusada ou não mexe no saldo.
- **Aceite:** Dado venda de 3 cancelada (saldo 10, lote 0) · Quando exclui · Então saldo=10 e lote=0.
- **Teste:** `tests/Feature/Estoque/QaEstoqueCasosTest.php`.
- **Status: 🧪**

---

## UC-EST-29 · A tela de compra só alcança compra
- **Fluxo:** excluir e editar (`PurchaseController`) buscam pelo número, pela empresa e pelo tipo.
- **Aceite:** Dado o número de uma venda da empresa · Quando chega em excluir ou editar compra · Então responde 404 e a venda fica como estava. Controle: excluir a própria compra apaga a compra e tira o saldo.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-30 · Filial, fornecedor e produto são da empresa
- **Fluxo:** compra, pedido, ajuste e transferência conferem cada código antes de gravar (ADR 0093).
- **Aceite:** Dado filial, fornecedor ou produto da empresa 99 · Quando a 98 envia o formulário · Então nada é gravado e nenhum saldo muda. Controle: o mesmo pedido, só com dados da 98, grava.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-31 · A quantidade entra e volta exata, com até quatro casas
- **Fluxo:** compra, recebimento pela troca de situação e exclusão de ajuste movem a quantidade sem arredondar para duas casas.
- **Aceite:** Dado compra de 2,125 · Então saldo=2,125 e lote=2,125. Dado saldo 10 e ajuste de 2,125 · Quando exclui o ajuste · Então saldo=10. Repetir "recebida" não soma de novo.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-32 · Quantidade maior que zero e custo não negativo
- **Fluxo:** compra, pedido, requisição, ajuste e transferência.
- **Aceite:** Dado saldo 10 · Quando envia -3, 0 ou custo -5 · Então nada é gravado e saldo=10.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-33 · O segundo clique não grava de novo
- **Fluxo:** o envio repetido (mesma pessoa, mesma tela, mesmo conteúdo, até 20 segundos) não chega ao controller.
- **Aceite:** Dado saldo 10 · Quando o mesmo formulário é enviado duas vezes · Então há um documento e o saldo muda uma vez, em compra, ajuste, transferência e ordem de fabricação. Controle: o envio recusado pode ser refeito na hora.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-34 · A compra não fica abaixo do que já foi devolvido
- **Fluxo:** editar a compra compara a nova quantidade com a devolvida ao fornecedor.
- **Aceite:** Dado compra de 5 com 4 devolvidos (saldo 1) · Quando edita para 2 · Então é recusada e saldo=1. Controle: para 4, saldo=0.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-35 · O insumo já usado na fabricação não volta ao fornecedor
- **Fluxo:** o limite da devolução desconta também o que a fabricação consumiu do lote.
- **Aceite:** Dado lote de 5 com 4 usados (saldo 1) · Quando devolve 5 · Então é recusada e saldo=1. Controle: devolver 1 deixa saldo=0.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-36 · Excluir a compra reabre o pedido que ela atendia
- **Fluxo:** excluir a compra devolve a quantidade à linha do pedido e recalcula a situação dele.
- **Aceite:** Dado pedido de 5 concluído por uma compra de 5 · Quando exclui a compra · Então saldo=0, recebido=0 e o pedido volta a "pedido".
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-37 · O total fecha com os itens
- **Fluxo:** compra e pedido somam itens, desconto, imposto, frete e despesas no servidor; o ajuste calcula o próprio valor.
- **Aceite:** Dado 3 x 10 com total 1 · Então compra e pedido são recusados. Dado ajuste de 3 x 10 com total 9999 vindo da tela · Então grava 30. Diferença de um centavo passa.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-38 · A filial é uma das que o usuário pode usar
- **Fluxo:** a mesma lista de filiais que a tela oferece vale no servidor, na empresa que ligar `conferir_loja_ao_gravar`. Nasce desligada.
- **Aceite:** Dado usuário só da filial A · Quando envia compra, ajuste ou transferência saindo da filial B · Então, com a chave ligada, nada é gravado; desligada, grava como antes e fica um aviso no registro. Controle: na filial A, a compra grava.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-39 · Situação e itens que a tela não oferece são recusados
- **Fluxo:** situação fora da lista, formulário sem item e transferência para a própria filial.
- **Aceite:** Quando chega situação inventada, ajuste ou requisição sem item, ou origem igual ao destino · Então nada é gravado e a compra existente mantém a situação.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/PortaDoMovimentoTest.php`.
- **Status: 🧪**

---

## UC-EST-40 · A conferência de filiais só conta
- **Fluxo:** `php artisan estoque:conferir-filiais` mostra código da empresa e quantidades, sem nome nem valor.
- **Aceite:** Dado saldo, compra, fornecedor e produto trocados entre 98 e 99 · Quando roda · Então cada um é contado uma vez e nada é alterado.
- **Contrato:** US-ESTOQUE-006.
- **Teste:** `tests/Feature/Estoque/ConferirFiliaisCommandTest.php`.
- **Status: 🧪**

---

## UC-INV-02 · INV-2: rascunho/cotação NÃO movimenta
- **Contrato (§7 INV-2):** só status terminal (`final`/`received`) mexe saldo. Venda em RASCUNHO ou COTAÇÃO não toca `qty_available`.
- **Aceite:** Dado `qty_available=10` · Quando `adjustProductStockForInvoice` draft→draft (ou quotation) · Então `qty_available=10` (intocado).
- **Teste:** `tests/Feature/Estoque/EstoqueInvarianteRascunhoTest.php`.
- **Status: 🧪**

---

## UC-INV-03 · INV-3: movimentação dentro de DB::transaction (atomicidade)
- **Contrato (§7 INV-3):** movimento roda dentro de `DB::transaction` → falha no meio = nada persiste (movimento parcial não vaza). Prova behavioral, não grep estrutural.
- **Aceite:** Dado `qty_available=10` · Quando uma baixa dentro de `DB::transaction` estoura · Então `qty_available=10` (revertido). Contraprova: sem exceção, commita → 6.
- **Teste:** `tests/Feature/Estoque/EstoqueInvarianteTransacaoTest.php`.
- **Status: 🧪**

---

## UC-INV-05 · INV-5: enable_stock=0 não movimenta
- **Contrato (§7 INV-5):** produto sem controle de estoque (`enable_stock=0`) não tem o saldo mexido — os mutadores checam `enable_stock == 1` antes de tocar `qty_available`.
- **Aceite:** Dado produto `enable_stock=0` com VLD=10 · Quando baixa/entrada · Então `qty_available=10` (guard). Contraprova: `enable_stock=1` baixa → 7.
- **Teste:** `tests/Feature/Estoque/EstoqueInvarianteEnableStockTest.php`.
- **Status: 🧪**

---

## UC-INV-06 · INV-6: isolamento multi-tenant do saldo
- **Contrato (§6/§7 INV-6, ADR 0093):** VLD não tem `business_id`; isolamento é TRANSITIVO (variation_id/location_id/product_id são PKs globais únicas — sem colisão entre businesses). Movimento do biz=1 não alcança o saldo do biz=2.
- **Aceite:** Dado biz=1 (V1/L1=10) e biz=2 (V2/L2=10), IDs distintos · Quando baixa 3 no biz=1 · Então biz=1=7 e **biz=2=10 intocado**.
- **Teste:** `tests/Feature/Estoque/EstoqueInvarianteTenantTest.php` (requer 2º tenant — lane seed biz=1/biz=2).
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado (heading `## UC-…`) sem teste citando o id = órfão → falha o gate.
> Os itens abaixo ficam SEM heading de UC de propósito até existir teste real — visíveis,
> não esquecidos, sem virar dívida no baseline.

- **[BACKLOG] UC-EST-02b — Compra RASCUNHO não entra / RECEIVED entra (decisão de status via `createOrUpdatePurchaseLines`)** — reforço não-tautológico do UC-EST-02: provar que só o status terminal `received` movimenta. Exige fixture de purchase Transaction + purchase_lines.
- **[BACKLOG] OS OficinaAuto → baixa peça ao concluir** — já coberto por `Modules/OficinaAuto/Tests/Feature/ServiceOrderItemStockBaixaTest.php` (skip-gracioso; roda no CT 100).
- **[BACKLOG] INV-1/INV-4** — já cobertas: INV-1 (saldo só por caminho auditável) por `ProductStockLogsActivityTest`/`ConsumirEstoqueAuditTest`; INV-4 (reserva ≠ baixa) por `StockReservationsTest` (caso 9).

> **Bug UC-EST-04 CORRIGIDO** (Wagner-aprovado 2026-07-02): a suspeita "Devolução Vestuario não reintegra estoque" foi confirmada, virou red-spec e agora está fechada — o `DevolucaoService` reintegra via ProductUtil auditável. O caminho era um scaffold (US-VEST-021, não wired) → zero impacto retroativo em dados.

## Como rodar a suíte
1. **Lane CI:** `estoque-pest.yml` (MySQL real + seed biz=1/biz=2 via `pest-mysql-setup`) — allowlist verde (catraca).
2. **CT 100:** `tailscale ssh root@ct100-mcp "docker exec -e DB_CONNECTION=mysql oimpresso-staging php artisan test --filter=Estoque"`.
3. **NUNCA local/Hostinger** (proibicoes — Pest só no CT 100). Captura de veredito: `npm run casos:results` sobre o JUnit da lane → bumpa Status 🧪→✅.

## Trilha do tempo
- 2026-07-02 · [CC] criado — PR1 do mandato "cobertura real de estoque": `EstoqueFixture` + UC-EST-01/02/03 (venda/compra/devolução) + lane `estoque-pest.yml`. 9 asserts VERDES na lane MySQL (não skip). UCs em 🧪 até `casos:results` capturar o verde no manifesto G-7.
- 2026-07-02 · [CC] UC-EST-04 (red-spec ❌) — bug Tier 0 confirmado: `Vestuario\DevolucaoService` não reintegra estoque. Contrato pronto (`markTestSkipped`); fix aguarda decisão Wagner (regra mestre VALOR/ESTOQUE).
- 2026-07-02 · [CC] PR2 — UC-EST-05 ajuste · UC-EST-06 transferência (par 2-lados + conservação) · UC-EST-07 opening (fluxo real) · UC-EST-08 fabricação/kit (decomposição combo).
- 2026-07-02 · [CC] PR3 — invariantes UC-INV-02 (rascunho não move) · UC-INV-03 (DB::transaction atômica, behavioral) · UC-INV-05 (enable_stock=0 guard) · UC-INV-06 (isolamento tenant transitivo biz=1 vs biz=2). INV-1/INV-4 já cobertas alhures.
- 2026-07-02 · [CC] UC-EST-04 fix — `Vestuario\DevolucaoService::registrarDevolucao` passa a reintegrar estoque (ProductUtil auditável + guard Tier 0). Red-spec ❌ → contrato vivo 🧪. Scaffold não-wired = zero impacto retroativo.
- 2026-09-04 · [CC] UC-EST-09 — idempotência da transferência (R-XFER-003). Defeito confirmado no CT 100 (origem 7→4 numa repetição; 7→−2 em três) e corrigido nos DOIS caminhos (`updateStatus` e `update`), com 2 controles positivos travando o verde contra vácuo. Produção media ZERO transferências no dia, então o fix é preventivo e não houve backfill.
- 2026-12-24 · [CC] UC-EST-20 a UC-EST-28: casos da revisão de qualidade de estoque (importação com três casas, kit na devolução, caixa, ajuste e transferência de vários lotes, redução de venda, reserva consumida, histórico só de leitura, venda cancelada).
- 2026-12-24 · [CC] UC-EST-29 a UC-EST-40: a conferência no servidor antes de mexer no estoque (US-ESTOQUE-006), com o controle positivo ao lado de cada recusa.
