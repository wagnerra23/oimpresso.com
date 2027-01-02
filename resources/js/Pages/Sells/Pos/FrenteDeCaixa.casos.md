---
id: resources-js-pages-sells-pos-frente-de-caixa-casos
casos: Frente de caixa · /pos/create
irmaos: FrenteDeCaixa.charter.md (lei) · FrenteDeCaixa.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2027-01-02"
last_run_ci: "nasce neste PR; veredito pendente da lane domain-pest e do Vitest do ci.yml"
related_us: [US-SELL-090]
---

# Casos de Uso & Aceite — Frente de caixa

> UC-VLOJ-825 a 831 são do servidor (empresa 98 contra a 99). UC-FRENTE-01 a 08 são da tela.

## UC-VLOJ-825 · Ligada, Nova venda abre na frente de caixa
- **Persona:** dona da loja
- **Aceite:** Dado a chave ligada · Quando abre Nova venda · Então vem a frente de caixa; com `completa=1`, a venda completa. Desligada, tudo como antes e as rotas respondem 404. A empresa vizinha não muda; quem não vende recebe 403
- **Teste:** `tests/Feature/Domain/Loja/FrenteDeCaixaTest.php`
- **Regressão que defende:** ligar a tela de uma empresa e mudar o balcão de outra
- **Status: ⬜** (contrato nasce neste PR)

## UC-VLOJ-826 · Os produtos vêm com cor, tamanho, preço e saldo da loja
- **Persona:** operadora de caixa
- **Aceite:** Dado a camiseta de 80,00 em três peças · Quando busca ou bipa · Então cada peça traz cor, tamanho, preço e saldo; com 25% de promoção, 60,00 com o cheio de 80,00 ao lado. Produto, loja ou cliente de outra empresa não aparece
- **Teste:** `tests/Feature/Domain/Loja/FrenteDeCaixaTest.php`
- **Regressão que defende:** preço sem a promoção, e produto de uma empresa na tela de outra
- **Status: ⬜** (contrato nasce neste PR)

## UC-VLOJ-827 · O preço é o do cliente
- **Persona:** operadora de caixa
- **Aceite:** Dado a calça de 150,00 · Quando o cliente tem tabela própria de 120,00, grupo com tabela de 130,00 ou grupo com 10% a menos · Então a tela mostra 120,00, 130,00 e 135,00, e a venda grava por esse valor. Usar a tabela de outro cliente é recusado
- **Teste:** `tests/Feature/Domain/Loja/FrenteDeCaixaTest.php`
- **Regressão que defende:** cliente com tabela combinada pagar o preço de etiqueta, ou a venda dele ser recusada pelo limite de desconto
- **Status: ⬜** (contrato nasce neste PR)

## UC-VLOJ-828 · A venda grava uma vez e mostra o número
- **Persona:** operadora de caixa
- **Aceite:** Dado 2 camisetas a 72,00, 1 calça a 150,00 e 4,00 de desconto · Quando recebe 200,00 em dinheiro e 90,00 no cartão · Então grava 290,00, baixa 2 e 1 do estoque e volta com o número. CPF inválido não grava. Enviar de novo a mesma venda não grava outra
- **Teste:** `tests/Feature/Domain/Loja/FrenteDeCaixaTest.php`
- **Regressão que defende:** venda em dobro quando a rede cai depois de gravar
- **Status: ⬜** (contrato nasce neste PR)

## UC-VLOJ-829 · Suspender e retomar
- **Persona:** operadora de caixa
- **Aceite:** Dado um carrinho · Quando suspende · Então estoque, caixa e vendas não mudam; quem é da loja retoma uma vez só, com as mesmas peças. Outra loja, outra empresa e quem não vende são recusados. Com suspensa esperando, a chave não desliga
- **Teste:** `tests/Feature/Domain/Loja/FrenteDeCaixaTest.php`
- **Regressão que defende:** dois caixas cobrando o mesmo carrinho
- **Status: ⬜** (contrato nasce neste PR)

## UC-VLOJ-830 · Na troca, a peça vira crédito e paga a nova
- **Persona:** operadora de caixa
- **Aceite:** Dado a venda de 290,00 · Quando devolve a calça · Então ela volta ao estoque e o cliente ganha 147,96 (150,00 × 290 ÷ 294); a camiseta de 80,00 sai desse crédito e sobram 67,96
- **Teste:** `tests/Feature/Domain/Loja/FrenteDeCaixaTest.php`
- **Regressão que defende:** devolver o preço de etiqueta de uma peça vendida com desconto
- **Status: ⬜** (contrato nasce neste PR)

## UC-VLOJ-831 · Vendas recentes e caixa do dia
- **Persona:** operadora de caixa
- **Aceite:** Dado a venda de 290,00 com 200,00 em dinheiro · Quando abre o caixa · Então espera 200,00 na gaveta e mostra 290,00 vendidos; quem é de outra loja ou empresa não vê a venda
- **Teste:** `tests/Feature/Domain/Loja/FrenteDeCaixaTest.php`
- **Regressão que defende:** cartão contado como dinheiro na gaveta
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRENTE-01 · As linhas somam o total
- **Persona:** operadora de caixa
- **Aceite:** Dado 2 × 49,90, 159,90 com 10% e 29,90, com 3,61 de desconto · Então 99,80 + 143,91 + 29,90 = 273,61 e o total é 270,00; em 400 carrinhos sorteados, a conta feita por fora dá o mesmo
- **Teste:** `tests/js/sells-frente-de-caixa.test.tsx`
- **Regressão que defende:** um centavo de diferença entre as linhas e o total, inclusive no meio centavo
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRENTE-02 · O troco sai só do dinheiro
- **Persona:** operadora de caixa
- **Aceite:** Dado 120,00 a receber · Quando divide 100,00 em dinheiro e 50,00 no cartão · Então o troco é 30,00 e grava 70,00 + 50,00; cartão acima do total não passa
- **Teste:** `tests/js/sells-frente-de-caixa.test.tsx`
- **Regressão que defende:** caixa com dinheiro a mais do que a venda
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRENTE-03 · Bipar soma, e o estoque segura
- **Persona:** operadora de caixa
- **Aceite:** Dado o boné com 2 no estoque · Quando bipa três vezes · Então ficam 2 no carrinho e a tela avisa; código que não existe também avisa
- **Teste:** `tests/js/sells-frente-de-caixa.test.tsx`
- **Regressão que defende:** vender a peça que não está na loja
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRENTE-04 · Cor e tamanho num toque
- **Persona:** operadora de caixa
- **Aceite:** Dado a camiseta com grade · Quando toca nela · Então escolhe cor e tamanho juntos, com a peça sem saldo travada e o que já está no carrinho descontado
- **Teste:** `tests/js/sells-frente-de-caixa.test.tsx`
- **Regressão que defende:** pôr no carrinho o tamanho errado
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRENTE-05 · Dinheiro, troco e próxima venda
- **Persona:** operadora de caixa
- **Aceite:** Dado 119,80 a receber · Quando digita 150,00 e confirma duas vezes · Então grava uma venda só, mostra 30,20 de troco, e a próxima tecla começa outra venda
- **Teste:** `tests/js/sells-frente-de-caixa.test.tsx`
- **Regressão que defende:** clique duplo gravar duas vendas
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRENTE-06 · Recusa não perde o carrinho
- **Persona:** operadora de caixa
- **Aceite:** Dado a venda recusada · Então o carrinho volta com o motivo na peça; recarregar a página traz as peças com o preço de agora, e a venda já gravada não volta
- **Teste:** `tests/js/sells-frente-de-caixa.test.tsx`
- **Regressão que defende:** remontar a venda inteira com o cliente esperando, ou cobrar de novo a que já entrou
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRENTE-07 · O cliente troca os preços
- **Persona:** operadora de caixa
- **Aceite:** Dado o boné de 59,90 · Quando escolhe o cliente com 10% a menos · Então vai a 53,91; sem rede nada muda; cliente com 40,00 de crédito paga 19,90
- **Teste:** `tests/js/sells-frente-de-caixa.test.tsx`
- **Regressão que defende:** carrinho com o preço de um cliente e o nome de outro
- **Status: ⬜** (contrato nasce neste PR)

## UC-FRENTE-08 · Troca sem repetir às cegas
- **Persona:** operadora de caixa
- **Aceite:** Dado a venda a trocar · Quando confirma · Então grava como vale e o crédito entra na venda nova; se a resposta não chega, a tela manda conferir nas vendas recentes em vez de deixar repetir
- **Teste:** `tests/js/sells-frente-de-caixa.test.tsx`
- **Regressão que defende:** a mesma peça devolvida duas vezes
- **Status: ⬜** (contrato nasce neste PR)
