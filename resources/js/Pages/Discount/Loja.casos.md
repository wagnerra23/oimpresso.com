---
id: resources-js-pages-discount-loja-casos
casos: Leve e pague e cupons · /descontos/loja
irmaos: Loja.charter.md (lei) · Loja.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: é aqui que a loja promete um desconto; o que a tela manda e o que ela recusa não pode mudar num ajuste visual.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Leve e pague e cupons

> A conta, a conferência no servidor e a separação entre empresas ficam em UC-VLOJ-200 a 214
> (`tests/Feature/Domain/Loja/LevePagueTest.php` e `CupomNaVendaTest.php`). Aqui, o que é da tela.

## UC-DLOJ-01 · A lista mostra o resultado e só o que a empresa ligou
- **Persona:** gerente da loja
- **Aceite:** Dado uma campanha e um cupom usados · Quando abre a tela · Então vê período, loja, vendas e desconto dado; com só uma chave ligada, só a parte dela aparece
- **Teste:** `tests/js/discount-loja.test.tsx`
- **Regressão que defende:** campanha sem retorno, que ninguém sabe se valeu
- **Status: ⬜** (contrato nasce neste PR)

## UC-DLOJ-02 · Criar campanha por categoria, com a recusa no campo certo
- **Persona:** gerente da loja
- **Aceite:** Dado "leve 3, pague 3" · Quando salva · Então o motivo aparece embaixo de "Pague" e a gaveta fica aberta com o que foi digitado
- **Teste:** `tests/js/discount-loja.test.tsx`
- **Regressão que defende:** erro genérico que obriga a digitar de novo
- **Status: ⬜** (contrato nasce neste PR)

## UC-DLOJ-03 · Editar e desligar cupom
- **Persona:** gerente da loja
- **Aceite:** Dado um cupom sem limite · Quando edita e salva · Então 0 vai como "sem limite" e "sem mínimo"; desligar pede só um clique
- **Teste:** `tests/js/discount-loja.test.tsx`
- **Regressão que defende:** cupom salvo com limite zero, que nunca vale
- **Status: ⬜** (contrato nasce neste PR)

## UC-DLOJ-04 · Quem só vê sabe por que não mexe
- **Persona:** vendedora com "Ver descontos"
- **Aceite:** Dado sem a permissão de gravar · Quando abre · Então os botões estão desabilitados e o motivo está escrito
- **Teste:** `tests/js/discount-loja.test.tsx`
- **Regressão que defende:** botão que some ou que dá erro ao clicar
- **Status: ⬜** (contrato nasce neste PR)

- 2026-12-25 · [W+C] defeitos do percurso da loja de roupa, casos UC-VLOJ em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`. **UC-VLOJ-724**: "usado 1 de 5 vezes".
