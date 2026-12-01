---
id: requisitos-psicologia-briefing
module: Psicologia
status: backlog
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Só documentação; nenhum código do módulo Psicologia."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Psicologia (prontuário psicológico com sigilo em dois níveis)

## O que é

Prontuário psicológico com sigilo em dois níveis: um registro privado que só o psicólogo vê, mais uma evolução para a equipe que ele mesmo publica.

## Estado

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-PSI-001 a US-PSI-010: 5 do MVP (`todo`) e 5 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** nenhum; o módulo Psicologia ainda não tem pasta de código.
- **Roadmap:** lote 3, fase 1. Depende de: LinhaCuidado.

## Critério de pronto do MVP

A equipe vê só a evolução publicada, e um teste de acesso prova que nenhum outro papel lê o registro privado.

## Normas

CFP 001/2009 e 005/2010 (guarda de 5 anos), 06/2019 (documentos), 09/2024 (atendimento online), Código de Ética, SATEPSI, LGPD.

## Riscos e pendências [a conferir]

Vazamento do registro privado para a equipe ou o administrador; alerta de risco chegar a quem não deve; licença do HADS e das escalas de sono; validar com o CRP-12.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
