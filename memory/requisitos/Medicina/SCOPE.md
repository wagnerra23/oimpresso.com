---
module: Medicina
purpose: "Prontuário do médico (reumatologista, médico da dor, clínico/MFC, psiquiatra), com receita pela Memed e o laudo médico da Lei 15.176/2025. Planejado pela ADR 0461; sem código."
migracao_ui: "n/a — módulo planejado, nascerá Inertia (sem Blade)"
contains:
  - "Prontuário SOAP com CID-10 (M79.7 favorito), alergias e medicamentos em uso"
  - "Escores calculados: WPI e SSS (ACR 2016), FIQR, PHQ-9, GAD-7, ISI"
  - "Receita pela Memed embutida"
  - "Laudo médico da Lei 15.176 (CID, critérios, escores, limitações funcionais)"
  - "Atestado, pedido de exames e kit de exames de diagnóstico diferencial"
  - "Encaminhamento interno para a equipe"
not_contains:
  - "Prescritor próprio → receita só via Memed"
  - "Teleconsulta → fase 3 (Premium)"
  - "Prontuário de outras profissões → Modules/Psicologia, Modules/Nutricao, Modules/Fisio, Modules/EducacaoFisica, Modules/TerapiaOcupacional, Modules/ServicoSocial"
  - "Plano, equipe e instrumentos comuns → Modules/LinhaCuidado"
  - "Laudo biopsicossocial conjunto → Modules/ServicoSocial (o laudo médico entra como seção)"
depends_on:
  - "LinhaCuidado"
  - "Fisio (Documentos e assinatura, lote G)"
owner: wagner
status: planejado
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Modules/Medicina (planejado)

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Prontuário SOAP com CID-10 (M79.7 favorito), alergias e medicamentos em uso
- Escores calculados: WPI e SSS (ACR 2016), FIQR, PHQ-9, GAD-7, ISI
- Receita pela Memed embutida
- Laudo médico da Lei 15.176 (CID, critérios, escores, limitações funcionais)
- Atestado, pedido de exames e kit de exames de diagnóstico diferencial
- Encaminhamento interno para a equipe

## Não contém

- Prescritor próprio → receita só via Memed
- Teleconsulta → fase 3 (Premium)
- Prontuário de outras profissões → Modules/Psicologia, Modules/Nutricao, Modules/Fisio, Modules/EducacaoFisica, Modules/TerapiaOcupacional, Modules/ServicoSocial
- Plano, equipe e instrumentos comuns → Modules/LinhaCuidado
- Laudo biopsicossocial conjunto → Modules/ServicoSocial (o laudo médico entra como seção)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
