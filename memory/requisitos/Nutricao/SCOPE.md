---
module: Nutricao
purpose: "Prontuário do nutricionista com plano alimentar calculado e diário no app, cruzado com a dor. Construído dentro do oimpresso, sem integrar com outro sistema. Planejado pela ADR 0461; lote 4 em construção em Modules/Nutricao."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "Prontuário (anamnese, diagnóstico nutricional, conduta, evolução) — ProntuarioController"
  - "Antropometria"
  - "Recordatório 24h e plano alimentar por porções (PlanoAlimentarController; cálculo pela TACO bloqueado até os termos de reuso)"
  - "Diário alimentar no app"
  - "Termo de telenutrição e prescrição de suplementos com ICP-Brasil (TelenutricaoController; Res. CFN 760/2023 e 656/2020)"
  - "AlimentosController + CalculoDoPlano — tabela de alimentos que a clínica importa e soma do plano por ela — US-NUT-013"
not_contains:
  - "Paridade com o Dietbox em receitas e cardápios prontos"
  - "Fitoterapia sem habilitação registrada"
  - "App do paciente → Modules/Fisio (o diário é hospedado no portal do Fisio)"
  - "Plano, equipe e instrumentos comuns → LinhaCuidado"
depends_on:
  - "LinhaCuidado"
  - "Fisio (portal e app do paciente)"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Nutricao

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Prontuário (anamnese, diagnóstico nutricional, conduta, evolução) — ProntuarioController
- Antropometria
- Recordatório 24h e plano alimentar por porções (PlanoAlimentarController; cálculo pela TACO bloqueado até os termos de reuso)
- Diário alimentar no app
- Termo de telenutrição e prescrição de suplementos com ICP-Brasil (`TelenutricaoController`; Res. CFN 760/2023 e 656/2020)

## Não contém

- Paridade com o Dietbox em receitas e cardápios prontos
- Fitoterapia sem habilitação registrada
- App do paciente → Modules/Fisio (o diário é hospedado no portal do Fisio)
- Plano, equipe e instrumentos comuns → LinhaCuidado

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Models e serviços de outro módulo que este módulo usa

Só estes, e só para ler (nenhuma escrita em tabela alheia):

| Dono | Model / serviço | Para quê |
|---|---|---|
| LinhaCuidado | `Modules\LinhaCuidado\Entities\Plano` | o plano de cuidado do paciente (alcance e paciente do prontuário) |
| LinhaCuidado | `Modules\LinhaCuidado\Entities\Membro` | quem é nutricionista ativo na equipe e o CRN dele (registro e UF) |
| LinhaCuidado | `Modules\LinhaCuidado\Services\LinhaCuidadoAcesso::pacoteAtivo` | o Nutricao só abre com o pacote do LinhaCuidado ativo |
| LinhaCuidado | `Modules\LinhaCuidado\Services\PacientesDaLinha` | nome do paciente (o LinhaCuidado lê pelo Model do Fisio, dono do cadastro) |

As tabelas `nut_*` guardam `plano_id` e `paciente_id` sem FK para `lc_planos` nem para o paciente (ADR 0461 D5).

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
