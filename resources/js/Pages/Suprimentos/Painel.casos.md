---
casos: Controles de compra, depósito, planejamento, custo e fabricação · /suprimentos/{grupo}/{assunto}
irmaos: Painel.charter.md (lei) · Painel.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: estes controles mexem em saldo, custo e conta a pagar; a conta errada só aparece no fim do mês.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

# Casos de Uso & Aceite: Controles de suprimentos

> **Fonte:** [US-ESTOQUE-012](../../../../memory/requisitos/Estoque/SPEC.md). **Status:** ✅ passa · 🧪 com teste, sem veredito da lane · ⬜ não verificado · ❌ quebrou.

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

## UC-SUPRI-50 · A tela desenha o que o servidor manda e devolve número puro `[must]`
- **Aceite:** Dado um campo de quantidade, um produto e uma lista fixa · Quando gravo · Então o servidor recebe 21.375 e o número do produto, a pergunta fixa não pode ser editada e a recusa aparece na janela; no celular a linha vira um bloco.
- **Teste:** `tests/js/suprimentos-painel.test.tsx`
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
