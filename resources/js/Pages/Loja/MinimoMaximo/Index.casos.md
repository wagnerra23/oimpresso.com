---
id: resources-js-pages-loja-minimomaximo-index-casos
casos: Mínimo e máximo por loja · /loja/minimo-maximo
irmaos: Index.charter.md (lei) · Index.tsx (tela) · memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md (as outras regras de loja)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela diz o que comprar e o que mandar de uma loja para a outra; repor a mais prende dinheiro, a menos perde venda.
owner: wagner
last_run: "2026-12-24"
---

# Casos de Uso & Aceite — Mínimo e máximo por loja

> Pedido do [W] em 2026-12-24 (casos próprios da loja de roupa). Chave `minimo_maximo`, desligada por padrão.
> Testes nas empresas fictícias 98 e 99. A conta à mão está no topo de cada arquivo de teste.

## UC-VLOJ-175 · mínimo e máximo por loja e tamanho
- **Persona:** gerente da rede
- **Aceite:** Dado a grade de um produto por loja · Quando preenche mínimo e máximo · Então só o que mudou é gravado, vazio nos dois apaga a regra daquela loja, e máximo menor que o mínimo, loja alheia ou peça de outra empresa recusam o pedido inteiro
- **Teste:** `tests/Feature/Domain/Loja/MinimoEMaximoTest.php` · `tests/js/loja-minimo-maximo.test.tsx`
- **Regressão que defende:** regra gravada pela metade ou em loja que não é da pessoa
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-176 · repor até o máximo
- **Persona:** gerente da rede
- **Aceite:** Dado a B com 2 M (2/6), a A com 5 M (1/4) e 1 P (2/5) e o centro com 3 M · Quando pede da loja com sobra · Então 3 M vêm do centro, 1 M da A e 4 P são para comprar; do centro, 3 M e comprar 1 M e 4 P; só comprar, 4 M e 4 P. Com 3 M na B não repõe
- **Teste:** `tests/Feature/Domain/Loja/MinimoEMaximoTest.php`
- **Regressão que defende:** repor acima do máximo ou esvaziar quem manda
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-177 · a reposição vira transferência pendente e requisição
- **Persona:** gerente e compradora
- **Aceite:** Dado a sugestão · Quando gera as transferências e a requisição · Então nada muda de lugar e nada é sugerido de novo; concluídas, a B fica com 6, a A com 4 e a rede com as mesmas 10
- **Teste:** `tests/Feature/Domain/Loja/MinimoEMaximoTest.php` · `tests/js/loja-minimo-maximo.test.tsx`
- **Regressão que defende:** pedir duas vezes o que já está a caminho
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)

## UC-VLOJ-178 · mínimo e máximo só com a chave e na loja da pessoa
- **Persona:** gerente de uma loja só
- **Aceite:** Dado quem só tem a B · Quando abre a tela · Então vê e grava só a B; sem permissão, 403; sem a chave, 404; a empresa 99 não vê nada
- **Teste:** `tests/Feature/Domain/Loja/MinimoEMaximoTest.php`
- **Regressão que defende:** ver ou mexer no estoque de loja alheia
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane domain-pest)
