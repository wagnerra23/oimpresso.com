---
slug: 0512-abertura-so-com-o-que-vale-para-toda-tarefa
number: 512
title: "Abertura de sessão só com o que vale para toda tarefa; o resto abre pela pasta ou pelo índice"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-28"
accepted_via: "[W] em 2026-12-28: viu o antes e depois e respondeu 'Sim, os três' à pergunta que incluía publicar as regras enxutas."
module: governance
quarter: 2026-Q4
tags: [memoria, governanca, contexto, custo, derivado]
supersedes: []
supersedes_partially:
  - 0492-proibicoes-boot-sem-limites-das-lapides
superseded_by: []
related:
  - "0492-proibicoes-boot-sem-limites-das-lapides"
  - "0376-sec5-derivado-limite-no-contexto-arqueologia-na-fonte"
  - "0225-skills-tier-a-recalibracao-claude-4-8"
  - "0094-constituicao-v2-7-camadas-8-principios"
pii: false
review_triggers:
  - "Sessão quebra regra Tier 0 que estava no boot antigo e não estava na abertura nova"
  - "CLAUDE.md passa de 200 linhas"
  - "Ideia com lápide no §5 é re-proposta por sessão que não consultou o índice"
---

# ADR 0512 · Abertura só com o que vale para toda tarefa

## Contexto

Medido em 2026-12-28 com o `/context` do próprio Claude Code, na `main`:

| Entra em toda sessão | Tokens |
|---|---|
| `memory/proibicoes-essencial.md` | 43,2 mil |
| `CLAUDE.md` | 7,3 mil |
| `memory/what-oimpresso.md`, `why-oimpresso.md`, `regras-time.md` | 6,8 mil |
| Descrições dos 28 agentes | 12,1 mil |
| Descrições das skills | 10,0 mil, no teto |

Dois efeitos. O primeiro é custo: subagente que carrega as regras paga a mesma conta. O segundo é obediência: a documentação da Anthropic pede até 200 linhas no `CLAUDE.md` e avisa que arquivo longo é menos seguido; importar com `@` organiza, mas não reduz.

As descrições de skill têm teto de 1% da janela. Na medição, metade das skills aparecia só pelo nome, entre elas `multi-tenant-patterns` e `memory-first-secret-search`.

## Decisão

1. O `CLAUDE.md` não importa mais arquivo nenhum. Traz, em menos de 200 linhas, o que vale para toda tarefa e um índice de quando abrir o resto.
2. Cada seção do `proibicoes.md` fora do §5 tem um destino declarado em `SECOES` (`scripts/governance/sec5-derive.mjs`): rule por pasta gerada em `.claude/rules/proibicoes-<nome>.md`, com o texto literal, ou consulta por `--secao <nome>`.
3. O `--check` ganha uma quarta perna: rule gerada em dia, toda seção com destino, todo destino citado no índice do `CLAUDE.md`. Seção nova sem destino reprova.
4. O que era texto só do `CLAUDE.md` muda de lugar sem mudar de redação: design para `.claude/rules/fonte-de-design.md`, mudança de regra para `.claude/rules/propor-mudanca.md`, protocolo de sessão para `memory/how-trabalhar.md`.
5. O índice de títulos das lápides sai da abertura. Fica em `memory/proibicoes-essencial.md`, que segue gerado, e a abertura manda procurar o tema nele antes de propor mecanismo.
6. Descrição de agente e de skill fica curta. O texto inteiro vai para o corpo do arquivo.

O `proibicoes.md` não muda. Os hooks e scripts que o leem continuam lendo a mesma coisa.

## O que se perde

- A ADR 0492 manteve os títulos no boot porque parte das lápides só previne por estar à vista. Aqui elas dependem de a sessão procurar. As pastas onde mecanismo nasce (`scripts/governance/`, `.claude/hooks/`, workflows) seguem cobertas pela rule `licoes-rejeitadas.md`.
- Rule por pasta abre quando a ferramenta de leitura ou edição toca o arquivo. Mudança feita por `sed` no terminal não a abre.
- Seção sob demanda depende de a sessão abrir o índice.

## Como voltar atrás

Recolocar `@memory/proibicoes-essencial.md` no `CLAUDE.md` é uma linha. O gerador e o `--check` funcionam nos dois modos.
