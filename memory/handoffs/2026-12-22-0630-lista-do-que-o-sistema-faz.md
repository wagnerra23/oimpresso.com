---
date: "2026-12-22"
time: "06:30 BRT"
slug: lista-do-que-o-sistema-faz
tldr: "Lista única do que o oimpresso faz hoje no main (22 funções, estado e prova); Venda V3 e Financeiro corrigidos no #12949."
prs: [12918, 12932, 12949]
decided_by: [W]
next_steps:
  - "Felipe confirma o que o código não mostra (última seção da lista)"
---

# 2026-12-22 06:30 BRT — Lista única do que o sistema faz

## Estado MCP no momento do fechamento

Não consultado: o servidor MCP do oimpresso ficou inacessível nesta sessão (403 no proxy). Cycle e tasks não conferidos nem alterados.

## O que aconteceu

- A lista `memory/requisitos/_Geral/O-QUE-FAZ-HOJE.md` foi montada a partir do código do `main`: uma linha por função, com estado, tela, chave que liga e teste.
- Os trechos de BRIEFING, SPEC e outros documentos que contradiziam o código foram corrigidos junto.
- O #12918 foi fechado sem merge: o conteúdo entrou pelo #12932.
- O #12949 (mergeado) corrigiu dois estados: Venda V3 "Desligada" (só biz=1, `Sells/SPEC.md`) e Financeiro "Usada" (medição de produção informada por outra sessão em 2026-12-21, não refeita).

## Persistência

Git, via #12932 e #12949. Nenhum código, configuração ou dado mudou por esta sessão.

## Para retomar

- Felipe confirma os itens da seção "O que o código não mostra" da lista.
- A forma de não deixar a lista envelhecer foi só proposta na conversa, sem implementar.
- T19 e T20 do E2E falhavam no `main` em 2026-12-21; o conserto, #12885, está mergeado. Não conferi uma rodada posterior.

## Lição

Antes de resolver conflito ou mergear um PR parado, ler os comentários dele. O #12918 tinha um aviso de "não mergear em separado", lido só depois de um push que refez o CI à toa.
