---
id: resources-js-pages-loja-vendadividida-index-casos
casos: Vendas divididas · /loja/vendas-divididas
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: a venda feita por duas não pode pagar comissão a uma só, nem em dobro.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Vendas divididas

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-425 a 428 (`tests/Feature/Domain/Loja/VendaDivididaTest.php`). Aqui, o que é da tela.

## UC-VDIVL-01 · As partes fecham 100%
- **Persona:** gerente
- **Aceite:** Dado 200,00 e duas vendedoras · Quando muda uma para 70% · Então a outra vai a 30%, mostra 140,00 + 60,00 e grava
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** divisão que não soma a venda
- **Status: ⬜** (contrato nasce neste PR)
