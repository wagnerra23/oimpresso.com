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
