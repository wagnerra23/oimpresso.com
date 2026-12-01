---
id: requisitos-servicosocial-briefing
module: ServicoSocial
status: backlog
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Só documentação; nenhum código do módulo ServicoSocial."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Serviço social e laudo biopsicossocial conjunto

## O que é

Serviço social mais o laudo biopsicossocial conjunto, em que cada profissional assina só a sua seção. É o módulo que fecha a equiparação a PcD da Lei 15.176/2025 e a carteira da FCEE.

## Estado

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-SS-001 a US-SS-009: 5 do MVP (`todo`) e 4 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** nenhum; o módulo ServicoSocial ainda não tem pasta de código.
- **Roadmap:** lote 5, fase 1. Depende de: LinhaCuidado, Medicina, Psicologia.

## Critério de pronto do MVP

Uma associação monta o laudo de um paciente com 4 seções assinadas por 4 profissionais e gera o dossiê para a carteira da FCEE.

## Normas

CFESS 557/2009 (laudo conjunto com parte destacada), 556/2009 (material sigiloso), Lei 15.176/2025 art. 1º-C, Lei 13.146/2015, LC 142/2013, Lei SC 18.928/2024 (TJSC: só o CID não basta).

## Riscos e pendências [a conferir]

IFBr-M sem decreto (sai como "subsídio técnico"); aceite do laudo de entidade pela FCEE e pelo INSS; validar com o CRESS-SC.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
