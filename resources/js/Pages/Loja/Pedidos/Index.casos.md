---
id: resources-js-pages-loja-pedidos-index-casos
casos: Reservas e pedidos · /loja/pedidos
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Reservas e pedidos

> A regra de verdade está no servidor: UC-VLOJ-350 a 357 (`tests/Feature/Domain/Loja/ReservasEPedidosTest.php`). Aqui, o que é da tela.

## UC-LPED-01 · A conta do pedido
- **Persona:** vendedora
- **Aceite:** Dado peças, frete e sinal · Quando digita · Então vê total e quanto falta, em centavos certos, e o aviso se o sinal passa
- **Teste:** `tests/js/loja-reservas-e-pedidos.test.tsx`
- **Regressão que defende:** total errado por arredondamento
- **Status: ⬜** (contrato nasce neste PR)

## UC-LPED-02 · A mesma peça duas vezes
- **Persona:** vendedora no leitor
- **Aceite:** Dado uma peça já na lista · Quando lê de novo · Então soma na mesma linha e avisa se passa do estoque
- **Teste:** `tests/js/loja-reservas-e-pedidos.test.tsx`
- **Regressão que defende:** linha repetida que o servidor recusa
- **Status: ⬜** (contrato nasce neste PR)

## UC-LPED-03 · O próximo passo
- **Persona:** vendedora
- **Aceite:** Dado uma reserva aberta · Quando conclui ou cancela · Então recebe só o que falta, e sem escolha o sinal fica de crédito
- **Teste:** `tests/js/loja-reservas-e-pedidos.test.tsx`
- **Regressão que defende:** cobrar o total de novo; devolver dinheiro sem querer
- **Status: ⬜** (contrato nasce neste PR)


## UC-LPED-04 · O pedido do link é da vendedora
- **Persona:** vendedora
- **Aceite:** Dado a mensagem do catálogo com o código do link · Quando cola e acha as peças · Então a vendedora já vem escolhida e o pedido é gravado com ela; e a gerente cria, copia, troca e desliga o link de cada uma
- **Teste:** `tests/js/loja-ultimos-casos.test.tsx`
- **Regressão que defende:** venda da vendedora sem comissão (servidor: UC-VLOJ-560 e 561)
- **Status: ⬜** (contrato nasce neste PR)
