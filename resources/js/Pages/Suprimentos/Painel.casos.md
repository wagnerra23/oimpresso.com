---
casos: Controles de compra, depósito, planejamento, custo e fabricação · /suprimentos/{grupo}/{assunto}
irmaos: Painel.charter.md (lei) · Painel.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: estes controles mexem em saldo, custo e conta a pagar; a conta errada só aparece no fim do mês.
owner: wagner
last_run: "2026-12-29"
last_run_ci: "trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

# Casos de Uso & Aceite: Controles de suprimentos

> **Fonte:** [US-ESTOQUE-012, 030 a 032 e 040 a 042](../../../../memory/requisitos/Estoque/SPEC.md). **Status:** ✅ passa · 🧪 com teste, sem veredito da lane · ⬜ não verificado · ❌ quebrou.

## UC-SUPRI-01 · Requisição só vira pedido depois que outra pessoa aprova `[must]`
- **Aceite:** requisição só vira pedido depois que outra pessoa aprova.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-02 · Contrato: o pedido desconta, não passa do preço nem do combinado, e encerrar para de valer `[must]`
- **Aceite:** contrato: o pedido desconta, não passa do preço nem do combinado, e encerrar para de valer.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-03 · Orçamento: o centro sai da categoria, o pedido que estoura é recusado, e sem bloqueio só avisa `[must]`
- **Aceite:** orçamento: o centro sai da categoria, o pedido que estoura é recusado, e sem bloqueio só avisa.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-04 · Alçada por centro e filial, substituto só nas datas, e o pedido da cotação também espera aprovação `[must]`
- **Aceite:** alçada por centro e filial, substituto só nas datas, e o pedido da cotação também espera aprovação. Com `compra_dentro_da_alcada` ligada, a compra acima do limite de quem lança só entra de pedido aprovado e até o valor dele, somando o que já entrou; quem aprova aquele valor lança direto.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-05 · Frete que chega depois entra no custo do lote e do cadastro, sem mudar a conta da compra; desfazer volta `[V0]` `[must]`
- **Aceite:** frete que chega depois entra no custo do lote e do cadastro, sem mudar a conta da compra; desfazer volta.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-06 · A doca não recebe duas entregas na mesma hora, e a balança acusa o peso que falta `[should]`
- **Aceite:** a doca não recebe duas entregas na mesma hora, e a balança acusa o peso que falta.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-07 · A trilha guarda quem fez o quê, e acusa linha mudada ou apagada no banco `[should]`
- **Aceite:** a trilha guarda quem fez o quê, e acusa linha mudada ou apagada no banco.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-08 · Desligado não existe, sem permissão é recusado, e dado de outra empresa ou filial não entra `[T0]` `[must]`
- **Aceite:** desligado não existe, sem permissão é recusado, e dado de outra empresa ou filial não entra.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-09 · O fornecedor responde pelo link, sem login, e só vê o que é dele `[should]`
- **Aceite:** o fornecedor responde pelo link, sem login, e só vê o que é dele.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php`
- **Status: 🧪**

## UC-SUPRI-10 · Guarda onde a regra sugere, respeita o que cabe, move, e o saldo da filial não muda `[should]`
- **Aceite:** guarda onde a regra sugere, respeita o que cabe, move, e o saldo da filial não muda.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-11 · O que está bloqueado ou em inspeção não sai na venda; a perda sai, e a venda do livre esvazia o endereço `[must]`
- **Aceite:** o que está bloqueado ou em inspeção não sai na venda; a perda sai, e a venda do livre esvazia o endereço.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-12 · A transferência de mercadoria em inspeção é recusada pela tela de transferências `[must]`
- **Aceite:** a transferência de mercadoria em inspeção é recusada pela tela de transferências.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-13 · Separa várias vendas numa lista, recusa peça de fora, e só embala a venda completa `[should]`
- **Aceite:** separa várias vendas numa lista, recusa peça de fora, e só embala a venda completa.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-14 · Contagem cíclica: a curva A vence antes, abre a lista do dia e mede o acerto `[should]`
- **Aceite:** contagem cíclica: a curva A vence antes, abre a lista do dia e mede o acerto.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-15 · A filial pede, só quem é da outra atende, em partes, e a transferência nasce pendente `[should]`
- **Aceite:** a filial pede, só quem é da outra atende, em partes, e a transferência nasce pendente.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-16 · Receber menos: a perda sai do destino e o que ficou volta à origem, com os lotes fechando `[V0]` `[must]`
- **Aceite:** receber menos: a perda sai do destino e o que ficou volta à origem, com os lotes fechando.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-17 · A compra da matriz é dividida com o custo dela, não passa do que chegou e atende o pedido aberto `[should]`
- **Aceite:** a compra da matriz é dividida com o custo dela, não passa do que chegou e atende o pedido aberto.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-18 · Número de série liga compra, venda e garantia, sem repetir nem passar da quantidade `[should]`
- **Aceite:** número de série liga compra, venda e garantia, sem repetir nem passar da quantidade.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-19 · Material de terceiro fica fora do nosso saldo e não devolve mais do que chegou `[should]`
- **Aceite:** material de terceiro fica fora do nosso saldo e não devolve mais do que chegou.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-20 · O plano desce a receita até o último insumo, desconta o que já vem e não pede duas vezes `[must]`
- **Aceite:** o plano desce a receita até o último insumo, desconta o que já vem e não pede duas vezes; receita em círculo não trava a conta, e a filial de outra empresa é recusada.
- **Teste:** `tests/Feature/Estoque/ControlesDePlanejamentoTest.php`
- **Status: 🧪**

## UC-SUPRI-21 · O limite da filial vale no lugar do alerta do cadastro, só nela `[should]`
- **Aceite:** o limite da filial vale no lugar do alerta do cadastro, só nela.
- **Teste:** `tests/Feature/Estoque/ControlesDePlanejamentoTest.php`
- **Status: 🧪**

## UC-SUPRI-22 · A previsão usa a conta que menos errou e mostra o acerto medido, não prometido `[should]`
- **Aceite:** a previsão usa a conta que menos errou e mostra o acerto medido, não prometido; pede para 30 dias mais o prazo do fornecedor, e produto novo fica sem previsão.
- **Teste:** `tests/Feature/Estoque/ControlesDePlanejamentoTest.php`
- **Status: 🧪**

## UC-SUPRI-23 · A filial que sobra cede sem ficar abaixo do que ela precisa, e o saldo só muda ao concluir `[should]`
- **Aceite:** a filial que sobra cede sem ficar abaixo do que ela precisa, e o saldo só muda ao concluir.
- **Teste:** `tests/Feature/Estoque/ControlesDePlanejamentoTest.php`
- **Status: 🧪**

## UC-SUPRI-24 · O cumprimento conta cada produto até 100% e só as semanas terminadas; semana que passou não muda `[should]`
- **Aceite:** o cumprimento conta cada produto até 100% e só as semanas terminadas; semana que passou não muda.
- **Teste:** `tests/Feature/Estoque/ControlesDePlanejamentoTest.php`
- **Status: 🧪**

## UC-SUPRI-30 · O custo por filial pesa só o que resta em cada uma `[should]`
- **Aceite:** o custo por filial pesa só o que resta em cada uma.
- **Teste:** `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php`
- **Status: 🧪**

## UC-SUPRI-31 · Cada entrada é comparada com o custo padrão que valia no dia dela `[should]`
- **Aceite:** cada entrada é comparada com o custo padrão que valia no dia dela.
- **Teste:** `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php`
- **Status: 🧪**

## UC-SUPRI-32 · O estoque do fim do mês é comparado com o contador, e a diferença pede explicação `[should]`
- **Aceite:** o estoque do fim do mês é comparado com o contador, e a diferença pede explicação.
- **Teste:** `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php`
- **Status: 🧪**

## UC-SUPRI-33 · O serviço feito fora entra no custo, e a ordem só termina quando tudo volta `[V0]` `[must]`
- **Aceite:** o serviço feito fora entra no custo, e a ordem só termina quando tudo volta.
- **Teste:** `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php`
- **Status: 🧪**

## UC-SUPRI-34 · O imposto que a empresa recupera fica fora do custo e continua no valor a pagar `[V0]` `[must]`
- **Aceite:** o imposto que a empresa recupera fica fora do custo e continua no valor a pagar.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`
- **Status: 🧪**

## UC-SUPRI-35 · A sobra entra com valor, o principal fica mais barato no mesmo valor, e a soma não muda `[V0]` `[must]`
- **Aceite:** a sobra entra com valor, o principal fica mais barato no mesmo valor, e a soma não muda.
- **Teste:** `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php`
- **Status: 🧪**

## UC-SUPRI-36 · Produto com ficha não entra no estoque sem inspeção aprovada, por nenhum dos caminhos `[must]`
- **Aceite:** produto com ficha não entra no estoque sem inspeção aprovada, por nenhum dos caminhos.
- **Teste:** `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php`
- **Status: 🧪**

## UC-SUPRI-37 · Desmontar tira o pronto e devolve o insumo sem criar valor `[V0]` `[must]`
- **Aceite:** desmontar tira o pronto e devolve o insumo sem criar valor.
- **Teste:** `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php`
- **Status: 🧪**

## UC-SUPRI-38 · O aproveitamento da máquina sai do apontado, sem contar a hora duas vezes `[should]`
- **Aceite:** o aproveitamento da máquina sai do apontado, sem contar a hora duas vezes.
- **Teste:** `tests/Feature/Estoque/ControlesDeCustoEFabricacaoTest.php`
- **Status: 🧪**

## UC-SUPRI-40 · A entrada não apaga a venda que outra pessoa gravou no meio `[must]`
- **Aceite:** a entrada não apaga a venda que outra pessoa gravou no meio; dois lançamentos juntos não saem com o mesmo número.
- **Teste:** `tests/Feature/Estoque/LancamentosSimultaneosTest.php`
- **Status: 🧪**

## UC-SUPRI-41 · O PDF do pedido sai para quem pode vê-lo, e não para outra empresa `[should]`
- **Aceite:** o PDF do pedido sai para quem pode vê-lo, e não para outra empresa.
- **Teste:** `tests/Feature/Estoque/CotacaoEConferenciaTest.php`
- **Status: 🧪**

## UC-SUPRI-42 · Cinco vezes mais produtos não aumenta o número de consultas de tela nenhuma `[should]`
- **Aceite:** cinco vezes mais produtos não aumenta o número de consultas de tela nenhuma.
- **Teste:** `tests/Feature/Estoque/ControlesEmEscalaTest.php`
- **Status: 🧪**

## UC-SUPRI-43 · Cada parcela da nota vira uma conta a pagar com o vencimento dela, e o pagamento abate na ordem `[V0]` `[must]`
- **Aceite:** cada parcela da nota vira uma conta a pagar com o vencimento dela, e o pagamento abate na ordem.
- **Teste:** `tests/Feature/Estoque/CompraPelaNotaTest.php`
- **Status: 🧪**

## UC-SUPRI-44 · A assistente diz o que está acabando, só a quem vê compras e só das filiais dela `[should]`
- **Aceite:** a assistente diz o que está acabando, só a quem vê compras e só das filiais dela.
- **Teste:** `tests/Feature/Estoque/ControlesDePlanejamentoTest.php`
- **Status: 🧪**

## UC-SUPRI-55 · Contrato, orçamento e divisão conferem um pedido de cada vez `[must]`
- **Aceite:** Dado um contrato, um orçamento ou uma compra a dividir com saldo para um só · Quando duas pessoas usam ao mesmo tempo · Então a segunda espera, lê o que sobrou e é recusada.
- **Teste:** `tests/Feature/Estoque/DuasPessoasNoMesmoDocumentoTest.php`
- **Status: 🧪**

## UC-SUPRI-56 · Trocar fornecedor, produto ou preço com o mesmo total pede aprovação de novo `[must]`
- **Aceite:** Dado um pedido de 500 aprovado · Quando troco o fornecedor, o produto, ou 50 a 10,00 por 25 a 20,00 · Então ele volta a esperar aprovação e a trilha guarda o que era e o que ficou; mudar só a observação não. Apagar no banco a última linha da trilha é acusado.
- **Teste:** `tests/Feature/Estoque/ControlesDeCompraTest.php`
- **Status: 🧪**

## UC-SUPRI-70 · O plano, a previsão e a cessão entre filiais separam a mercadoria bloqueada da que só espera `[V0]` `[must]`
- **Aceite:** Dado saldo 10, mínimo 8 e 4 num endereço bloqueado · Quando a empresa liga os endereços · Então o plano conta 6 livres e pede 2, o saldo mostrado continua 10 e o motivo diz quanto não pode sair. Se as 4 só esperam (inspeção, conferência ou volta do terceiro), continuam nossas: o plano conta 10 e não pede nada, mas a filial cede só sobre 6. A filial com 100, que guarda 70, cede 10 em vez de 30 se 20 não podem sair. A reserva desconta além das bloqueadas (10 − 4 − 3 = 3), a peça em inspeção e sem conferência conta uma vez, e o desconto para no saldo. O bloqueio de uma empresa não muda a outra. Com as regras desligadas, tudo é como antes.
- **Teste:** `tests/Feature/Estoque/ControlesDePlanejamentoTest.php`
- **Status: 🧪**

## UC-SUPRI-71 · A perda sai primeiro do que está bloqueado `[V0]` `[must]`
- **Aceite:** Dado saldo 10, 4 em endereço bloqueado, mínimo 8 e a regra de endereços ligada · Quando lanço um ajuste das 4 (ou descarto o lote vencido, ou aprovo a contagem que achou 6) · Então o endereço bloqueado fica em 0, o saldo em 6, e o plano segue pedindo 2, não 6; a mensagem diz quanto saiu do bloqueado. Perder 1 deixa 3 bloqueadas; perder 6 leva as 4 e mais 2 das livres. Excluir o ajuste devolve ao mesmo endereço, uma vez só. O endereço de outra empresa não muda e, com a regra desligada, nada muda.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php`
- **Status: 🧪**

## UC-SUPRI-180 · A peça bipada fica na OS, sai vendida na venda dela e volta para a OS se a venda é cancelada `[must]`
- **Aceite:** Dado 10 baterias com número · Quando bipo B1 na OS · Então sobram 9 livres, a venda da OS leva B1 e o saldo vai de 10 a 9; cancelar a venda devolve o saldo uma vez e B1 continua na OS.
- **Teste:** `tests/Feature/Estoque/SerieNaOrdemTest.php`
- **Status: 🧪**

## UC-SUPRI-181 · A mesma peça não entra em duas OS nem em outra venda `[must]`
- **Aceite:** Dado B1 na OS · Quando bipo B1 em outra OS, vendo B1 no balcão ou bipo mais números do que a OS usa · Então é recusado; tirar da OS, tirar a peça da OS ou excluir a OS solta B1.
- **Teste:** `tests/Feature/Estoque/SerieNaOrdemTest.php`
- **Status: 🧪**

## UC-SUPRI-182 · Número na OS desligado não muda nada, e só quem edita OS usa `[must]`
- **Aceite:** Dado a regra desligada · Então a tela não existe e a venda da OS não leva número; peça ou OS de outra empresa, OS de outro técnico e quem não edita OS são recusados na rota.
- **Teste:** `tests/Feature/Estoque/SerieNaOrdemTest.php`
- **Status: 🧪**

## UC-SUPRI-183 · O aparelho desmontado sai e as peças entram pelo mesmo valor, depois que outra pessoa aprova `[V0]` `[must]`
- **Aceite:** Dado um aparelho de 300 · Quando peço tela 180, placa 80 e a bateria com o resto · Então nada muda até outra pessoa aprovar; aí a bateria entra por 40 e o estoque segue valendo 300; desfazer volta uma vez só.
- **Teste:** `tests/Feature/Estoque/AparelhoDesmontadoTest.php`
- **Status: 🧪**

## UC-SUPRI-184 · A soma das peças não passa do custo do aparelho, e o centavo que não divide não some `[V0]` `[must]`
- **Aceite:** Dado um aparelho de 300 · Quando informo 301 · Então é recusado; informando 270, os 30 restantes ficam como jogados fora; 100 em três partes dá 33,34, 33,33 e 33,33.
- **Teste:** `tests/Feature/Estoque/AparelhoDesmontadoTest.php`
- **Status: 🧪**

## UC-SUPRI-185 · Aparelho de cliente nunca é doador, e peça que já saiu impede desfazer `[must]`
- **Aceite:** Dado o número do aparelho de uma OS aberta, um aparelho sem saldo ou de outra empresa · Quando peço para desmontar · Então é recusado; com uma peça já usada, desfazer é recusado; o ajuste não se exclui na lista de ajustes.
- **Teste:** `tests/Feature/Estoque/AparelhoDesmontadoTest.php`
- **Status: 🧪**

## UC-SUPRI-186 · O que o técnico não aplicou nem devolveu aparece em falta e vira perda com motivo `[V0]` `[must]`
- **Aceite:** Dado 5 peças entregues · Quando ele aplica 3 e devolve 1 · Então falta explicar 1, de 200; a perda pede motivo e tira a peça do saldo e do lote; desfazer devolve.
- **Teste:** `tests/Feature/Estoque/PecaComTecnicoTest.php`
- **Status: 🧪**

## UC-SUPRI-187 · A peça aplicada numa OS sai uma vez só, pela venda da OS `[must]`
- **Aceite:** Dado uma OS com 2 peças · Quando o técnico aplica 2 nela · Então o saldo não muda até a venda da OS, que tira 2; aplicar mais do que a OS usa é recusado.
- **Teste:** `tests/Feature/Estoque/PecaComTecnicoTest.php`
- **Status: 🧪**

## UC-SUPRI-188 · Mostra o técnico atrasado, e só quem pode mexe `[must]`
- **Aceite:** Dado um prazo vencido · Então a entrega aparece como atrasada; desligado a tela não existe; outra empresa, outra filial e quem não tem permissão são recusados na rota.
- **Teste:** `tests/Feature/Estoque/PecaComTecnicoTest.php`
- **Status: 🧪**

## UC-SUPRI-50 · A tela desenha o que o servidor manda e devolve número puro `[must]`
- **Aceite:** Dado um campo de quantidade, um produto e uma lista fixa · Quando gravo · Então o servidor recebe 21.375 e o número do produto, a pergunta fixa não pode ser editada e a recusa aparece na janela; no celular a linha vira um bloco.
- **Teste:** `tests/js/suprimentos-painel.test.tsx`
- **Status: 🧪**

## UC-SUPRI-80 · O local marcado "não vende" não vira pedido de compra `[must]`
- **Aceite:** Dado 8 na loja e 1 com defeito no depósito, mínimo 10 · Quando a rotina das 6h30 e o plano calculam · Então pedem 2 para a loja e 0 para o depósito (antes 9); a peça segue no saldo e no valor. Com a regra desligada nada muda.
- **Teste:** `tests/Feature/Estoque/LocalQueNaoVendeTest.php`
- **Status: 🧪**

## UC-SUPRI-81 · Do local marcado "não vende" nada se vende, e a recusa é do servidor `[must]`
- **Aceite:** Dado o depósito marcado · Quando lanço venda, orçamento, transformo orçamento em venda ou troco a venda da loja para ele · Então é recusado com o motivo e o estoque não mexe; da loja vende como sempre.
- **Teste:** `tests/Feature/Estoque/LocalQueNaoVendeTest.php`
- **Status: 🧪**

## UC-SUPRI-82 · A venda que já existia no local marcado continua viva `[must]`
- **Aceite:** Dado uma venda de 3 peças feita antes da marca · Quando salvo igual, diminuo ou cancelo · Então aceita e o estoque volta uma vez só; levar mais peças é recusado.
- **Teste:** `tests/Feature/Estoque/LocalQueNaoVendeTest.php`
- **Status: 🧪**

## UC-SUPRI-83 · A peça com defeito não é sobra para a loja nem saldo do canal `[must]`
- **Aceite:** Dado uma loja precisando e uma peça no depósito marcado · Quando peço sugestões de transferência ou o saldo da loja virtual · Então a peça não aparece; transferência para o depósito e ajuste nele seguem livres.
- **Teste:** `tests/Feature/Estoque/LocalQueNaoVendeTest.php`
- **Status: 🧪**

## UC-SUPRI-84 · Só quem cuida dos locais marca, uma vez, e sempre sobra um local que vende `[must]`
- **Aceite:** Dado a regra ligada · Quando marco sem permissão, um local de outra empresa ou o último que vende · Então é recusado no servidor; marcar duas vezes deixa um registro só.
- **Teste:** `tests/Feature/Estoque/LocalQueNaoVendeTest.php`
- **Status: 🧪**

## UC-SUPRI-100 · Falta a peça: a venda oferece a similar com saldo e não troca sozinha `[V0]` `[must]`
- **Aceite:** Dado A sem saldo e B similar com 6 · Quando a venda pede A · Então mostra B com saldo e preço, e nada muda até a pessoa escolher · E vender 2 de B a 90 deixa 4 e rende 70 (180 − 110) · E o par não se repete, não se estende a uma terceira peça e guarda quem cadastrou.
- **Teste:** `tests/Feature/Estoque/BalcaoDePecasTest.php` · `tests/js/balcao-de-pecas.test.tsx`
- **Status: 🧪**

## UC-SUPRI-101 · Peça pelo carro: marca, modelo, motor e ano `[V0]` `[must]`
- **Aceite:** Dado 40 pastilhas e 3 que servem · Quando procuro pelo carro · Então vêm as 3 · E carro sem peça cadastrada mostra um aviso, e carro cadastrado sem peça para aquele ano e motor mostra outro · E sem o modelo a tela pede o modelo.
- **Teste:** `tests/Feature/Estoque/BalcaoDePecasTest.php` · `tests/js/balcao-de-pecas.test.tsx`
- **Status: 🧪**

## UC-SUPRI-102 · O catálogo por veículo liga por empresa, sem desligar quem já usa `[V0]` `[must]`
- **Aceite:** Dado a chave do servidor desligada · Quando ligo a regra de uma empresa · Então só ela passa a ter · E com a chave do servidor ligada a OS segue como antes e a venda não ganha botão.
- **Teste:** `tests/Feature/Estoque/BalcaoDePecasTest.php`
- **Status: 🧪**

## UC-SUPRI-103 · Casco: a venda é 400, o cliente paga 500 e os 100 voltam uma vez só `[V0]` `[must]`
- **Aceite:** Dado casco de 100 numa peça de 400 · Quando vendo · Então o total da venda é 400 e entram 100 avulsos, fora do faturamento · E devolver duas vezes devolve uma, e pagamentos e extrato fecham em zero.
- **Teste:** `tests/Feature/Estoque/BalcaoDePecasTest.php` · `tests/js/balcao-de-pecas.test.tsx`
- **Status: 🧪**

## UC-SUPRI-104 · Casco em partes fecha no centavo; quebrado ou fora do prazo não devolve `[V0]` `[must]`
- **Aceite:** Dado 3 cascos de 33,33 · Quando voltam em duas vezes · Então saem 99,99 · E o casco recusado ou vencido não tira dinheiro · E quem já trouxe a velha na hora não paga.
- **Teste:** `tests/Feature/Estoque/BalcaoDePecasTest.php`
- **Status: 🧪**

## UC-SUPRI-105 · A tela e o servidor mostram o mesmo casco, e cancelar a venda devolve uma vez `[V0]` `[must]`
- **Aceite:** Dado um casco que mudou no cadastro · Quando gravo com o valor antigo · Então a venda não grava e diz os dois valores · E orçamento não cobra · E cancelar devolve só o que ainda estava com a loja, uma vez.
- **Teste:** `tests/Feature/Estoque/BalcaoDePecasTest.php`
- **Status: 🧪**

## UC-SUPRI-106 · Venda perdida: 8 pedidos × 35 = 280; compra 6, vende 6 e recupera 210 `[V0]` `[must]`
- **Aceite:** Dado 8 clientes que pediram e não havia · Então o painel mostra 280 de margem perdida e a sugestão de compra pede a peça mesmo sem mínimo no cadastro · E o mesmo cliente perguntando três vezes conta uma · E depois de pedida, não sugere de novo.
- **Teste:** `tests/Feature/Estoque/BalcaoDePecasTest.php` · `tests/js/balcao-de-pecas.test.tsx`
- **Status: 🧪**

## UC-SUPRI-107 · Balcão desligado não muda nada, e a rota recusa quem não pode `[V0]` `[must]`
- **Aceite:** Dado as regras desligadas · Então os endereços não existem, a venda não recebe nada e o casco cadastrado não é cobrado · E ligadas, a vizinha não alcança loja, peça nem casco, quem não vende é recusado e o balconista não devolve dinheiro.
- **Teste:** `tests/Feature/Estoque/BalcaoDePecasTest.php`
- **Status: 🧪**

## UC-SUPRI-120 · A ordem guarda o insumo, a outra só enxerga o que sobrou, e a falta chega ao comprador `[V0]` `[must]`
- **Aceite:** Dado saldo de 100, a ordem A com 70 e a B com 50, regra `reservar_insumo_da_ordem` ligada · Quando abro as duas · Então a B enxerga 30, faltam 20, a necessidade de compra pede 20, e a B não finaliza com mais de 30.
- **Teste:** `tests/Feature/Estoque/ReservaDoInsumoDaOrdemTest.php`
- **Status: 🧪**

## UC-SUPRI-121 · Finalizar consome a reserva uma vez, e excluir solta `[V0]` `[must]`
- **Aceite:** Dado uma ordem com 70 guardados · Quando finalizo, ou repito o pedido · Então o saldo cai 70 uma vez e a reserva vira consumida; excluir devolve ao livre sem mexer no saldo.
- **Teste:** `tests/Feature/Estoque/ReservaDoInsumoDaOrdemTest.php`
- **Status: 🧪**

## UC-SUPRI-122 · Criar, editar e finalizar pela tela acertam a reserva `[must]`
- **Aceite:** Dado uma ordem com 70 guardados e outra com 30 · Quando salvo sem mudar · Então nada duplica; aumentando para 80, os 10 a mais vão para o fim da fila; a ordem que nasce finalizada e a venda com reserva respeitam a mesma fila.
- **Teste:** `tests/Feature/Estoque/ReservaDoInsumoDaOrdemTest.php`
- **Status: 🧪**

## UC-SUPRI-123 · Desligada, a ordem não guarda nada; desligar solta tudo `[must]`
- **Aceite:** Dado a regra desligada · Quando abro ordens · Então nenhuma reserva nasce e a segunda gasta como sempre; outra empresa não solta nem reserva, e sem a permissão o endereço não existe.
- **Teste:** `tests/Feature/Estoque/ReservaDoInsumoDaOrdemTest.php`
- **Status: 🧪**

## UC-SUPRI-124 · O retalho entra com medida e com a corrida da chapa, e a próxima ordem recebe a sugestão `[V0]` `[must]`
- **Aceite:** Dado uma chapa de 84,78 kg a 8,00 da corrida C-4471 · Quando guardo um retalho de 1 × 1 m com 23,55 kg · Então ele entra com a mesma corrida, a ordem fica em 489,84 (678,24 − 188,40), e a próxima ordem do mesmo material diz que há retalho.
- **Teste:** `tests/Feature/Estoque/RetalhoComMedidaTest.php`
- **Status: 🧪**

## UC-SUPRI-125 · Corrida que a ordem não usou é recusada, e retalho sem corrida é marcado `[must]`
- **Aceite:** Dado uma ordem com duas corridas ou dois materiais · Quando não digo qual · Então é recusado; sem corrida no lote, o retalho fica marcado como não servindo para certificado; com a regra desligada, a sobra guarda só o que guardava.
- **Teste:** `tests/Feature/Estoque/RetalhoComMedidaTest.php`
- **Status: 🧪**

## UC-SUPRI-126 · O que está no terceiro aparece com peças e material, e a ordem espera a volta `[must]`
- **Aceite:** Dado 100 peças com 2.000,00 de material na zincagem, regra `perda_no_terceiro` ligada · Quando abro Feito fora ou Nosso, com terceiros · Então vejo as 100 e o material, e a ordem não finaliza nem é excluída.
- **Teste:** `tests/Feature/Estoque/PerdaNoTerceiroTest.php`
- **Status: 🧪**

## UC-SUPRI-127 · A peça perdida sai da ordem e o custo se divide pelas que voltaram `[V0]` `[must]`
- **Aceite:** Dado 100 peças, 485,00 de serviço e 3 perdidas · Quando registro a volta · Então a ordem fica com 97 a 25,62 (2.485 ÷ 97), e não 24,85; se a peça aparece, volta para a ordem; perder todas é recusado.
- **Teste:** `tests/Feature/Estoque/PerdaNoTerceiroTest.php`
- **Status: 🧪**

## UC-SUPRI-128 · A perda é cobrada uma vez, em contas a receber, sem mexer no custo `[V0]` `[must]`
- **Aceite:** Dado 3 peças perdidas, com 60,00 de material · Quando cobro duas vezes · Então há um título só; cancelar cancela o título; sem permissão de criar conta a receber a ação não existe; desligada, a perda só fica anotada.
- **Teste:** `tests/Feature/Estoque/PerdaNoTerceiroTest.php`
- **Status: 🧪**

## UC-SUPRI-140 · O papel comprado em kg entra em folhas e fecha com o valor pago `[V0]` `[must]`
- **Aceite:** Dado 950,4 kg de papel 150 g/m² em 66 × 96 a 8,00 o kg · Quando salvo a compra marcando "Comprei em kg" · Então entram 10.000 folhas a 0,76032; gastas 4.300, a ordem leva 3.269,38 e ficam 4.333,82 em 5.700 folhas, que somam os 7.603,20.
- **Teste:** `tests/Feature/Estoque/PapelEmKgTest.php` · `tests/js/purchase-papel-em-kg.test.tsx`
- **Status: 🧪**

## UC-SUPRI-141 · A nota do fornecedor em kg também entra em folhas `[V0]` `[must]`
- **Aceite:** Dado a nota com 950,4 KG por 7.603,20 e o papel cadastrado · Quando ligo o item sem digitar fator · Então a linha sai com 10.000 folhas a 0,76032; com fator digitado, vale o fator; desligada, entra como veio.
- **Teste:** `tests/Feature/Estoque/PapelEmKgTest.php`
- **Status: 🧪**

## UC-SUPRI-142 · A balança confere a gramatura, e kg nunca é gravado como folha `[V0]` `[must]`
- **Aceite:** Dado o papel cadastrado com 150 g · Quando 100 folhas pesam 11,404 kg · Então aparece 19,99% mais pesado, e corrigir para 180 g confere; compra em kg sem cadastro ou com a regra desligada é recusada; papel de outra empresa e quem não muda produto são recusados na rota.
- **Teste:** `tests/Feature/Estoque/PapelEmKgTest.php`
- **Status: 🧪**

## UC-SUPRI-143 · Acerto e tiragem têm previsto e usado, e a diferença vai para o custo da ordem `[V0]` `[must]`
- **Aceite:** Dado 2.500 folhas, 200 de acerto e 3% de tiragem · Quando aponto 290 e 110 · Então o previsto é 2.775, o usado 2.900, e os 125 a mais custam 95,04 na ordem; apontar de novo não soma; finalizar baixa 2.900 uma vez.
- **Teste:** `tests/Feature/Estoque/AcertoETiragemTest.php`
- **Status: 🧪**

## UC-SUPRI-144 · Mudar a tiragem refaz a rodagem e não o acerto `[V0]` `[must]`
- **Aceite:** Dado a ordem de 10.000 com 200 de acerto · Quando passo para 12.000 · Então o consumo vai a 3.290 (3.000 + 200 + 90), e não a 3.330; terminar parte reparte as perdas sem mudar a soma; tirar volta à quantidade sem perda, uma vez só.
- **Teste:** `tests/Feature/Estoque/AcertoETiragemTest.php`
- **Status: 🧪**

## UC-SUPRI-145 · Acerto e tiragem: desligada nada muda, e só a própria empresa mexe `[V0]` `[must]`
- **Aceite:** Dado a regra desligada · Quando edito a ordem · Então o consumo é o digitado e o painel não existe; ordem ou registro de outra empresa e quem não acessa a fabricação são recusados na rota.
- **Teste:** `tests/Feature/Estoque/AcertoETiragemTest.php`
- **Status: 🧪**

## UC-SUPRI-146 · Falta papel reservado e o equivalente é oferecido, sem trocar sozinho `[V0]` `[must]`
- **Aceite:** Dado 8.000 folhas, a ordem A com 5.000 e a B com 4.000 · Quando abro Trocar por equivalente · Então a B aparece com falta de 1.000 e o outro papel com 6.000 livres, e nada mudou nas ordens.
- **Teste:** `tests/Feature/Estoque/InsumoEquivalenteTest.php`
- **Status: 🧪**

## UC-SUPRI-147 · A pessoa escolhe, a reserva passa para o equivalente, e desfazer volta uma vez `[V0]` `[must]`
- **Aceite:** Dado a falta acima · Quando escolho o equivalente e digo quem aceitou · Então a reserva sai de um papel e entra no outro, com o custo dele na ordem; repetir é recusado; trocar só a falta usa os dois; desfazer volta uma vez e só em rascunho.
- **Teste:** `tests/Feature/Estoque/InsumoEquivalenteTest.php`
- **Status: 🧪**

## UC-SUPRI-148 · A troca respeita o que está livre e leva a perda junto `[V0]` `[must]`
- **Aceite:** Dado 5.000 do equivalente já guardados para outra ordem · Quando peço 4.000 · Então é recusado, e só a falta de 1.000 passa; a perda de acerto e de tiragem segue o papel escolhido.
- **Teste:** `tests/Feature/Estoque/InsumoEquivalenteTest.php`
- **Status: 🧪**

## UC-SUPRI-149 · Equivalente: desligada, sem a reserva ou de outra empresa, não há troca `[V0]` `[must]`
- **Aceite:** Dado a regra desligada ou sem a reserva ligada · Quando abro o endereço · Então ele não existe; par repetido, produto sem ligação, ordem de outra empresa e quem não tem permissão são recusados na rota.
- **Teste:** `tests/Feature/Estoque/InsumoEquivalenteTest.php`
- **Status: 🧪**

## UC-SUPRI-160 · A validade do preparo sai do prazo do produto, contada da hora do preparo `[must]`
- **Aceite:** Dado o prazo de 5 dias no cadastro do molho · Quando a ordem das 14:30 é finalizada sem validade digitada · Então o lote vence 5 dias depois, às 14:30, e o lote vazio recebe o número da ordem. A data digitada vale sobre a calculada, produto sem prazo fica sem data e, com a regra desligada, nada muda.
- **Teste:** `tests/Feature/Estoque/ValidadeDoPreparoTest.php`
- **Status: 🧪**

## UC-SUPRI-161 · Reabrir a ordem tira a validade calculada, uma vez só `[must]`
- **Aceite:** Dado um preparo com a data calculada · Quando a ordem é reaberta e finalizada de novo com outro prazo · Então a data é refeita pelo prazo novo e a hora nova; a data digitada fica.
- **Teste:** `tests/Feature/Estoque/ValidadeDoPreparoTest.php`
- **Status: 🧪**

## UC-SUPRI-162 · A etiqueta do preparo leva nome, lote, preparo, validade e quem fez `[must]`
- **Aceite:** Dado uma ordem finalizada · Quando clico em Etiqueta · Então a tela de etiquetas abre com os cinco dados, lidos do servidor também na impressão. Sem validade não imprime e diz o que fazer; ordem de outra empresa, de outra filial ou sem a permissão é recusada na rota.
- **Teste:** `tests/Feature/Estoque/ValidadeDoPreparoTest.php` · `tests/js/etiqueta-do-preparo.test.tsx`
- **Status: 🧪**

## UC-SUPRI-163 · O consumo real contra o da receita fecha com as contagens `[must]`
- **Aceite:** Dado 20 contados, 30 comprados, 8 no fim, 36 pela ficha e 2 de perda · Quando abro o relatório · Então saíram 42 e faltam 4, no valor de 4 vezes o custo; com 5 de entrada, 3 usados e 1 devolvido, falta 1. O ajuste que a contagem gerou não conta como perda.
- **Teste:** `tests/Feature/Estoque/ConsumoDaReceitaTest.php`
- **Status: 🧪**

## UC-SUPRI-164 · Sem ficha, sem contagem ou com data trocada, avisa e não acusa falta `[must]`
- **Aceite:** Dado um prato vendido sem ficha, uma contagem só ou um lançamento com data de antes da contagem · Quando abro o relatório · Então a falta fica vazia e a situação diz o que conferir. "Não leva insumo" tira a taxa ou o serviço da cobrança, uma vez só, e dá para voltar.
- **Teste:** `tests/Feature/Estoque/ConsumoDaReceitaTest.php`
- **Status: 🧪**

## UC-SUPRI-165 · O insumo do adicional entra no consumo da ficha `[must]`
- **Aceite:** Dado um adicional que baixa o insumo · Quando ele é vendido · Então o insumo soma no "Vendido pela ficha"; o adicional que ainda não baixa nada aparece como sem ficha.
- **Teste:** `tests/Feature/Estoque/ConsumoDaReceitaTest.php`
- **Status: 🧪**

## UC-SUPRI-166 · O período escolhido manda, e só vê quem pode `[must]`
- **Aceite:** Dado o relatório ligado · Quando escolho as datas · Então a lista e a planilha usam o período. Desligado, de outra empresa, de outra filial ou sem permissão, a rota recusa; sem ver preço de compra, o valor não aparece.
- **Teste:** `tests/Feature/Estoque/ConsumoDaReceitaTest.php` · `tests/js/suprimentos-periodo.test.tsx`
- **Status: 🧪**

## UC-SUPRI-220 · Fechar o mês nasce desligado, pede permissão própria e vale só para a empresa `[must]`
- **Aceite:** Dado a regra `fechar_o_mes` · Quando desligada · Então a tela não existe e nada é recusado; ligada, só abre com `estoque.fechar_mes` ou `estoque.reabrir_mes`, quem só fecha não reabre, quem só vê uma filial não fecha, e o mês da outra empresa não muda.
- **Teste:** `tests/Feature/Estoque/FecharOMesTest.php`
- **Status: 🧪**

## UC-SUPRI-221 · Antes de fechar, a tela mostra o que falta `[must]`
- **Aceite:** Dado compra por receber, venda em rascunho e contagem aberta no mês · Quando mando fechar · Então vejo a lista, só fecho com pendência se confirmar o que vi, e a lista fica guardada com o fechamento.
- **Teste:** `tests/Feature/Estoque/FecharOMesTest.php`
- **Status: 🧪**

## UC-SUPRI-222 · A diferença para o contador aparece antes de fechar `[V0]` `[must]`
- **Aceite:** Dado estoque de 50.000 e contador com 48.500 · Quando abro Fechar o mês · Então a tela mostra 1.500 e pede a explicação; explicada, deixa de ser pendência.
- **Teste:** `tests/Feature/Estoque/FecharOMesTest.php`
- **Status: 🧪**

## UC-SUPRI-223 · No mês fechado nada do estoque muda; pagar e devolver com a data de hoje entram `[V0]` `[must]`
- **Aceite:** Dado o mês passado fechado · Quando lanço ajuste ou compra no dia 25, mudo o valor da compra ou cancelo a venda · Então é recusado com o motivo e o saldo não muda; ajuste de hoje, pagamento da compra e devolução de hoje entram.
- **Teste:** `tests/Feature/Estoque/FecharOMesTest.php`
- **Status: 🧪**

## UC-SUPRI-224 · Só fecha mês que terminou, e uma vez só `[must]`
- **Aceite:** Dado o mês corrente ou futuro · Quando mando fechar · Então é recusado; fechar de novo um mês já fechado não grava outra linha.
- **Teste:** `tests/Feature/Estoque/FecharOMesTest.php`
- **Status: 🧪**

## UC-SUPRI-225 · Reabrir pede motivo e fica no histórico, que só cresce `[must]`
- **Aceite:** Dado o mês fechado · Quando reabro com motivo · Então o mês e os seguintes abrem, os anteriores seguem fechados, e fica quem, quando e por quê; o banco recusa mudar ou apagar a linha.
- **Teste:** `tests/Feature/Estoque/FecharOMesTest.php`
- **Status: 🧪**

## UC-SUPRI-226 · A data da plataforma continua valendo `[must]`
- **Aceite:** Dado o mês fechado também pela plataforma · Quando a empresa tenta reabrir · Então é recusado; vale sempre a maior das duas datas.
- **Teste:** `tests/Feature/Estoque/FecharOMesTest.php`
- **Status: 🧪**

## UC-SUPRI-240 · Pedido faturado em partes fecha a conta, e cancelar a nota devolve ao pedido uma vez só `[V0]` `[must]`
- **Aceite:** Dado um pedido de 100 e saldo de 60 · Quando saem 60, chegam 50 e saem 40 · Então faltam 40, depois 0, e sobram 10; cancelar a segunda nota põe o saldo em 50 e volta 40 ao pedido, uma vez só.
- **Teste:** `tests/Feature/Estoque/PedidoFaturadoEmPartesTest.php`
- **Status: 🧪**

## UC-SUPRI-241 · Excluir a nota ou mudar a quantidade dela acerta o pedido `[must]`
- **Aceite:** Dada uma nota de 60 de um pedido de 100 · Quando mudo para 45 · Então faltam 55; quando excluo, faltam 100.
- **Teste:** `tests/Feature/Estoque/PedidoFaturadoEmPartesTest.php`
- **Status: 🧪**

## UC-SUPRI-242 · Copiar a nota não mexe no pedido `[must]`
- **Aceite:** Dada a nota de 60 · Quando copio e excluo a cópia · Então seguem faltando 40.
- **Teste:** `tests/Feature/Estoque/PedidoFaturadoEmPartesTest.php`
- **Status: 🧪**

## UC-SUPRI-243 · Pedido cancelado não reabre, pedido com kit conclui, e o pedido de outra empresa não é tocado `[must]`
- **Aceite:** Dado um pedido cancelado, um com kit e um de outra empresa · Quando uma nota muda · Então o cancelado segue cancelado, o de kit conclui e a venda com o pedido alheio é recusada.
- **Teste:** `tests/Feature/Estoque/PedidoFaturadoEmPartesTest.php`
- **Status: 🧪**

## UC-SUPRI-244 · Produto de caixa fechada recusa a quantidade quebrada e diz as duas que fecham `[V0]` `[must]`
- **Aceite:** Dada a caixa de 12 e saldo 120 · Quando peço 30, em orçamento, pedido ou venda · Então é recusado, com 24 ou 36; com 36 o saldo vai a 84, que são 7 caixas.
- **Teste:** `tests/Feature/Estoque/CaixaFechadaTest.php`
- **Status: 🧪**

## UC-SUPRI-245 · Regra de caixa desligada, ou produto sem caixa, vende como sempre `[must]`
- **Aceite:** Dada a regra desligada · Quando vendo 30 · Então a venda grava e a tela da regra não existe.
- **Teste:** `tests/Feature/Estoque/CaixaFechadaTest.php`
- **Status: 🧪**

## UC-SUPRI-246 · Venda antiga quebrada salva como estava, e o orçamento quebrado não vira venda `[must]`
- **Aceite:** Dada uma venda de 30 feita antes da regra · Quando salvo sem mudar · Então grava; mudar para 31 é recusado, e o orçamento de 30 não vira venda.
- **Teste:** `tests/Feature/Estoque/CaixaFechadaTest.php`
- **Status: 🧪**

## UC-SUPRI-247 · A gerente libera a venda quebrada para um cliente, uma vez só `[must]`
- **Aceite:** Dada a liberação de 30 para um cliente, no dia · Quando ele compra · Então vale uma vez; outro cliente, outra quantidade, quem não pode excluir venda e outra empresa são recusados.
- **Teste:** `tests/Feature/Estoque/CaixaFechadaTest.php`
- **Status: 🧪**

## UC-SUPRI-248 · A venda usa só o lote com a validade que o cliente aceita `[V0]` `[must]`
- **Aceite:** Dado o mínimo de 60 dias, lote A de 60 (20 dias) e B de 100 (120 dias) · Quando peço 80 · Então saem 80 do B, ficam 20 no B e 60 no A, e o A segue livre para outro cliente.
- **Teste:** `tests/Feature/Estoque/PrazoDoClienteTest.php`
- **Status: 🧪**

## UC-SUPRI-249 · Regra de prazo desligada mantém a escolha de lote de sempre `[must]`
- **Aceite:** Dada a regra desligada e "vence primeiro" ligada · Quando peço 80 · Então saem 60 do A e 20 do B.
- **Teste:** `tests/Feature/Estoque/PrazoDoClienteTest.php`
- **Status: 🧪**

## UC-SUPRI-250 · Sem lote aceito que baste, a venda diz quanto falta e não troca calada `[must]`
- **Aceite:** Dados 100 aceitos e 60 curtos · Quando peço 120 · Então é recusada, dizendo que faltam 20 e que há 60 com validade menor, mesmo na empresa que vende sem saldo.
- **Teste:** `tests/Feature/Estoque/PrazoDoClienteTest.php`
- **Status: 🧪**

## UC-SUPRI-251 · O prazo do produto vale no lugar do geral; repetido, sem permissão e de outra empresa não grava `[must]`
- **Aceite:** Dado um prazo geral e um do produto · Quando vendo · Então vale o do produto; produto sem validade vende normal.
- **Teste:** `tests/Feature/Estoque/PrazoDoClienteTest.php`
- **Status: 🧪**

## UC-SUPRI-252 · Três esperam o tamanho, chegam cinco: três guardadas e duas livres `[V0]` `[must]`
- **Aceite:** Dadas três pessoas na fila do M de 120,00 · Quando chegam 5 e guardo as três · Então o saldo é 2, e as três compras somam 360,00 de venda recuperada. Nenhuma mensagem sai.
- **Teste:** `tests/Feature/Estoque/EsperaDoTamanhoTest.php`
- **Status: 🧪**

## UC-SUPRI-253 · A peça vai na ordem da fila, e passa para a próxima quando o prazo vence `[must]`
- **Aceite:** Dada uma peça para duas pessoas · Quando a primeira não vem até o prazo · Então a peça volta uma vez só e aparece para a segunda.
- **Teste:** `tests/Feature/Estoque/EsperaDoTamanhoTest.php`
- **Status: 🧪**

## UC-SUPRI-254 · Sem a reserva da loja, "Avisei" segura a vez por alguns dias `[should]`
- **Aceite:** Dada a reserva desligada · Quando marco "Avisei" e passam 4 dias · Então a vez passa para a próxima; a peça nunca saiu do saldo.
- **Teste:** `tests/Feature/Estoque/EsperaDoTamanhoTest.php`
- **Status: 🧪**

## UC-SUPRI-255 · Fila da espera: repetido, de outra empresa, de outra loja e sem permissão não grava `[must]`
- **Aceite:** Dado um cliente já na fila · Quando anoto de novo, uso dado de outra empresa ou mexo em outra loja · Então é recusado; com a regra desligada a tela não existe.
- **Teste:** `tests/Feature/Estoque/EsperaDoTamanhoTest.php`
- **Status: 🧪**

## UC-SUPRI-256 · Escolher o cliente pelo nome e abrir a conversa pronta `[must]`
- **Aceite:** Dado um campo de cliente e uma peça que chegou · Quando procuro pelo nome e gravo · Então vai só o número do cliente; a conversa é um link com o texto, e quem envia é a pessoa.
- **Teste:** `tests/js/suprimentos-painel.test.tsx`
- **Status: 🧪**

## UC-SUPRI-257 · Pedidos a entregar mostra o que já saiu, o que falta e o que está livre `[must]`
- **Aceite:** Dado um pedido de 100 e saldo de 60 · Quando abro a lista · Então vejo falta 100 e livre 60; o reservado para outro pedido não conta como livre.
- **Teste:** `tests/Feature/Estoque/PedidosAEntregarTest.php`
- **Status: 🧪**

## UC-SUPRI-258 · Faturar agora abre a Nova venda com o preço, o desconto e o imposto do pedido `[V0]` `[must]`
- **Aceite:** Dado o pedido de 1.800,00, com 60 livres de 100 · Quando faturo 60 e depois 40 · Então as notas são de 1.080,00 e 720,00 e o pedido conclui, mesmo com o preço de hoje diferente.
- **Teste:** `tests/Feature/Estoque/PedidosAEntregarTest.php`
- **Status: 🧪**

## UC-SUPRI-259 · A venda não leva mais do que falta no pedido `[V0]` `[must]`
- **Aceite:** Dado a regra `pedido_a_entregar` ligada e um pedido de 100 com 60 entregues · Quando outra nota leva 50 · Então é recusada, dizendo que só faltam 40, e nada muda; editar a primeira para 101 também. Desligada, entregar a mais continua entrando.
- **Teste:** `tests/Feature/Estoque/PedidoFaturadoEmPartesTest.php`
- **Status: 🧪**

## UC-SUPRI-260 · Pedidos a entregar respeita a regra, a permissão, a loja e a empresa `[T0]` `[must]`
- **Aceite:** Dada a regra desligada, um pedido de outra pessoa, loja ou empresa, ou quem não vende · Quando abro a lista ou a Nova venda · Então nada do pedido aparece.
- **Teste:** `tests/Feature/Estoque/PedidosAEntregarTest.php`
- **Status: 🧪**

## UC-SUPRI-261 · Na Nova venda, o desconto do pedido acompanha a quantidade `[V0]` `[must]`
- **Aceite:** Dado o pedido aberto na venda · Quando mudo a quantidade · Então o desconto em reais é repartido e a última parte fecha no centavo; o que a pessoa digita vale.
- **Teste:** `tests/js/sells-pedido-a-entregar.test.tsx`
- **Status: 🧪**

## UC-SUPRI-263 · O painel responde em português e avisa o que parece engano `[should]`
- **Aceite:** Dado dois envios iguais ao mesmo tempo · Então o segundo mostra que o lançamento já foi enviado, e não um aviso em branco · E o mínimo aparece como 0,0001, a quantidade como 1 e uma transferência no singular · E registrar mais números de série livres do que há em estoque grava, com aviso.
- **Teste:** `tests/Feature/Estoque/ControlesDeDepositoTest.php` · `tests/js/suprimentos-painel.test.tsx`
- **Status: 🧪**
