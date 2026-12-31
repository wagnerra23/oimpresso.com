---
id: resources-js-pages-estoque-movimentacao-casos
casos: Movimentação de estoque (domínio) · núcleo UltimatePOS + Modules
irmaos: memory/requisitos/Estoque/DOC-RAIZ-ESTOQUE.md (contrato — matriz §3 + invariantes §7)
tecnica: Caso de uso = fluxo de negócio que MOVE saldo + critério de aceite (Dado/Quando/Então) verificável por Pest que QUEBRA quando o saldo não move certo.
por_que: os movimentos do dia-a-dia (venda, compra, devolução, ajuste, transferência, opening, fabricação) não tinham UM teste sequer afirmando o delta de qty_available. Isto é o contrato de não-regressão do estoque (pedido Wagner 2026-07-02).
owner: wagner
last_run: "2026-12-30"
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

## UC-EST-41 · O pedido conclui por linha, e o recebimento respeita o limite de quem ligou a regra
- **Fluxo:** a situação do pedido olha cada linha; `receber_ate_o_pedido` (desligada) limita o recebido ao pedido mais a tolerância.
- **Aceite:** Dado pedido de 5 · Quando recebe 7 · Então conclui. Dado outra linha faltando · Então fica parcial. Com a regra em 10% e pedido de 10: 12 é recusado, 11 passa.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

---

## UC-EST-42 · A ordem de fabricação diz qual insumo falta
- **Fluxo:** a falta de insumo volta à tela com o nome do produto.
- **Aceite:** Dado insumo=5 e ordem que consome 6 · Então nada é gravado, saldo=5 e a mensagem traz o nome do insumo.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

---

## UC-EST-43 · Concluir a transferência pela situação cobre a venda sem lote do destino, em quem ligou a regra
- **Fluxo:** com `transferencia_cobre_venda_sem_lote`, a entrada é marcada como recebida antes de casar as vendas sem lote. Desligada, a venda segue sem lote e o custo dela não muda.
- **Aceite:** Dado destino em -2 por venda sem lote · Quando conclui uma transferência de 4 pela situação · Então destino=2 nos dois casos; só com a regra ligada a venda fica no lote que chegou.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

---

## UC-EST-44 · Compra paga e pedido já recebido só não excluem em quem ligou a regra
- **Fluxo:** `compra_paga_nao_exclui` e `pedido_recebido_nao_exclui`, desligadas.
- **Aceite:** Dado compra paga ou pedido com recebimento · Quando exclui · Então, com a regra, é recusada; sem ela, segue como antes.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

---

## UC-EST-45 · Reabrir a ordem finalizada desfaz o estoque
- **Fluxo:** `POST /manufacturing/production/{id}/reabrir`, só com `reabrir_ordem_finalizada`.
- **Aceite:** Dado ordem que fez 3 com 6 de insumo (3 e 14) · Quando reabre · Então 0 e 20, lote sem uso e ordem em rascunho; repetir não mexe. Com produto já vendido, recusa.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

---

## UC-EST-46 · O custo do produto pronto pode vir do lote consumido
- **Fluxo:** `custo_pelo_lote_consumido`, desligada; a prévia compara sem gravar.
- **Aceite:** Dado lotes de 4 a 10 e 10 a 16, consumo de 8, custo extra 40, 8 boas · Então custo=18 com a regra e 35 sem ela (cadastro a 30). O custo do semiacabado sobe para o produto que o consome.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

---

## UC-EST-47 · Filtro fora do formato não derruba a lista, e o comando liga regra de uma empresa só
- **Fluxo:** listas de compra, pedido, ajuste e transferência ignoram o filtro inválido.
- **Aceite:** Quando o endereço traz lista ou data inválida · Então a lista abre. Regra ligada na 98 não vale na 99.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

---

## UC-EST-48 · Mudar o consumo ao finalizar baixa o lote pela quantidade nova
- **Fluxo:** a ordem relê as linhas de consumo antes de casar com os lotes.
- **Aceite:** Dado rascunho com consumo de 6 e insumo=20 · Quando finaliza com 8 · Então saldo=12 e uso do lote=8.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

---

## UC-EST-49 · A conferência de custo conta a compra gravada mil vezes maior
- **Fluxo:** `php artisan compras:custo-mil-vezes-maior` procura custo gravado = custo cheio menos desconto × 1000. Só lê.
- **Aceite:** Dado custo cheio 22,50 com 5% de desconto gravado como 21375, outro como 21,375 e um item de 25000 sem desconto · Quando roda · Então conta só o primeiro.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/ConferirFiliaisCommandTest.php`.
- **Status: 🧪**

## UC-EST-50 · O custo do item da nota do fornecedor soma o que ela cobra dele · `[V0]`
- **Fluxo:** Nova compra › Enviar o XML da nota. Custo = (produtos − desconto + frete, seguro e despesas + IPI e ICMS retido) ÷ (quantidade da nota × conversão).
- **Aceite:** Dado 10 rolos por 1000, desconto 100, frete 50, IPI 90, ST 60 e 1 rolo = 160 m² · Quando ligo e salvo · Então entram 1600 m² a 0,6875 e a compra fica em 1100, o valor da nota.
- **Contrato:** US-COM-003.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-51 · A ligação e a conversão ficam lembradas por fornecedor
- **Aceite:** Dado o item ligado uma vez com conversão 160 · Quando chega outra nota do mesmo fornecedor · Então a linha já vem pronta.
- **Contrato:** US-COM-003, US-COM-012.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-52 · Código de barras igual só sugere · `[T0]`
- **Aceite:** Dado um produto com o mesmo código de barras · Quando a nota chega · Então ele é sugerido e nada é ligado; o produto da empresa vizinha não aparece nem liga.
- **Contrato:** US-COM-012.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-53 · Bonificação entra no estoque sem custo e fora da conta · `[V0]`
- **Aceite:** Dado um item de bonificação de 40 numa nota de 240 · Quando salvo · Então a compra fica em 200, o item entra no saldo e o custo do cadastro dele não vira zero.
- **Contrato:** US-COM-003.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-54 · Lote e validade vêm da nota
- **Aceite:** Dado um item com dois lotes · Quando salvo · Então são duas linhas, cada uma com lote, validade e quantidade.
- **Contrato:** US-COM-003.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-55 · A nota atende vários pedidos, do mais antigo para o mais novo
- **Aceite:** Dado pedidos de 4 e de 5 e uma nota de 12 · Quando ligo · Então vão 4 e 5 para os pedidos e 3 ficam sem pedido; ao salvar, os dois concluem.
- **Contrato:** US-COM-003, US-COM-013.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-56 · Item sem produto não trava a nota (D-20) · `[V0]`
- **Aceite:** Dado uma nota de 290 com um item de 90 sem produto · Quando salvo · Então a conta é de 290 e só o item ligado entra; ao ligar o outro, ele entra na mesma compra com o custo da nota, uma vez só, sem mudar o total. Enquanto falta ligar, a compra não é editada.
- **Contrato:** US-COM-003.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-57 · A mesma nota entra uma vez, no fornecedor e na empresa certos · `[T0]`
- **Aceite:** Nota que já virou compra, fornecedor com outro CNPJ, empresa vizinha ou regra desligada: nada é gravado. Reenviar a nota que ainda não virou compra abre a mesma nota, com o que já foi ligado.
- **Contrato:** US-COM-003.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-58 · Fornecedor e produto que faltam nascem da nota
- **Aceite:** Dado CNPJ e item sem cadastro · Quando cadastro pela nota · Então nascem com os dados dela, já ligados; repetir não duplica o fornecedor.
- **Contrato:** US-COM-003.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-59 · O lote que vence antes sai antes · `[V0]`
- **Fluxo:** regra `vence_primeiro_sai_primeiro`, desligada por padrão. Vale para venda, perda e produção.
- **Aceite:** Dado lotes de 5 sem validade, a vencer em 60 e em 10 dias, comprados nessa ordem · Quando baixo 7 · Então saem 5 do que vence em 10 e 2 do de 60; desligada, saem 5 e 2 dos dois mais antigos.
- **Contrato:** US-ESTOQUE-009.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

## UC-EST-60 · Lote vencido não é usado na venda
- **Fluxo:** configuração da empresa "parar de vender" o vencido.
- **Aceite:** Dado um lote vencido e um bom · Quando a venda baixa 4 · Então sai do lote bom. O mesmo vale para o lote que vence dentro dos dias de "parar de vender antes", venham eles da sessão como número ou como texto.
- **Contrato:** US-ESTOQUE-009.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

## UC-EST-61 · Período fechado não recebe lançamento · `[V0]`
- **Fluxo:** regra `periodo_fechado_ate` com a data. Compra, devolução, ajuste, transferência e ordem.
- **Aceite:** Dado o período fechado até 10 dias atrás · Quando lanço, mudo ou excluo algo de 20 dias atrás · Então é recusado e o saldo não muda; com data de hoje, segue normal.
- **Contrato:** US-ESTOQUE-009.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

## UC-EST-62 · Encerrar o que o fornecedor não vai entregar
- **Fluxo:** lista de pedidos › Encerrar, com motivo. Regra `encerrar_pedido`.
- **Aceite:** Dado um pedido de 10 que recebeu 4 · Quando encerro · Então os 6 deixam de contar como a chegar e o motivo fica na trilha; reabrir devolve os 6.
- **Contrato:** US-ESTOQUE-009.
- **Teste:** `tests/Feature/Estoque/RegrasDeSuprimentosTest.php`.
- **Status: 🧪**

## UC-EST-63 · A ordem sabe com qual receita nasceu
- **Fluxo:** Fabricação › Produção › painel da ordem, quadro "Previsto e usado". A versão é guardada sozinha quando a receita ou a ordem é gravada; receita igual não gera versão nova.
- **Aceite:** Dado uma receita de 2 de insumo por unidade e uma ordem de 10 que usou 23 · Quando a receita passa a 3 · Então a ordem continua com previsto 20 e usado 23. Unidade perdida também conta no previsto. Ao lado, quanto a diferença custou, só para quem vê custo. Ordem de antes desta função não mostra o quadro.
- **Contrato:** US-ESTOQUE-010.
- **Teste:** `tests/Feature/Estoque/AndamentoDaOrdemTest.php` e `tests/js/manufacturing-ordem-em-andamento.test.tsx`.
- **Status: 🧪**

## UC-EST-64 · Terminar uma parte da ordem
- **Fluxo:** painel da ordem em rascunho › Terminar parte. Regra `andamento_da_ordem`.
- **Aceite:** Dado uma ordem de 10 com 20 de insumo · Quando termino 4 · Então entram 4, saem 8 de insumo do saldo e do lote, e a ordem segue em rascunho com 6 e 12; custo extra fixo é repartido na mesma proporção. Terminar as 6 fecha a ordem. Mais do que falta, ou sem insumo no estoque: nada é gravado.
- **Contrato:** US-ESTOQUE-010.
- **Teste:** `tests/Feature/Estoque/AndamentoDaOrdemTest.php` e `tests/js/manufacturing-ordem-em-andamento.test.tsx`.
- **Status: 🧪**

## UC-EST-65 · Trocar um insumo só nesta ordem
- **Fluxo:** painel da ordem em rascunho › botão de troca no insumo. Regra `andamento_da_ordem`.
- **Aceite:** Dado uma ordem com 20 do insumo A · Quando troco por 15 do B · Então o custo da ordem é refeito com o B, ao terminar quem sai é o B, e a receita continua com o A. O próprio produto da ordem e produto de outra empresa são recusados.
- **Contrato:** US-ESTOQUE-010.
- **Teste:** `tests/Feature/Estoque/AndamentoDaOrdemTest.php` e `tests/js/manufacturing-ordem-em-andamento.test.tsx`.
- **Status: 🧪**

## UC-EST-66 · Duas pessoas vendendo a última peça
- **Fluxo:** qualquer saída que casa com lote (venda, ajuste, transferência, ordem). Vale sempre, sem regra: é conserto.
- **Aceite:** Dado 1 peça e duas vendas ao mesmo tempo · Quando a outra grava primeiro · Então a minha é recusada com o aviso de falta, em vez de as duas levarem a mesma peça; na empresa que vende sem saldo, a minha passa sem lote e a baixa da outra não se perde.
- **Contrato:** US-ESTOQUE-009.
- **Teste:** `tests/Feature/Estoque/UltimaPecaDisputadaTest.php` (duas conexões de verdade; sem o conserto, falha).
- **Status: 🧪**

## UC-EST-67 · O mesmo documento excluído em duas telas
- **Fluxo:** excluir compra, ajuste, venda, transferência ou devolução ao fornecedor. Vale sempre, sem regra: é conserto.
- **Aceite:** Dado um documento aberto por duas pessoas · Quando as duas excluem juntas · Então o saldo e o lote andam uma vez; quem chega depois recebe a resposta de documento que não existe mais. Quem espera mais de 15 segundos recebe o aviso, e outro documento não espera ninguém.
- **Contrato:** US-ESTOQUE-013.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php` (dois processos de verdade; sem o conserto, falha).
- **Status: 🧪**

## UC-EST-68 · Duas devoluções da mesma compra ao mesmo tempo
- **Fluxo:** devolver compra pela tela de devolução ao fornecedor.
- **Aceite:** Dado uma compra de 10 · Quando duas pessoas devolvem 8 juntas · Então o saldo fica 2 e existe uma devolução só, em vez de saldo -6.
- **Contrato:** US-ESTOQUE-013.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php` (dois processos de verdade; sem o conserto, falha).
- **Status: 🧪**

## UC-EST-69 · A mesma ordem finalizada em duas telas
- **Fluxo:** finalizar ordem de fabricação em rascunho.
- **Aceite:** Dado uma ordem de 10 que usa 20 de insumo · Quando duas pessoas finalizam juntas · Então entram 10 e saem 20, em vez de 20 e 40.
- **Contrato:** US-ESTOQUE-013.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php` (dois processos de verdade; sem o conserto, falha).
- **Status: 🧪**

## UC-EST-70 · Duas entradas do mesmo pedido ao mesmo tempo
- **Fluxo:** lançar compra ligada a pedido de compra.
- **Aceite:** Dado um pedido de 10 · Quando uma pessoa recebe 4 e outra 6 juntas · Então o pedido fica com 10 recebidos e completo.
- **Contrato:** US-ESTOQUE-013.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php` (dois processos de verdade; sem o conserto, falha).
- **Status: 🧪**

## UC-EST-71 · Onde o estoque pode ter andado em dobro
- **Fluxo:** `php artisan estoque:conferir-dobro [--business=] [--desde=]`. Só lê.
- **Aceite:** Dado documento excluído duas vezes, devolução gravada duas vezes no mesmo minuto, ordem que gastou o insumo em dobro ou pedido com recebido diferente das entradas · Quando rodo o comando · Então cada um aparece com empresa, quantidade e datas, e nada é alterado. O que não deixou marca no documento (devolução ou ordem gravada em dobro) aparece pelo produto cujo saldo não bate com a soma dos documentos.
- **Contrato:** US-ESTOQUE-013.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php` (um caso de cada sinal e um que não é sinal).
- **Status: 🧪**

## UC-EST-72 · Transferir não cria nem some valor `[V0]`
- **Fluxo:** Estoque › Transferências, com a regra `transferencia_pelo_custo_do_lote` ligada na empresa.
- **Aceite:** Dado 10 a 10,00 e 10 a 20,00 na origem, com o cadastro em 20,00 · Quando transfiro 12 · Então chegam 12 a 11,6667 e o estoque continua valendo 300,00, concluindo na hora ou depois. Sem a regra, vale o custo informado, como sempre foi.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-73 · Quem não vê preço de compra não recebe o custo
- **Fluxo:** Estoque › Transferências e Ajustes › Novo, por quem não tem `view_purchase_price`, com `custo_so_para_quem_ve` ligada.
- **Aceite:** Dado um produto de 12,50 · Quando a pessoa transfere 4 ou ajusta 2 · Então a tela não recebe o custo e o servidor grava 50,00 e 25,00. Sem a regra, recebe como sempre recebeu.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-74 · Excluir ajuste ou ordem de filial que não é minha `[T0]`
- **Fluxo:** Lista de ajustes e de ordens, com `conferir_loja_ao_gravar` ligada.
- **Aceite:** Dado um ajuste e uma ordem da outra filial · Quando mando excluir · Então os dois são recusados com o motivo e o saldo não anda. Desligada, segue como antes e fica o aviso no registro. Despesa somada no custo só mexe na compra das filiais da pessoa.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-75 · Lote vencido não vira insumo
- **Fluxo:** Fabricação › Finalizar ordem, com `vencido_nao_entra_na_fabricacao` ligada.
- **Aceite:** Dado um lote vencido ontem e um que vence hoje · Quando a ordem gasta o insumo · Então sai do que vence hoje; se só houver vencido, a ordem é recusada com o motivo, mesmo na empresa que vende sem estoque.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-76 · Devolver ou corrigir a compra refaz o custo médio `[V0]`
- **Fluxo:** Compras › Editar e Devolver, com o custo médio móvel ligado.
- **Aceite:** Dado 10 a 10,00 e 10 a 20,00 (médio 15,00) · Quando corrijo o segundo preço para 30,00 · Então o médio vai a 20,00, mesmo que o total da compra não mude · Quando devolvo as 10 de 30,00 · Então volta a 10,00. Compra de antes da função não entra na conta por ter sido mexida.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-77 · Mês fechado não muda por nenhuma porta `[V0]`
- **Fluxo:** Qualquer tela, importação ou API, com `periodo_fechado_ate`.
- **Aceite:** Dado o mês fechado · Quando lanço devolução avulsa, venda, estoque inicial, reabro ordem, guardo sobra ou somo despesa com data nele · Então nada grava e a tela diz até quando está fechado. Recebimento, observação e orçamento antigo seguem livres.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-78 · Material com terceiro ou sem conferência segue no saldo, mas não sai `[V0]`
- **Fluxo:** Depósito › Nosso, com terceiros (`material_com_terceiro`) e a trava `bloquear_ate_conferir`.
- **Aceite:** Dado 10 em estoque e 4 no conserto · Quando tento tirar 7 · Então é recusado; 6 saem. Dado uma compra de hoje sem conferência · Quando tento vender ou transferir · Então só sai o que já estava conferido; a perda, por ajuste, sai.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-79 · Prazo por fornecedor na tela, e custo médio por empresa
- **Fluxo:** Planejamento › Prazo de entrega (`prazo_do_fornecedor`) e Custos › Custo médio (`custo_medio_movel`).
- **Aceite:** Dado um fornecedor e um produto · Quando gravo 9 dias · Então a reposição e o plano descontam esse prazo, e a lista mostra ao lado o que ele levou de verdade. O custo médio liga em uma empresa sem ligar nas outras.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-80 · Cancelar a venda entra na mesma fila `[V0]`
- **Fluxo:** Cancelar venda pela tela, pelo app, pela nota ou pela OS, junto com excluir ou devolver; devolução ao fornecedor pela tela nova junto com o formulário antigo.
- **Aceite:** Dado 10 comprados e 6 vendidos · Quando cancelo a venda e, ao mesmo tempo, excluo a mesma venda ou devolvo 5 dela · Então o saldo volta a 10, em qualquer ordem. Venda cancelada não aceita devolução, nem a que esperava a mercadoria.
- **Contrato:** US-ESTOQUE-013.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php`.
- **Status: 🧪**

## UC-EST-81 · As duas entradas do pedido, excluídas juntas, devolvem tudo a ele
- **Fluxo:** Compras, Excluir, em duas entradas do mesmo pedido.
- **Aceite:** Dado um pedido de 10 recebido em 4 e 6 · Quando as duas entradas são excluídas ao mesmo tempo · Então o saldo é zero, o recebido do pedido é zero e ele volta a esperar a mercadoria.
- **Contrato:** US-ESTOQUE-013.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php`.
- **Status: 🧪**

## UC-EST-82 · A nota do fornecedor que não vale não dá entrada
- **Fluxo:** Nova compra, Pela nota do fornecedor (`compra_pela_nota`), e a entrada por XML da loja.
- **Aceite:** Dado uma nota que o fornecedor cancelou, ou um arquivo com valor diferente do que a SEFAZ registrou · Quando tento dar entrada · Então é recusado com o motivo. Dado uma compra lançada à mão e ligada depois à nota · Então a nota não volta como item a ligar e a compra segue editável. Os itens da nota são gravados uma vez, mesmo com duas buscas juntas.
- **Contrato:** US-ESTOQUE-007.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`.
- **Status: 🧪**

## UC-EST-83 · Quem não vê custo também não o recebe na lista, no detalhe nem na impressão
- **Fluxo:** Estoque › Transferências e Ajustes, na empresa com `custo_so_para_quem_ve`.
- **Aceite:** Dado uma transferência e um ajuste com custo · Quando quem não tem a permissão de ver preço de compra abre a lista, o detalhe ou a edição (a nova e a antiga) ou imprime · Então nem o custo nem o total chegam ao navegador. Quem tem a permissão recebe tudo, e sem a regra nada muda.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-84 · A devolução de uma venda já cancelada não se exclui `[V0]`
- **Fluxo:** Vendas › Devoluções, Excluir.
- **Aceite:** Dado 10 comprados, 6 vendidos, 2 devolvidos e a venda cancelada depois · Quando excluo a devolução · Então é recusado com o motivo e o saldo segue 10. A conferência de movimento em dobro e o extrato também dão 10.
- **Contrato:** US-ESTOQUE-013.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php`.
- **Status: 🧪**

## UC-EST-85 · O imposto do lote viaja com a mercadoria `[V0]`
- **Fluxo:** Estoque › Transferências, com `transferencia_pelo_custo_do_lote`.
- **Aceite:** Dado lotes com imposto que somam 330,00 · Quando transfiro parte para outra filial · Então o estoque da empresa segue valendo 330,00 nas consultas.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-86 · A conferência refaz o custo médio, e religar recomeça do que há `[V0]`
- **Fluxo:** Compras › Conferir recebimento e a regra `custo_medio_movel`.
- **Aceite:** Dado 10 a 10,00 e 10 a 20,00 · Quando a conferência devolve 5 da segunda compra · Então o custo médio vai de 15,00 a 13,33. Dado a regra desligada durante uma compra · Quando religo · Então o custo médio é o do que há no estoque, não o do dia em que desligou.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-87 · Câmbio zero ou negativo não grava compra `[V0]`
- **Fluxo:** Compras › Nova e Editar.
- **Aceite:** Dado uma compra com câmbio 0 ou menor · Quando salvo por qualquer porta · Então é recusada com o motivo e o estoque não muda.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-88 · O custo sugerido vem da última entrada que chegou `[V0]`
- **Fluxo:** Estoque › Transferências e Ajustes, item novo; Compras › devolução sem compra. O servidor usa o mesmo valor quando preenche por quem não vê o custo.
- **Aceite:** Dado 10 peças recebidas a 269,50 e, depois, uma compra pendente, um pedido, uma requisição ou uma transferência a caminho da mesma peça a 10,00 · Quando coloco a peça na transferência, no ajuste ou na devolução · Então o custo sugerido e o gravado são 269,50. Sem nenhuma entrada recebida, vale o custo do cadastro.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-89 · Compra que não chegou não troca o custo do cadastro `[V0]`
- **Fluxo:** Compras › Nova, na empresa com "Editar produto direto na compra". O custo do cadastro é o que a ordem de fabricação, a perda e a receita usam.
- **Aceite:** Dado a peça com custo 269,50 no cadastro · Quando lanço uma compra pendente a 10,00 com novo preço de venda · Então o preço de venda muda na hora e o custo segue 269,50. Quando a compra é recebida, por Situação ou por Editar · Então o custo do cadastro passa a 10,00. Item de bonificação não zera o custo, e com a opção desligada nada muda no cadastro.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoLoteEFilialTest.php`.
- **Status: 🧪**

## UC-EST-90 · A conferência conta o que foi gravado com preço de compra que não tinha chegado
- **Fluxo:** `php artisan estoque:custo-antes-de-chegar`. Só lê; sai a empresa e contagens.
- **Aceite:** Dado uma peça recebida a 269,50 e uma compra pendente a 10,00 · Quando há transferências a 10,00, a 269,50 e a 77,00 digitado · Então conta só a primeira. Compra recebida só depois da transferência também conta; recebida antes, não. Nada é alterado.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/ConferirFiliaisCommandTest.php`.
- **Status: 🧪**

## UC-EST-91 · Quem não vê preço de compra não o recebe nas compras nem lança às cegas `[V0]`
- **Fluxo:** Compras › Compras (lista, detalhe e a lista antiga), na empresa com `custo_so_para_quem_ve`.
- **Aceite:** Dado uma compra de 3 peças a 13,57 · Quando quem não tem a permissão de ver preço de compra abre a lista ou o detalhe · Então vê o fornecedor, a situação e a quantidade, e "—" no lugar do valor; o anexo e a impressão somem. Quem paga ao fornecedor ou tem o relatório de compras vê o total, não o custo do item.
- **Gravar:** Lançar e editar compra, pedido, devolução ao fornecedor, entrada pelo XML e estoque inicial não abrem nem gravam para essa pessoa, com o motivo. A mercadoria ela recebe pelo botão "Marcar como recebida", e o preço gravado fica como está.
- **Antes de ligar:** a regra não liga enquanto alguém lançou compra, pedido, devolução ou estoque inicial nos últimos 90 dias sem a permissão, e diz quem é.
- **Contrato:** US-ESTOQUE-014 · US-ESTOQUE-015.
- **Teste:** `tests/Feature/Estoque/CustoEscondidoTest.php` · `tests/js/custo-escondido.test.tsx`.
- **Status: 🧪**

## UC-EST-92 · Editar produto sem ver o custo mantém o custo `[V0]`
- **Fluxo:** Produtos › Editar e Edição em massa, na empresa com `custo_so_para_quem_ve`.
- **Aceite:** Dado um produto com custo 13,57 e venda 27,14 · Quando quem não vê o custo abre o Editar · Então não recebe o custo nem a % de lucro, que o revela, e a tela antiga também abre a nova. Quando muda a venda para 20,355, ou tenta mandar custo zero · Então o custo segue 13,57 e a % de lucro é refeita em 50%. Trocar o imposto refaz o custo com imposto. Salvar sem mexer em preço não muda nenhum preço. Copiar um produto, que levaria o custo, é recusado com o motivo.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoEscondidoTest.php` · `tests/js/custo-escondido.test.tsx`.
- **Status: 🧪**

## UC-EST-93 · O relatório de ajustes conta as peças, não o valor, para quem não vê o custo
- **Fluxo:** Relatórios › Ajuste de estoque, na empresa com `custo_so_para_quem_ve`.
- **Aceite:** Dado um ajuste de 3 peças que soma 40,71 · Quando quem não vê o custo abre o relatório · Então os quatro totais e o total por motivo vêm vazios e a tela mostra "—"; a quantidade de ajustes e de peças continua.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoEscondidoTest.php`.
- **Status: 🧪**

## UC-EST-94 · O custo não sai por outra porta: venda, relatório, extrato, mensagem, auditoria, fabricação, API e Jana
- **Fluxo:** qualquer tela, planilha, impressão ou resposta que traga preço de compra, lucro ou margem.
- **Aceite, em toda empresa:** Dado o número de uma compra ou de um ajuste · Quando ele é aberto pelo endereço da venda, da assistência, da despesa ou do pagamento de venda · Então não abre, e salvar a despesa não muda a compra. Na fabricação, quem não vê o custo monta, abre e lista a ordem sem ele, e a ordem é gravada com o custo certo. A lista clássica de produtos não manda o preço de compra a quem não o vê.
- **Aceite, com `custo_so_para_quem_ve`:** Dado um produto de custo 7.391,37 e uma compra de 22.174,11 · Quando quem não vê o custo abre itens vendidos, compras por produto, relatório de estoque, lucro, extrato e estoque do fornecedor, auditoria e trilha de compras · Então o valor vem vazio ("—"), a quantidade continua, e procurar ou ordenar pela coluna não o revela. Lucro e perda, lucro por cliente e valor do estoque não abrem; a mensagem ao fornecedor não sai; a API, o aplicativo e a Jana respondem igual. Quem tem `view_purchase_price` vê tudo; quem paga ao fornecedor vê o total da compra, não o do ajuste nem o da transferência.
- **Aceite, antes de ligar:** a tela das regras diz quem deixa de ver lucro e valor do estoque.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Estoque/CustoPorOutraPortaTest.php`.
- **Status: 🧪**

## UC-EST-95 · Loja, oficina e nota fiscal seguem a mesma regra sem gravar custo zerado
- **Fluxo:** reposição, remanejamento e divisão da compra entre lojas; ordem da oficina; nota sem venda e simulador de imposto.
- **Aceite:** Dada a empresa com `custo_so_para_quem_ve` · Quando quem não vê o custo usa essas telas · Então a sugestão vem sem o custo e a transferência nasce com o do servidor (3 peças de 10,00 = 30,00); a ordem da oficina não mostra custo nem lucro da peça, e salvar a ficha mantém o custo previsto; a nota sem venda não sugere o custo e recusa item sem valor; o simulador mostra o imposto e não a margem.
- **Contrato:** US-ESTOQUE-014.
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php`, `MinimoEMaximoTest.php`, `DistribuirCompraTest.php`; `Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php`; `Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php`, `PrecoNaReformaTest.php`.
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
- 2026-12-25 · [CC] UC-EST-72 a UC-EST-79: o custo e o lote que passam de um documento para o outro, filial, mês fechado, material com terceiro e prazo do fornecedor (US-ESTOQUE-014).
- 2026-12-25 · [CC] UC-EST-83 a UC-EST-87: custo escondido também na impressão, devolução de venda cancelada, imposto do lote, custo médio na conferência e câmbio (terceira avaliação).
- 2026-12-25 · [CC] UC-EST-80 a UC-EST-82: cancelar a venda na mesma fila, entradas do mesmo pedido e nota que não vale (segunda avaliação).
- 2026-12-25 · [CC] UC-EST-67 a UC-EST-71: dois pedidos no mesmo documento correm um depois do outro, e o comando que conta os casos antigos (US-ESTOQUE-013).
- 2026-12-24 · [CC] UC-EST-66: o lote é travado e relido na hora de casar a saída (US-ESTOQUE-009).
- 2026-12-24 · [CC] UC-EST-63 a UC-EST-65: versão da receita, previsto contra usado, terminar parte e trocar insumo (US-ESTOQUE-010).
- 2026-12-24 · [CC] UC-EST-50 a UC-EST-62: a nota do fornecedor vira compra (US-COM-003) e as regras da US-ESTOQUE-009.
- 2026-12-24 · [CC] UC-EST-41 a UC-EST-49: pedido, transferência, ordem de fabricação e listas, e as cinco regras desligadas por empresa (US-ESTOQUE-007).
