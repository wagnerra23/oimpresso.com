---
id: resources-js-pages-loja-recebimento-index-casos
casos: Receber transferência · /loja/receber-transferencias
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: peça que sai de uma loja e não chega na outra tem de aparecer em algum lugar.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): só a largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome. Nenhum UC muda (UC-VLOJ-759). -->

# Casos de Uso & Aceite — Receber transferência

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-400 a 403 (`tests/Feature/Domain/Loja/ReceberConferindoTest.php`). Aqui, o que é da tela.

## UC-RECEL-01 · Só recebe depois de contar tudo
- **Persona:** vendedora
- **Aceite:** Dado 4 P enviadas · Quando digita 3 · Então avisa que falta 1 e o botão libera; vazio ou 5 não libera
- **Teste:** `tests/js/loja-rede.test.tsx`
- **Regressão que defende:** receber sem contar
- **Status: ⬜** (contrato nasce neste PR)

## UC-RECEL-02 · Conta vendo a nota
- **Persona:** vendedora
- **Aceite:** Dado uma transferência entre CNPJs com nota preparada (chave `transferencia_com_nota`) · Quando conta 3 de 4 e recebe · Então vê a nota antes de contar, e a tela diz que não confere e onde
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx`
- **Regressão que defende:** diferença entre nota e peça que ninguém vê
- **Status: ⬜** (contrato nasce neste PR)
