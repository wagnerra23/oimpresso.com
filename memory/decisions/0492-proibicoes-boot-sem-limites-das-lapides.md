---
slug: 0492-proibicoes-boot-sem-limites-das-lapides
number: 492
title: "Boot de sessão importa proibicoes-essencial.md: as lápides §5 entram só como índice de títulos"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-08"
accepted_via: "Pedido do dono [W] 2026-12-08: 'tem configurações no inicio de seção que estao comendo muito tokens, como mudar e manter a qualidade?' e depois 'Sim, comece'. O merge desta ADR é o ato de ratificação; o agente não ratifica."
module: governance
quarter: 2026-Q4
tags: [memoria, governanca, contexto, custo, derivado]
supersedes: []
supersedes_partially:
  - 0376-sec5-derivado-limite-no-contexto-arqueologia-na-fonte
superseded_by: []
related_adrs:
  - 0376-sec5-derivado-limite-no-contexto-arqueologia-na-fonte
  - 0256-knowledge-survival-meia-vida-catraca-sentinela
  - 0094-constituicao-v2-7-camadas-8-principios
---

# ADR 0492 — Boot de sessão importa `proibicoes-essencial.md`: as lápides §5 entram só como índice de títulos

## Contexto

O `CLAUDE.md` faz `@memory/proibicoes.md`, então o arquivo inteiro entra em toda sessão. Medido em 2026-12-08:

| Parte do `proibicoes.md` | Chars |
|---|---|
| Arquivo inteiro | 436.420 |
| Região §5 (lápides) | 375.930 |
| Tudo o que não é §5 | ~60.500 |
| Só os títulos das 263 lápides | 38.184 |

A [ADR 0376](0376-sec5-derivado-limite-no-contexto-arqueologia-na-fonte.md) já tirou a arqueologia do §5 e deixou no boot só o bloco "O limite" de cada lápide. Em 2026-08-11 os limites somavam 78.558 chars. Hoje somam cerca de 376 mil, porque o número de lápides foi de 104 para 263. O §5 sozinho custa perto de 100 mil tokens por sessão, e cresce a cada lápide.

## Decisão

1. `scripts/governance/sec5-derive.mjs --write` passa a gerar também `memory/proibicoes-essencial.md`: o `proibicoes.md` inteiro com a região §5 trocada pelo preâmbulo dela e por um índice de uma linha por lápide (data — título). O índice usa bullets, nunca `### 20xx`, para nenhum parser de lápide ler entradas ali.
2. O `CLAUDE.md` importa `@memory/proibicoes-essencial.md` em vez de `@memory/proibicoes.md`. Resultado: ~101 mil chars no boot em vez de ~436 mil, perto de 85 mil tokens a menos por sessão.
3. O `proibicoes.md` não muda. Segue sendo onde se edita, com o §5 derivado de `licoes-rejeitadas.md`, e segue sendo o que os hooks e scripts leem (`lapide-recheck`, `licoes-code-two-strikes`, `block-test-without-red`, `nudge-test-contract-anchor`, `system-map`, `funcao-scorecard-outcome-probe`).
4. O `--check` ganha uma terceira perna: o `proibicoes-essencial.md` no disco tem que ser byte-idêntico ao gerado do `proibicoes.md` atual. Ausente ou drifado, sai 1.
5. A rule path-scoped `.claude/rules/licoes-rejeitadas.md` carrega quando a sessão toca `scripts/governance/`, `.claude/hooks/`, skills, agents, workflows e os arquivos do ledger, e manda ler o limite da lápide que bater antes de propor mecanismo novo.

## Por que isto não repete o que a 0376 recusou

A 0376 recusou "tirar o §5 inteiro do @import" porque 84 lápides não tinham defesa mecânica e só preveniam por estar no contexto. Esta ADR não tira o §5 inteiro: tira o corpo do limite e mantém o título. A diferença prática:

- O título de cada lápide continua no boot. A maioria dos títulos já diz o que morreu ("Gate que exige `.snap` junto…", "Consolidar os jobs advisory de CI…"). Quem vai re-propor uma ideia morta encontra o título dela na hora.
- A tentação de re-propor mecanismo nasce quase sempre nos mesmos lugares: script de governança, hook, workflow, skill. Nesses lugares a rule nova manda ler o limite inteiro.
- O que se perde: o limite completo não está mais no boot de uma sessão que trabalha fora desses paths. Essa sessão vê o título e tem de abrir o §5 para ler o resto.

Esta é a parte em que a 0376 pode ter razão e esta ADR pode estar errada. Por isso existe o gatilho de reversão abaixo.

## Alternativas consideradas

| Alternativa | Por que não |
|---|---|
| Manter como está | ~100 mil tokens por sessão e crescendo cerca de 1,3 lápide por dia (159 em 119 dias). |
| Cortar lápides antigas | Apaga o registro que impede re-proposta, e é append-only Tier 0. |
| Índice só por tema, sem título por lápide | Perde a busca direta por ideia; o título já é curto. |
| Mover só para skill ou hook | Skill e hook não carregam no boot; a rule path-scoped faz o mesmo papel sem código novo. |

## Gatilho de reversão

Se, depois desta ADR, uma sessão re-propuser ideia com lápide no §5 e a reincidência for registrada no ledger (`memory/LICOES_CODE.md`) citando esta ADR, voltar o import para `@memory/proibicoes.md` é uma linha. O gerador e o check continuam funcionando nos dois modos.

## Consequências

- Toda edição no `proibicoes.md` precisa de `sec5-derive.mjs --write` antes do commit, senão o `--check` acusa drift do `proibicoes-essencial.md`. É o mesmo fluxo que o §5 já exigia.
- O passo do CI que roda `--check` (`governance-script-tests.yml`) é advisory. Um drift não bloqueia merge; aparece como vermelho no job.
