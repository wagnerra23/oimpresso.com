---
module: EducacaoFisica
purpose: "O exercício para a vida toda depois da alta da fisio: dose controlada pelo sintoma e turmas em grupo. Não concorre com EVO e Tecnofit em gestão de academia. Planejado pela ADR 0461; sem código."
migracao_ui: "n/a — módulo planejado, nascerá Inertia (sem Blade)"
contains:
  - "Perfil CREF e plano individual assinado"
  - "Passagem do paciente da fisio para o educador físico"
  - "Motor de dose por regra explícita"
  - "Bateria de testes (TC6, sentar-levantar 30 s, TUG) com Borg e dor"
  - "Turmas com check-in por QR Code e lista de espera"
not_contains:
  - "Gestão completa de academia (catraca, contratos de musculação)"
  - "Prescrição sem encaminhamento"
  - "Biblioteca de exercícios e app do paciente → Modules/Fisio"
  - "FIQR e instrumentos comuns → Modules/LinhaCuidado"
depends_on:
  - "LinhaCuidado"
  - "Fisio (biblioteca de exercícios e app)"
owner: wagner
status: planejado
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Modules/EducacaoFisica (planejado)

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Perfil CREF e plano individual assinado
- Passagem do paciente da fisio para o educador físico
- Motor de dose por regra explícita
- Bateria de testes (TC6, sentar-levantar 30 s, TUG) com Borg e dor
- Turmas com check-in por QR Code e lista de espera

## Não contém

- Gestão completa de academia (catraca, contratos de musculação)
- Prescrição sem encaminhamento
- Biblioteca de exercícios e app do paciente → Modules/Fisio
- FIQR e instrumentos comuns → Modules/LinhaCuidado

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
