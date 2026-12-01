---
id: requisitos-terapiaocupacional-briefing
module: TerapiaOcupacional
status: backlog
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Só documentação; nenhum código do módulo TerapiaOcupacional."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Terapia ocupacional (funcionalidade para o laudo)

## O que é

Mede o que a Lei 15.176/2025 exige comprovar: trabalho, locomoção e autocuidado. Alimenta a parte funcional do laudo conjunto com série histórica, não com uma foto única.

## Estado

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-TO-001 a US-TO-010: 5 do MVP (`todo`) e 5 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** nenhum; o módulo TerapiaOcupacional ainda não tem pasta de código.
- **Roadmap:** lote 8, fase 2. Depende de: LinhaCuidado, ServicoSocial (laudo conjunto), Fisio (app).

## Critério de pronto do MVP

O WHODAS aplicado em 3 momentos aparece em gráfico e pré-preenche a seção funcional do laudo conjunto com os códigos CIF.

## Normas

COFFITO 415/2012 (guarda de 5 anos) e 619/2025, CIF, LGPD.

## Riscos e pendências [a conferir]

Licenças da COPM e da MIF; pacing tem efeito modesto, não prometer resultado.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
