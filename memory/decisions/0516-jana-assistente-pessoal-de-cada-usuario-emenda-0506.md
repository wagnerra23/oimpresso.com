---
slug: 0516-jana-assistente-pessoal-de-cada-usuario-emenda-0506
number: 516
title: "A Jana é a assistente pessoal de cada usuário e mostra só o que é dele (emenda à ADR 0506)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-31"
accepted_via: "[W] em 2026-12-31: 'A Jana é minha assistente. Ou seja assistente pessoal do usuário'. Perguntado se a lista Com a equipe do Jana Pro também saía e a regra era registrada, respondeu 'Tire e registre'."
module: jana
quarter: 2026-Q4
tags: [jana, assistente-pessoal, equipe, tarefas, motor]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0506-motor-tarefa-com-responsavel-por-area-emenda-0496
  - 0501-jana-modulo-nucleo-todo-modulo-se-conecta
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "Pedido para a Jana mostrar o trabalho ou as decisões de outra pessoa"
  - "Dono sentindo falta de ver, antes de voltar para ele, uma decisão que está com a equipe"
---

# ADR 0516 — A Jana é a assistente pessoal de cada usuário (emenda 0506)

## Contexto

Em 2026-12-31 foi desenhado, no protótipo da Jana, o trabalho da equipe dentro de Tarefas: cada pessoa, o que
parou e o que estava sem ninguém. O [W] recusou: *"essa area é da Equipe"* e *"não quero misturar"*. Em seguida deu
a regra: *"A Jana é minha assistente. Ou seja assistente pessoal do usuário"*.

A tela já tinha uma mistura anterior. Pela [ADR 0506](./0506-motor-tarefa-com-responsavel-por-area-emenda-0496.md),
quando o dono passa uma área para alguém, as decisões vão para a Jana dessa pessoa, mas o dono continuava vendo todas
elas na Jana dele, em Tarefas › "Com a equipe".

## Decisão

1. **Cada usuário tem a sua Jana.** Ela mostra só o que é dele: as decisões que esperam por ele e o que a Jana está
   fazendo para ele. Vale para o dono e para qualquer pessoa da equipe.
2. **O trabalho e as decisões de outra pessoa não aparecem na Jana.** O lugar deles são as telas da equipe e do módulo.
3. **A lista "Com a equipe" sai de Tarefas**, junto com "Decidir eu mesmo".
4. **O que volta passa a ser do dono.** A decisão sem resposta até o dia seguinte continua voltando para a Jana dele,
   com o nome de quem estava com ela.

Da ADR 0506 muda só o item 4, e só **na Jana**: o dono deixa de ver ali o que está com outra pessoa. A permissão dele de
decidir, conferida no servidor, não muda, e ele pode devolver a área para si em Ajustes › Quem responde.

## Consequências

**Positivas:** a Jana fica simples de entender: tudo o que está nela é de quem a abriu.

**Negativas:** o dono só vê na Jana uma decisão delegada depois que ela volta, no dia seguinte.

**Fica para outro PR:** o código. Até lá a tela real ainda mostra a lista. Mudam juntos `TarefasDaJana.tsx`,
`partesDoDono.ts`, UC-JUNICA-86 no `TelaUnica.casos.md`, o `TelaUnica.charter.md` e os testes da lista.

**Não decidido:** onde o trabalho da equipe na produção vai aparecer.
