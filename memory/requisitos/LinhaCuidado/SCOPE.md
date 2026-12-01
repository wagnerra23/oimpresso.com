---
module: LinhaCuidado
purpose: "Núcleo que todos os módulos da linha de cuidado usam: paciente comum (sobre o NucleoPaciente), plano de cuidado, equipe, metas, instrumentos comuns e painel de evolução. Não tem prontuário de nenhuma profissão. Planejado pela ADR 0461; sem código."
migracao_ui: "n/a — módulo planejado, nascerá Inertia (sem Blade)"
contains:
  - "LinhaCuidado — a linha (fibromialgia é a 1ª), modelo FHIR CarePlan"
  - "PlanoCuidado — plano compartilhado com metas e responsáveis (FHIR CarePlan)"
  - "EquipeCuidado — equipe com papéis por conselho (CRM, CREFITO, CRP, CRN, CREF, CRESS) e coordenador do caso; paciente e cuidador fazem parte da equipe (FHIR CareTeam)"
  - "Meta — meta com dono e prazo (FHIR Goal)"
  - "Instrumento comum — triagem ACR 2016 (WPI e SSS), FIQR, FSQ, PGIC, EVA nos marcos basal, 4, 8 e 12 semanas"
  - "Evolução publicada — o resumo que cada profissional libera no seu módulo"
  - "Mural de discussão de caso"
  - "Consentimento LGPD da linha de cuidado e log de todo acesso"
  - "Painel de evolução, linha do tempo e painel da carteira"
not_contains:
  - "Prontuário de qualquer profissão → Modules/Medicina, Modules/Psicologia, Modules/Nutricao, Modules/Fisio, Modules/EducacaoFisica, Modules/TerapiaOcupacional, Modules/ServicoSocial"
  - "Receita → Modules/Medicina (só via Memed)"
  - "Laudo biopsicossocial por seção → Modules/ServicoSocial"
  - "Faturamento → ERP (Financeiro, NFSe)"
  - "Transferência do histórico entre empresas → Modules/NucleoPaciente (ADR 0459)"
  - "Apoio ao diagnóstico por IA → componente separado (ADR 0458)"
depends_on:
  - "NucleoPaciente"
owner: W
status: planejado
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Modules/LinhaCuidado (planejado)

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- LinhaCuidado — a linha (fibromialgia é a 1ª), modelo FHIR CarePlan
- PlanoCuidado — plano compartilhado com metas e responsáveis (FHIR CarePlan)
- EquipeCuidado — equipe com papéis por conselho (CRM, CREFITO, CRP, CRN, CREF, CRESS) e coordenador do caso; paciente e cuidador fazem parte da equipe (FHIR CareTeam)
- Meta — meta com dono e prazo (FHIR Goal)
- Instrumento comum — triagem ACR 2016 (WPI e SSS), FIQR, FSQ, PGIC, EVA nos marcos basal, 4, 8 e 12 semanas
- Evolução publicada — o resumo que cada profissional libera no seu módulo
- Mural de discussão de caso
- Consentimento LGPD da linha de cuidado e log de todo acesso
- Painel de evolução, linha do tempo e painel da carteira

## Não contém

- Prontuário de qualquer profissão → Modules/Medicina, Modules/Psicologia, Modules/Nutricao, Modules/Fisio, Modules/EducacaoFisica, Modules/TerapiaOcupacional, Modules/ServicoSocial
- Receita → Modules/Medicina (só via Memed)
- Laudo biopsicossocial por seção → Modules/ServicoSocial
- Faturamento → ERP (Financeiro, NFSe)
- Transferência do histórico entre empresas → Modules/NucleoPaciente (ADR 0459)
- Apoio ao diagnóstico por IA → componente separado (ADR 0458)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Este módulo não guarda registro sigiloso de profissão: o sigilo fica no módulo de cada profissão, e o LinhaCuidado recebe só o resumo que o profissional liberou.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
