---
id: resources-js-pages-loja-atendimento-index-casos
casos: Ajuda no atendimento · /loja/atendimento
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: tamanho errado volta como troca.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Ajuda no atendimento

> 2026-12-25: casos relidos e testes de tela rodados de novo; o filtro só mudou de nome no código (`EscolhaDoFiltro`), a tela é a mesma.

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-466 e 467. Aqui, o que é da tela.

## UC-ATEL-01 · O que combina
- **Persona:** vendedora
- **Aceite:** Dado a saia que saiu 3 vezes com a blusa · Quando escolhe a saia · Então vê a blusa com os tamanhos que tem e pode seguir para ela
- **Teste:** `tests/js/loja-atendimento.test.tsx`
- **Regressão que defende:** sugerir peça sem saldo
- **Status: ⬜** (contrato nasce neste PR)

## UC-ATEL-02 · Sem a chave do tamanho
- **Persona:** vendedora
- **Aceite:** Dado a chave desligada · Quando abre · Então a tela não pergunta a cliente
- **Teste:** `tests/js/loja-atendimento.test.tsx`
- **Regressão que defende:** pedir dado que não será usado
- **Status: ⬜** (contrato nasce neste PR)
