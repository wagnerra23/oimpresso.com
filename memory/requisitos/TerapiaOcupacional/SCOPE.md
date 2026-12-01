---
module: TerapiaOcupacional
purpose: "Mede o que a Lei 15.176/2025 exige comprovar: trabalho, locomoção e autocuidado. Alimenta a parte funcional do laudo conjunto com série histórica, não com uma foto única. Planejado pela ADR 0461; sem código."
migracao_ui: "n/a — módulo planejado, nascerá Inertia (sem Blade)"
contains:
  - "Prontuário de TO (perfil ocupacional, diagnóstico e prognóstico terapêutico-ocupacional)"
  - "Instrumentos funcionais: WHODAS 2.0 (12 e 36 itens), Barthel, Lawton"
  - "Diário de pacing"
  - "Mapeamento CIF para a seção funcional do laudo"
not_contains:
  - "IFBr-M oficial e cálculo da deficiência (só subsídio à equipe) → Modules/ServicoSocial"
  - "COPM e MIF copiadas sem licença"
  - "App do paciente → Modules/Fisio"
  - "Laudo conjunto → Modules/ServicoSocial (a seção funcional é lida pelo Model deste módulo)"
depends_on:
  - "LinhaCuidado"
  - "ServicoSocial (laudo conjunto)"
  - "Fisio (app)"
owner: wagner
status: planejado
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Modules/TerapiaOcupacional (planejado)

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Prontuário de TO (perfil ocupacional, diagnóstico e prognóstico terapêutico-ocupacional)
- Instrumentos funcionais: WHODAS 2.0 (12 e 36 itens), Barthel, Lawton
- Diário de pacing
- Mapeamento CIF para a seção funcional do laudo

## Não contém

- IFBr-M oficial e cálculo da deficiência (só subsídio à equipe) → Modules/ServicoSocial
- COPM e MIF copiadas sem licença
- App do paciente → Modules/Fisio
- Laudo conjunto → Modules/ServicoSocial (a seção funcional é lida pelo Model deste módulo)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
