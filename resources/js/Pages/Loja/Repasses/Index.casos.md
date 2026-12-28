---
id: resources-js-pages-loja-repasses-index-casos
casos: Repasse do marketplace · /loja/repasses
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Repasse do marketplace

> A regra de verdade está no servidor: UC-VLOJ-562 a 565 (`tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php`). Aqui, o que é da tela.

## UC-LREPA-01 · Importar o extrato
- **Persona:** dona da loja
- **Aceite:** Dado o arquivo com a coluna de comissão sem nome conhecido · Quando escolhe o arquivo · Então vê as colunas já sugeridas, aponta a que falta e importa com elas
- **Teste:** `tests/js/loja-ultimos-casos.test.tsx`
- **Regressão que defende:** extrato lido com a coluna errada
- **Status: ⬜** (contrato nasce neste PR)

## UC-LREPA-02 · A frase de cada situação
- **Persona:** dona da loja
- **Aceite:** Dado pedido com comissão de 21,00 quando o combinado dá 18,00 · Quando abre a tela · Então lê quanto foi cobrado a mais; não pago e devolvido também têm a sua frase
- **Teste:** `tests/js/loja-ultimos-casos.test.tsx`
- **Regressão que defende:** número solto que ninguém entende
- **Status: ⬜** (contrato nasce neste PR)
