---
module: Nutricao
purpose: "Prontuário do nutricionista com plano alimentar calculado e diário no app, cruzado com a dor. Construído dentro do oimpresso, sem integrar com outro sistema. Planejado pela ADR 0461; sem código."
migracao_ui: "n/a — módulo planejado, nascerá Inertia (sem Blade)"
contains:
  - "Prontuário (anamnese, diagnóstico nutricional, conduta, evolução)"
  - "Antropometria"
  - "Recordatório 24h e plano alimentar calculado (TACO no MVP)"
  - "Diário alimentar no app"
  - "Prescrição de suplementos"
not_contains:
  - "Paridade com o Dietbox em receitas e cardápios prontos"
  - "Fitoterapia sem habilitação registrada"
  - "App do paciente → Modules/Fisio (o diário é hospedado no portal do Fisio)"
  - "Plano, equipe e instrumentos comuns → Modules/LinhaCuidado"
depends_on:
  - "LinhaCuidado"
  - "Fisio (portal e app do paciente)"
owner: wagner
status: planejado
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Modules/Nutricao (planejado)

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Prontuário (anamnese, diagnóstico nutricional, conduta, evolução)
- Antropometria
- Recordatório 24h e plano alimentar calculado (TACO no MVP)
- Diário alimentar no app
- Prescrição de suplementos

## Não contém

- Paridade com o Dietbox em receitas e cardápios prontos
- Fitoterapia sem habilitação registrada
- App do paciente → Modules/Fisio (o diário é hospedado no portal do Fisio)
- Plano, equipe e instrumentos comuns → Modules/LinhaCuidado

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
