---
id: resources-js-pages-loja-consignado-index-casos
casos: Consignado do fornecedor · /loja/consignados
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: Ter a mercadoria na loja sem dever por ela: paga só o que vendeu e devolve o resto.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Consignado do fornecedor

> Valor, estoque e separação entre empresas ficam em `tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php`, UC-VLOJ-325 a 329. Aqui, o que é da tela.

## UC-CONSIG-01 · Acertar e devolver
- **Persona:** dona da loja
- **Aceite:** Dado 3 vendidas, 1 que saiu sem venda e 6 na loja · Quando acerta ou devolve · Então a tela propõe só as 3, avisa da outra e pede confirmação
- **Teste:** `tests/js/loja-compras.test.tsx`
- **Regressão que defende:** pagar pelo que não vendeu
- **Status: ⬜** (contrato nasce neste PR)
