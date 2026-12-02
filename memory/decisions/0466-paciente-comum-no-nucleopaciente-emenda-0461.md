---
slug: 0466-paciente-comum-no-nucleopaciente-emenda-0461
number: 466
title: "O paciente comum passa a ser do NucleoPaciente: cadastro único da saúde, ficha de cada profissão no seu módulo (emenda à ADR 0461)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: null
quarter: 2026-Q4
tags: [saude, paciente, nucleopaciente, linha-de-cuidado, fisio, fhir, tier-0]
supersedes: []
supersedes_partially: []
superseded_by: []
amends:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
related:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "um módulo de saúde precisar de paciente sem contato (anônimo de pesquisa) — rever o vínculo obrigatório com contact"
  - "a migração do lote N2 encontrar fisio_patients duplicado para o mesmo contato na mesma empresa"
---

# ADR 0466 — Paciente comum no NucleoPaciente (emenda à ADR 0461)

> **Status `aceito`.** Decidida por [W] em 2026-12-02: "o Paciente não faz parte de todos os cadastros?",
> "Pacientes não deveria estar na navegação do módulo Fisio" e, depois da definição, "pode gerenciar
> todos e fazer o que for necessário".

## Contexto

A ADR 0461 D2 diz que o paciente comum vem do NucleoPaciente. No código ele é `fisio_patients`
(`Modules\Fisio\Entities\Patient`): LinhaCuidado (`PacientesDaLinha`), Medicina (`PacienteDoPlano`),
Psicologia (`PacientesDoPsicologo`) e ServicoSocial leem o paciente pelo Model do Fisio. Sem o Fisio
instalado não há paciente, e uma clínica só de psicologia não funciona. O NucleoPaciente só guarda
consentimento, convites, envios e recursos FHIR — reaproveita o id do Fisio.

## Decisão

1. **Pessoa** é o `contact` (core). **Paciente** é o perfil clínico único da pessoa na empresa e é
   do **NucleoPaciente**: tabela `np_pacientes` (`business_id`, `contact_id`, situação, `blocked_at`
   pela Lei 13.787/2018, responsável, timestamps), Model `Modules\NucleoPaciente\Entities\Paciente`
   com o escopo de empresa (ADR 0093). Um `contact` tem no máximo um paciente por empresa.
2. **Linha de cuidado** é o tratamento (CarePlan) de um paciente; **cada profissão** guarda só a sua
   ficha no próprio módulo. `fisio_patients` vira a ficha de fisioterapia (queixa, objetivos,
   frequência, marcadores de contraindicação), ligada ao paciente por `paciente_id`.
3. **Migração sem quebrar referências (lote N2):** cada linha de `fisio_patients` gera um `np_pacientes`
   **com o mesmo id**, então `lc_planos.paciente_id`, `med_registros.paciente_id`, `np_*.paciente_id`
   e os demais `paciente_id` sem FK continuam válidos. A migração é idempotente, roda primeiro no
   staging com contagem antes/depois por empresa, e não apaga nada de `fisio_patients`.
4. **Porta única:** os módulos de saúde passam a ler o paciente pelo Model do NucleoPaciente (ADR 0461
   D5 continua: nunca tabela alheia). `PacientesDaLinha`, `PacienteDoPlano`, `PacientesDoPsicologo` e
   afins trocam `Modules\Fisio\Entities\Patient` por `Modules\NucleoPaciente\Entities\Paciente`.
5. **Navegação:** "Pacientes" é item de topo do grupo SAÚDE (lote N1, PR #11790) e passa a abrir a
   lista do NucleoPaciente; a ficha do paciente é o **Dossiê** (protótipo aprovado no canvas
   "Navegação SAÚDE — proposta"), com uma aba por profissão, visível só para quem tem a permissão do
   módulo e só quando o paciente tem plano com aquela profissão.

## Consequências

- Clínica sem Fisio passa a ter paciente. O Fisio deixa de ser dono de dado comum.
- Teste Tier 0 obrigatório no N2: empresa A não vê paciente da empresa B pelo NucleoPaciente nem por
  nenhum módulo que o lê; migração com contagem igual antes/depois por empresa.
- Ordem: N1 (menu) → N2 (cadastro e migração) → N3 (componente Dossiê, servindo também o dossiê da
  associação da US-ASSOC-015, com o acesso em duas camadas).

## Emenda — onde mora o Dossiê (lote N3, 2026-12-02)

O Dossiê do paciente mora no **LinhaCuidado**, rota `/linha-cuidado/pacientes/{id}`
(`linha-cuidado.paciente.dossie`, tela `LinhaCuidado/Dossie`), porque o LinhaCuidado é o núcleo
multiprofissional (ADR 0461) e já tem a regra de acesso do caso: quem vê o plano vê o dossiê
(`LinhaCuidadoAcesso` — com a carteira, todo paciente da empresa; sem ela, só os de planos em que está
na equipe; outra empresa → 404). O paciente continua sendo lido só pela porta `PacientesDaLinha`
(Models do Fisio até o N2); quando o N2 trocar o dono para o NucleoPaciente, muda só essa classe e a
rota fica. O item "Pacientes" do grupo SAÚDE segue abrindo `/fisio/pacientes` até o N2, e a lista e a
ficha do Fisio ganham o link "Dossiê". O Direitos entra sem dependência dura (só se a classe existir e
o módulo estiver liberado), e registro de psicologia não entra (ADR 0461 D4). A origem de cada dado
segue a ADR 0467 D1; documento anexado ou enviado pelo app é `manual · não conferido`.
