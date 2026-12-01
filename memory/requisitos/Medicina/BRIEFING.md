---
id: requisitos-medicina-briefing
module: Medicina
status: backlog
status_nota: "Planejado pela ADR 0461 (linha de cuidado multiprofissional da fibromialgia, decidida por [W] em 2026-12-01). Só documentação; nenhum código do módulo Medicina."
updated_at: "2026-12-01"
owner: W
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# BRIEFING — Medicina (prontuário médico da linha de cuidado)

## O que é

Prontuário do médico (reumatologista, médico da dor, clínico/MFC, psiquiatra), com receita pela Memed e o laudo médico da Lei 15.176/2025.

## Estado

- **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — linha de cuidado multiprofissional da fibromialgia em módulos separados.
- **Especificação:** [SPEC](SPEC.md), US-MED-001 a US-MED-013: 7 do MVP (`todo`) e 6 do Premium (`backlog`).
- **Fronteira:** [SCOPE](SCOPE.md). Acesso a dado de outro módulo só pelo Model do módulo dono.
- **Código:** nenhum; o módulo Medicina ainda não tem pasta de código.
- **Roadmap:** lote 2, fase 1. Depende de: LinhaCuidado, Fisio (Documentos e assinatura, lote G).

## Critério de pronto do MVP

O médico atende, receita pela Memed, calcula o ACR 2016 e emite o laudo assinado que entra no laudo biopsicossocial.

## Normas

CFM 1.821/2007 (NGS2, guarda de 20 anos), CFM 2.299/2021 (ICP-Brasil com QR do ITI), CFM 2.314/2022 (telemedicina), RDC Anvisa 1.000/2025 (controle especial via SNCR), RDC 657/2022, LGPD.

## Riscos e pendências [a conferir]

Sem NGS2, vender como apoio ao prontuário; prescritor próprio é inviável pelo SNCR; dizer "escore calculado", nunca "diagnóstico"; confirmar se a Memed cobre o SNCR.

## Fonte

Doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), aba do módulo e "Visão geral e comparativo", pesquisa de 2026-12-01.
