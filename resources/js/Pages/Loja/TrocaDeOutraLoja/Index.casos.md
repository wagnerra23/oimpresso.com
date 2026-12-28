---
id: resources-js-pages-loja-trocadeoutraloja-index-casos
casos: Troca de outra loja · /loja/troca-de-outra-loja
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: a cliente não precisa voltar à loja em que comprou.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): quem tem mais de uma loja escolhe a que recebe antes de abrir a devolução (UC-VLOJ-753). -->

# Casos de Uso & Aceite — Troca de outra loja

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-405 a 407 (`tests/Feature/Domain/Loja/TrocaDeOutraLojaTest.php`). Aqui, o que é da tela.

## UC-TROUL-01 · Achar e abrir a troca
- **Persona:** vendedora
- **Aceite:** Dado o número do cupom · Quando procura · Então vê a venda e a loja, e "Receber a troca" abre a devolução dela; número errado mostra o motivo
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** abrir a devolução da venda errada
- **Status: ⬜** (contrato nasce neste PR)
