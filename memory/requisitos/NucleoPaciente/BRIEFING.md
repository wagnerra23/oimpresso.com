---
id: requisitos-nucleopaciente-briefing
module: NucleoPaciente
status: em-construcao
status_nota: "ADR 0459 aceita por [W] em 2026-11-28; PR 1 da D10 (US-NP-001): módulo vazio, np_auditoria só de inclusão e contrato de adaptador FHIR. Nada visível ao paciente ainda."
updated_at: "2026-11-28"
---

# BRIEFING — Núcleo do paciente

## O que é

Módulo que leva o histórico do paciente (consultas, diário da dor, questionários, exames, laudos) de
uma empresa para outra **por ordem dele**, em pacote HL7 FHIR R4 — nunca por consulta entre empresas.

## Estado

- **Decisão:** [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md), D1–D11.
- **Especificação:** [SPEC](SPEC.md), US-NP-001 a 009 (os 9 PRs da D10); 001 feita.
- **Código:** `Modules/NucleoPaciente` com pacote `nucleopaciente_module` e permissão `np.access`, ambos
  desligados por padrão; `np_auditoria` (trigger recusa UPDATE/DELETE) e o contrato `AdaptadorFhir`.
- **Próximo passo:** US-NP-002 — adaptadores do Fisio e "Baixar meu histórico" no portal (primeira
  entrega visível ao paciente, D7).

## Pendências anotadas [a conferir]

- Cifragem do JSON em repouso (D2): decisão adiada para o PR que cria `np_recebimentos`/`np_recursos_fhir`;
  `np_auditoria` guarda só metadado, nunca conteúdo clínico, por isso nasce sem cifragem.
- Nome final do módulo (D1) é de [W].
