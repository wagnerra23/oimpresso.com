---
date: "2026-12-17"
time: "07:58 BRT"
slug: jana-campo-comandos-voz-tarefa
tldr: "Campo da tela única da Jana: etapas 5 (comandos pare/volte/aprova) e 7 (voz e menu +) do charter no main, mais 'Pedir uma tarefa' no +. Três PRs mergeados (#12587, #12592, #12598). Etapa 6 segue com [W]."
prs: [12587, 12592, 12598]
decided_by: [W]
next_steps:
  - "Smoke real em /ia/unica (empresa com useV2JanaTelaUnica): pare/volte, microfone, + com orçamento/lembrete/Pedir uma tarefa"
  - "Etapa 6 (Prontos e assuntos) depende de mudança no charter, decisão [W]"
---

# Campo da Jana: comandos, voz e "Pedir uma tarefa"

## Estado MCP no momento

MCP `oimpresso` indisponível nesta sessão (proxy recusou o túnel, 403); `cycles-active`, `my-work` e
`decisions-search` não rodaram. Snapshot vem do git e do GitHub: os três PRs abaixo estão mergeados
no `main` (merge commits `1cdc6f6a`, `f70fd2c7`, `fee28e1a`).

## O que aconteceu

- **#12587, UC-JUNICA-50** (comandos no campo): para o dono, "pare"/"volte" pausam e tiram da pausa
  pela rota do botão Pausar (`/forja/motor/pausa`); "aprova" escrito não aprova, manda tocar no Sim.
  O resto segue para a Jana. Mergeado por mim com OK do [W].
- **#12592, UC-JUNICA-51** (voz e "+"): microfone só com ditado do navegador (Web Speech API, sem
  dependência nova); resposta ao que foi falado é lida em voz alta. O "+" mostra só o que a Jana atende:
  orçamento (prop `orcamentoPelaConversa`, contrato `OrcamentoNaConversa`) e lembrete (dono). Na junção
  com o #12587, comando falado também tem a resposta lida. Mergeado pelo [W].
- **#12598, UC-JUNICA-52** ("Pedir uma tarefa" no "+"): abre Tarefas com o foco no campo de pedir; some
  com a IA fora e para quem não é dono. Auto-merge do [W].
- Charter `TelaUnica.charter.md` chegou à versão 17.

## Persistência

- Git: código, testes (vitest + Pest), `TelaUnica.casos.md`, charter e
  `memory/requisitos/Jana/TelaUnica-visual-comparison.md` no `main`.
- MCP: sincroniza pelo webhook a partir do git.
- BRIEFING da Jana não foi tocado nesta frente.

## Próximos passos pra retomar

Smoke real de `/ia/unica` (não feito nesta sessão). Depois, decisão [W] sobre a etapa 6.

## Lições catalogadas

- Três PRs empilhados numa tela com muitas sessões paralelas: cada merge no `main` gerou conflito.
  Funcionou: arquivos gerados com o lado do `main` + `module-surface.mjs Jana --write`; casos.md com
  as duas entradas; código à mão, conferido com `git diff origin/main`. Um script de "manter os dois
  lados" aplicado a código duplicou imports e estado (pego antes do push).
- PR empilhado depois do squash do PR de baixo: junção normal dá conflito em 11 arquivos. Saída limpa:
  `git merge -s ours origin/main` + `git read-tree -u --reset origin/main` + `git apply -3` só do delta
  do PR de cima. Mantém histórico, sem force-push.
- 16/12 ~20:55–21:50 UTC: o runner não baixou `mysql:8.0` do Docker Hub (`toomanyrequests`, depois
  `incorrect username or password`); todas as lanes Pest MySQL de todos os PRs caíram. Rerun pela API
  dá 403 a esta sessão. Voltou sozinho.

## Pointers detalhados

- `resources/js/Pages/Jana/_components/unica/comandosDoCampo.ts`, `voz.ts`, `VozEMaisDoCampo.tsx`
- `resources/js/Pages/Jana/TelaUnica.casos.md` (UC-JUNICA-50, 51, 52)
- Testes: `tests/js/jana-tela-unica*.test.tsx`, `Modules/Jana/Tests/Feature/TelaUnicaTest.php`
