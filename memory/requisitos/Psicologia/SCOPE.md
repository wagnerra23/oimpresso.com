---
module: Psicologia
purpose: "Prontuário psicológico com sigilo em dois níveis: um registro privado que só o psicólogo vê, mais uma evolução para a equipe que ele mesmo publica. Planejado pela ADR 0461; sem código."
migracao_ui: "n/a — módulo planejado, nascerá Inertia (sem Blade)"
contains:
  - "Registro privado (Res. CFP 001/2009)"
  - "Evolução para a equipe, escrita e publicada pelo psicólogo"
  - "Escalas: PHQ-9, GAD-7, catastrofização da dor, HADS (licença a confirmar), escala de sono"
  - "Documentos da Res. CFP 06/2019"
  - "Grupos terapêuticos com registro individual"
not_contains:
  - "Testes psicológicos restritos do SATEPSI (ex.: BDI-II)"
  - "Resumo gerado automaticamente a partir do registro privado"
  - "Plano, equipe e instrumentos comuns → Modules/LinhaCuidado"
  - "Laudo biopsicossocial conjunto → Modules/ServicoSocial (o bloco psicológico entra como seção)"
depends_on:
  - "LinhaCuidado"
owner: wagner
status: planejado
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Modules/Psicologia (planejado)

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Registro privado (Res. CFP 001/2009)
- Evolução para a equipe, escrita e publicada pelo psicólogo
- Escalas: PHQ-9, GAD-7, catastrofização da dor, HADS (licença a confirmar), escala de sono
- Documentos da Res. CFP 06/2019
- Grupos terapêuticos com registro individual

## Não contém

- Testes psicológicos restritos do SATEPSI (ex.: BDI-II)
- Resumo gerado automaticamente a partir do registro privado
- Plano, equipe e instrumentos comuns → Modules/LinhaCuidado
- Laudo biopsicossocial conjunto → Modules/ServicoSocial (o bloco psicológico entra como seção)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
