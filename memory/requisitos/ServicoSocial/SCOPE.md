---
module: ServicoSocial
purpose: "Serviço social mais o laudo biopsicossocial conjunto, em que cada profissional assina só a sua seção. É o módulo que fecha a equiparação a PcD da Lei 15.176/2025 e a carteira da FCEE. Planejado pela ADR 0461; sem código."
migracao_ui: "n/a — módulo planejado, nascerá Inertia (sem Blade)"
contains:
  - "Ficha socioeconômica (compatível com o CadÚnico, importação manual da folha resumo)"
  - "Estudo social e parecer social"
  - "Compartimento sigiloso do Serviço Social (Res. CFESS 556/2009)"
  - "Laudo conjunto em seções (Res. CFESS 557/2009)"
  - "Checklist de direitos"
  - "Encaminhamentos à rede com status"
not_contains:
  - "Certificação da deficiência → quem conclui é a equipe"
  - "Integração automática com o CadÚnico (não há API)"
  - "Laudo médico → Modules/Medicina (entra como seção, lido pelo Model do dono)"
  - "Seção funcional → Modules/TerapiaOcupacional; seção psicológica → Modules/Psicologia; seção do fisio → Modules/Fisio"
  - "Plano, equipe e instrumentos comuns → Modules/LinhaCuidado"
depends_on:
  - "LinhaCuidado"
  - "Medicina"
  - "Psicologia"
owner: wagner
status: planejado
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Modules/ServicoSocial (planejado)

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Ficha socioeconômica (compatível com o CadÚnico, importação manual da folha resumo)
- Estudo social e parecer social
- Compartimento sigiloso do Serviço Social (Res. CFESS 556/2009)
- Laudo conjunto em seções (Res. CFESS 557/2009)
- Checklist de direitos
- Encaminhamentos à rede com status

## Não contém

- Certificação da deficiência → quem conclui é a equipe
- Integração automática com o CadÚnico (não há API)
- Laudo médico → Modules/Medicina (entra como seção, lido pelo Model do dono)
- Seção funcional → Modules/TerapiaOcupacional; seção psicológica → Modules/Psicologia; seção do fisio → Modules/Fisio
- Plano, equipe e instrumentos comuns → Modules/LinhaCuidado

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
