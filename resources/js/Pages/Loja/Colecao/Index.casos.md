---
id: resources-js-pages-loja-colecao-index-casos
casos: Coleção nas lojas · /loja/colecao
irmaos: Index.charter.md (lei) · Index.tsx (tela) · memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md (as outras regras de loja)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela soma lojas e decide o que liquidar e o que mudar de loja; número errado vira dinheiro perdido.
owner: wagner
last_run: "2026-12-24"
---

# Casos de Uso & Aceite — Coleção nas lojas

> Pedido do [W] em 2026-12-24 (casos próprios da loja de roupa). Chaves `colecao` e `remanejamento`, desligadas por padrão.
> Testes nas empresas fictícias 98 e 99. A conta à mão está no topo de cada arquivo de teste.

## UC-VLOJ-163 · desempenho por coleção, loja, tamanho e cor
- **Persona:** dona da rede
- **Aceite:** Dado 30 peças recebidas, 4 vendidas já sem a devolvida, uma transferência e descontos no total e no item · Quando abre o relatório · Então vê recebido 30, vendido 4, saldo 26, giro 13,3%, receita 71,00, custo 40,00 e margem 43,7%, e cada loja, tamanho e cor com a sua parte; o saldo bate com a movimentação e a receita com o que foi pago menos o devolvido. Cada um vê as suas lojas, e sem permissão de custo o custo não sai do servidor
- **Teste:** `tests/Feature/Domain/Loja/DesempenhoDaColecaoTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** peça transferida contada duas vezes, desconto ignorado na receita ou loja alheia no total
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-164 · mais vendidas e encalhadas
- **Persona:** dona que decide o que liquidar
- **Aceite:** Dado uma peça com giro de 20% e outra que nunca vendeu, as duas de 60 dias · Quando pede encalhadas com mais de 45 dias e giro abaixo de 40% · Então vêm as duas, com o que sobrou por tamanho; abaixo de 20% vem só a que nunca vendeu; com mais de 60 dias não vem nenhuma
- **Teste:** `tests/Feature/Domain/Loja/DesempenhoDaColecaoTest.php`
- **Regressão que defende:** a peça que nunca vendeu ficar fora da lista
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-165 · da encalhada para a remarcação já filtrada
- **Persona:** gerente com permissão de remarcar
- **Aceite:** Dado as encalhadas na tela · Quando marca algumas e clica em remarcar · Então a remarcação abre só com elas; sem a permissão, o pacote ou a remarcação ligada, o atalho não aparece
- **Teste:** `tests/Feature/Domain/Loja/DesempenhoDaColecaoTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** atalho que leva a uma tela proibida ou à remarcação sem filtro
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-166 · sugestão de remanejamento vira transferência pendente
- **Persona:** gerente da rede
- **Aceite:** Dado M/Preto zerada na loja B, que vendeu 3 em 30 dias, com 8 na A (que vendeu 2) e 5 no centro · Quando abre a sugestão · Então a A manda 3 para a B; gerar grava a transferência como pendente pela rota de sempre, nenhum saldo muda e a sugestão some; ao concluir, a A fica com 5, a B com 3 e a rede com a mesma soma
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** peça saindo sozinha da loja, ou a mesma peça sugerida duas vezes
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-167 · a sugestão respeita período, reserva, loja e empresa
- **Persona:** gerente que só tem duas lojas
- **Aceite:** Dado venda de 40 dias atrás e 4 peças reservadas · Quando olha 30 dias · Então nada é sugerido; em 60 dias a reservada não conta como sobra; quem só tem A e B não vê o centro; a empresa 99 não vê nada
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php`
- **Regressão que defende:** mandar embora a peça já separada para uma cliente
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-168 · recolher a coleção
- **Persona:** gerente no fim da estação
- **Aceite:** Dado a coleção espalhada em três lojas · Quando escolhe a coleção e o destino · Então sai uma transferência pendente por loja com todo o saldo livre; concluídas, tudo está no destino (14 M, 5 P e 6 azuis) e a linha fixa não saiu do lugar
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php` · `tests/js/loja-colecao.test.tsx`
- **Regressão que defende:** recolher peça de outra coleção ou deixar tamanho para trás
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-169 · aba, menu e recusa no lugar certo
- **Persona:** cada papel da rede
- **Aceite:** Dado as chaves `colecao` e `remanejamento` · Quando muda a chave ou a permissão · Então cada aba e cada item de menu aparece só com a sua; sem nenhuma, 404; transferência recusada volta com o motivo e nada é gravado
- **Teste:** `tests/Feature/Domain/Loja/RemanejamentoTest.php`
- **Regressão que defende:** menu que leva a tela proibida ou recusa que parece sucesso
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)
