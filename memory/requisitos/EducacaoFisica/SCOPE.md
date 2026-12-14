---
module: EducacaoFisica
purpose: "O exercício para a vida toda depois da alta da fisio: dose controlada pelo sintoma e turmas em grupo. Não concorre com EVO e Tecnofit em gestão de academia. Planejado pela ADR 0461; lote 7 em construção em Modules/EducacaoFisica."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "Perfil CREF e plano individual assinado — AcompanhamentoController"
  - "Passagem do paciente da fisio para o educador físico — AcompanhamentoController"
  - "Motor de dose por regra explícita — MotorDose"
  - "Bateria de testes com reavaliação (BateriasController; TC6, sentar-levantar 30 s, TUG, Borg e dor)"
  - "Turmas com lista de espera e check-in por QR Code (TurmasController; Services/Turmas)"
not_contains:
  - "Gestão completa de academia (catraca, contratos de musculação)"
  - "Prescrição sem encaminhamento"
  - "Biblioteca de exercícios e app do paciente → Modules/Fisio"
  - "FIQR e instrumentos comuns → LinhaCuidado"
depends_on:
  - "LinhaCuidado"
  - "Fisio (biblioteca de exercícios e app)"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# EducacaoFisica

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Perfil CREF e plano individual assinado — AcompanhamentoController
- Passagem do paciente da fisio para o educador físico — AcompanhamentoController
- Motor de dose por regra explícita — MotorDose
- Bateria de testes com reavaliação (`BateriasController`; TC6, sentar-levantar 30 s, TUG, Borg e dor)
- Turmas com lista de espera e check-in por QR Code (`TurmasController`; `Services/Turmas`)

## Não contém

- Gestão completa de academia (catraca, contratos de musculação)
- Prescrição sem encaminhamento
- Biblioteca de exercícios e app do paciente → Modules/Fisio
- FIQR e instrumentos comuns → LinhaCuidado

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Models e serviços de outro módulo que este módulo usa

Só estes, e só para ler (nenhuma escrita em tabela alheia):

| Dono | Model / serviço | Para quê |
|---|---|---|
| LinhaCuidado | `Modules\LinhaCuidado\Entities\Plano` | o plano de cuidado do paciente (alcance e paciente do acompanhamento) |
| LinhaCuidado | `Modules\LinhaCuidado\Entities\Membro` | quem é educador físico (ou fisioterapeuta, no pilates) ativo na equipe e o conselho dele (CREF/CREFITO, registro e UF) |
| LinhaCuidado | `Modules\LinhaCuidado\Services\LinhaCuidadoAcesso::pacoteAtivo` | o EducacaoFisica só abre com o pacote do LinhaCuidado ativo |
| LinhaCuidado | `Modules\LinhaCuidado\Services\PacientesDaLinha` | nome do paciente (o LinhaCuidado lê pelo Model do Fisio, dono do cadastro) |
| Fisio | `Modules\Fisio\Entities\Record::secaoDoLaudo` | diagnóstico, prognóstico e CIF da última avaliação assinada, rascunho do resumo de alta na passagem |
| Fisio | `Modules\Fisio\Entities\Checkin` | dor do check-in do app de hoje ou de ontem, sugerida como dor de 24 h no ajuste de dose |

As tabelas `ef_*` guardam `plano_id` e `paciente_id` sem FK para `lc_planos` nem para o paciente (ADR 0461 D5).
A leitura do Fisio fica toda em `Modules\EducacaoFisica\Services\DadosDaFisio`.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
