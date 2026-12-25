---
id: resources-js-pages-loja-salao-index-casos
casos: Repor o salão · /loja/salao
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: a venda se perde com a peça a dez passos, no depósito.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Repor o salão

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-445 a 447 (`tests/Feature/Domain/Loja/ReposicaoDoSalaoTest.php`). Aqui, o que é da tela.

## UC-SALAL-01 · Levar e contar
- **Persona:** vendedora
- **Aceite:** Dado 2 a repor · Quando toca em "Levei 2" · Então grava 2 na loja da tela; contar guarda o ideal só quando muda do padrão
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** gravar na loja errada
- **Status: ⬜** (contrato nasce neste PR)
