---
casos: Consultas de estoque · /estoque/consultas
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: compra, inventário e recall são decididos por estes números; se um não bate com o extrato, a empresa compra errado ou deixa de avisar um cliente.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "trio nasce neste PR; veredito pendente da lane PHP / Pest (Estoque · MySQL)"
---

# Casos de Uso & Aceite: Consultas de estoque

> **Fonte:** [US-ESTOQUE-011](../../../../../memory/requisitos/Estoque/SPEC.md). **Status:** ✅ passa · 🧪 com teste, sem veredito da lane · ⬜ não verificado · ❌ quebrou.

## UC-CEST-01 · Saldo numa data, com o custo da época `[V0]` `[must]`
- **Aceite:** Dado 10 comprados a 8 há 60 dias e 5 a 12 há 10 dias, com venda, ajuste e transferência depois · Quando peço 30 dias atrás · Então vejo 10 no valor de 80; hoje vejo o saldo do cadastro. A soma dos movimentos bate com o extrato do produto, que é outra consulta. A planilha leva a lista toda, sem executar fórmula.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor) · `tests/js/estoque-consultas.test.tsx` (tela)
- **Status: 🧪**

## UC-CEST-02 · O que acabou, vai faltar, está parado e está sobrando `[must]`
- **Aceite:** Dado saldo 10, 8 a chegar e 25 prometidos · Então previsto é -7 e a situação é vai faltar. Pedido de venda aberto conta como prometido, e o previsto é o mesmo do plano de compra, e os dois descontam a mercadoria em endereço bloqueado quando a empresa liga essa regra (UC-CEST-09). Sem saída há 90 dias ou mais é parado; o que chegou agora não é. Saldo para mais de 180 dias está sobrando. Os números do alto somam a lista inteira e filtram ao clicar.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor) · `tests/js/estoque-consultas.test.tsx` (tela)
- **Status: 🧪**

## UC-CEST-03 · Rastrear o lote nos dois sentidos `[must]`
- **Aceite:** Dado um lote de insumo usado numa ordem, com o produto transferido e vendido em outra filial · Quando rastreio o lote do insumo · Então aparecem o fornecedor, a ordem, o cliente e o que sobrou em cada filial; pelo lote do produto pronto, aparece o lote do insumo.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor) · `tests/js/estoque-consultas.test.tsx` (tela)
- **Status: 🧪**

## UC-CEST-04 · Conferir antes da contagem `[should]`
- **Aceite:** Dado saldo negativo, saldo diferente do extrato ou custo que pulou 5 vezes entre as duas últimas entradas · Então cada um aparece com o motivo; produto certo não aparece.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor) · `tests/js/estoque-consultas.test.tsx` (tela)
- **Status: 🧪**

## UC-CEST-05 · Nota do fornecedor `[should]`
- **Aceite:** Dado 2 pedidos, um 4 dias atrasado, 4 de 20 devolvidas e preço 5% maior · Então prazo 50%, devolvido 20% e nota 5,9. Pedido ainda no prazo não conta; sem pedido com data prometida não há nota.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor) · `tests/js/estoque-consultas.test.tsx` (tela)
- **Status: 🧪**

## UC-CEST-06 · Quem pode ver `[must]`
- **Aceite:** Sem a regra a tela não existe; sem `stock_report.view` é recusada; filial que não é do usuário não abre nem aparece; sem `view_purchase_price` o servidor não manda custo nem valor.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor) · `tests/js/estoque-consultas.test.tsx` (tela)
- **Status: 🧪**

## UC-CEST-07 · O valor é o dos lotes que restam `[should]`
- **Aceite:** Dado 100 comprados a 10 e 1 a 30 · Quando peço o saldo de hoje · Então o valor é 1.030, e não 101 vezes o último custo.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor)
- **Status: 🧪**

## UC-CEST-08 · Devolução de cliente não muda a data passada `[V0]` `[must]`
- **Aceite:** Dado 10 peças valendo 300,00 em 31/12 · Quando o cliente devolve 5 em janeiro · Então 31/12 segue com 10 peças e 300,00, e a data da devolução em diante mostra 15.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor)
- **Status: 🧪**

## UC-CEST-09 · O previsto desconta o bloqueado e a linha avisa `[V0]` `[must]`
- **Aceite:** Dado saldo 10, 8 em endereço bloqueado e 5 reservadas · Quando a empresa liga os endereços · Então o previsto é -3, a situação é vai faltar, a linha diz "8 em endereço bloqueado" e o plano de compra dá o mesmo -3; o saldo mostrado segue 10. Com a regra desligada o previsto é 5, e endereço de outra empresa não conta.
- **Teste:** `tests/Feature/Estoque/ConsultasDeEstoqueTest.php` (servidor) · `tests/js/estoque-consultas.test.tsx` (tela)
- **Status: 🧪**
