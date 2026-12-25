---
id: resources-js-pages-loja-recebimento-index-casos
casos: Receber transferência · /loja/receber-transferencias
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: peça que sai de uma loja e não chega na outra tem de aparecer em algum lugar.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Receber transferência

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-400 a 403 (`tests/Feature/Domain/Loja/ReceberConferindoTest.php`). Aqui, o que é da tela.

## UC-RECEL-01 · Só recebe depois de contar tudo
- **Persona:** vendedora
- **Aceite:** Dado 4 P enviadas · Quando digita 3 · Então avisa que falta 1 e o botão libera; vazio ou 5 não libera
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** receber sem contar
- **Status: ⬜** (contrato nasce neste PR)
