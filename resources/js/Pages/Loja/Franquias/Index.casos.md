---
id: resources-js-pages-loja-franquias-index-casos
casos: Franquias · /loja/franquias
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Franquias

> A regra de verdade está no servidor: UC-VLOJ-688 a 697 (`tests/Feature/Domain/Loja/FranquiaTest.php`). Aqui, o que é da tela.

## UC-LFRAN-01 · Fechar o mês com a conta aberta
- **Persona:** dona da rede
- **Aceite:** Dado um franqueado com venda no mês · Quando fecha · Então vê base, royalties, fundo e total antes, confirma, e só então manda fechar aquele mês
- **Teste:** `tests/js/loja-franquias.test.tsx`
- **Regressão que defende:** cobrar com um clique sem mostrar o valor
- **Status: ⬜** (contrato nasce neste PR)

## UC-LFRAN-02 · O franqueado só acompanha
- **Persona:** franqueado
- **Aceite:** Dado o franqueado · Quando abre · Então vê a conta e os pedidos dele, sem fechar, desfazer, contratos nem novo franqueado
- **Teste:** `tests/js/loja-franquias.test.tsx`
- **Regressão que defende:** botão da rede aparecendo para o franqueado
- **Status: ⬜** (contrato nasce neste PR)

## UC-LFRAN-03 · Separar o que a loja tem
- **Persona:** estoque da rede
- **Aceite:** Dado 5 aprovadas e 3 na loja · Quando escolhe a loja · Então sugere separar 3 e manda o que ficou na tela
- **Teste:** `tests/js/loja-franquias.test.tsx`
- **Regressão que defende:** separar no papel o que não está na prateleira
- **Status: ⬜** (contrato nasce neste PR)
