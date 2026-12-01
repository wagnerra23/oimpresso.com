---
slug: 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
number: 461
title: "Linha de cuidado multiprofissional da fibromialgia em módulos separados: LinhaCuidado como núcleo sobre o NucleoPaciente, modelo FHIR CarePlan/CareTeam, sigilo por conselho dentro de cada módulo, receita só via Memed e laudo conjunto em seções no ServicoSocial"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-01"
module: null
quarter: 2026-Q4
tags: [fibromialgia, linha-de-cuidado, multiprofissional, fhir, careplan, careteam, sigilo, memed, laudo-biopsicossocial, lgpd]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "o IFBr-M ganhar decreto (pontos de corte e fluxo do laudo podem mudar)"
  - "a Memed não cobrir a receita de controle especial pelo SNCR"
  - "o CRP-12 ou o CRESS-SC não validarem o laudo conjunto em seções"
  - "a FCEE ou o INSS recusarem laudo emitido por entidade"
  - "a Anvisa enquadrar a calculadora ACR 2016 como dispositivo médico"
---

# ADR 0461 — Linha de cuidado multiprofissional da fibromialgia em módulos separados

> **Status `aceito`.** Decidida por [W] em 2026-12-01. Só documentação: este PR cria os BRIEFING, SCOPE e
> SPEC dos 7 módulos novos e acrescenta US ao Fisio. Nenhum código em `Modules/`.
>
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas"
> (https://claude.ai/artifact/EktCZqAaqfuxVRw5PXuaDn), pesquisa de 2026-12-01.
> Marcação: **[a conferir]** = fato não confirmado, a checar antes do PR de código.

## Contexto

A fibromialgia só é atendida por completo por uma equipe. O oimpresso tem hoje o módulo Fisio (ADR 0437) e o
NucleoPaciente (ADR 0459), mas nenhum lugar para o médico, o psicólogo, o nutricionista, o assistente social,
o educador físico e o terapeuta ocupacional trabalharem sobre o mesmo paciente.

- **Lei 14.705/2023:** a atenção à fibromialgia exige no mínimo medicina, psicologia, nutrição e fisioterapia,
  mais exames e assistência farmacêutica.
- **Lei 15.176/2025:** a equiparação a PcD depende de avaliação biopsicossocial por equipe multiprofissional,
  mais um laudo médico. Em SC, o TJSC validou a Lei 18.928/2024, mas a carteira não sai só com o CID M79.7.
- **Clínica:** na EULAR 2017 o exercício é a única recomendação "forte a favor"; a SBR 2025 pede abordagem
  interdisciplinar e monitoramento com FIQR/FSQ.
- Cada conselho (CFM, CFP, CFN, CFESS, COFFITO, CONFEF) tem regra própria de prontuário, guarda e sigilo.

## Decisão

**D1 — Módulos separados por profissão.** A linha de cuidado é atendida por módulos separados: LinhaCuidado
(núcleo), Medicina, Psicologia, Nutricao, ServicoSocial, EducacaoFisica e TerapiaOcupacional, além do Fisio,
que já existe. Cada um tem o seu prontuário, o seu sigilo, o seu plano de venda e a sua documentação em
`memory/requisitos/<Modulo>/`.

**D2 — LinhaCuidado é o núcleo, sobre o NucleoPaciente.** O LinhaCuidado guarda a linha (fibromialgia é a 1ª),
o plano de cuidado, a equipe, as metas, os instrumentos comuns (triagem ACR 2016, FIQR, FSQ, PGIC, EVA), a
evolução publicada, o mural de caso e o consentimento LGPD. Não tem prontuário de nenhuma profissão. O paciente
comum vem do NucleoPaciente; todos os módulos de profissão dependem do LinhaCuidado.

**D3 — Modelo FHIR CarePlan/CareTeam/Goal.** PlanoCuidado segue o FHIR CarePlan, EquipeCuidado o CareTeam e
Meta o Goal. Paciente e cuidador fazem parte da equipe. Papéis por conselho: CRM, CREFITO, CRP, CRN, CREF,
CRESS, mais o coordenador do caso.

**D4 — Sigilo por conselho dentro de cada módulo.** O registro sigiloso de cada profissão fica no módulo dela
(ex.: registro privado do psicólogo, que nem o dono da clínica lê; compartimento sigiloso do assistente social;
nota de psiquiatria só para médicos). Para a equipe sai só o resumo que o profissional publica no LinhaCuidado,
nunca gerado automaticamente. Todo acesso fica em log.

**D5 — Fronteira pelo Model do dono.** Um módulo acessa dado de outro só pelo Model do módulo dono; nunca lê
tabela alheia (ADR 0093). O app do paciente continua sendo o portal do Fisio, que hospeda o diário da Nutricao,
o pacing da TO e o treino da EducacaoFisica.

**D6 — Receita só via Memed.** O Medicina não terá prescritor próprio: a receita é feita pela Memed embutida.
Antes de integrar, confirmar se a Memed cobre a receita de controle especial pelo SNCR (RDC Anvisa 1.000/2025)
[a conferir].

**D7 — Laudo conjunto em seções no ServicoSocial.** O laudo biopsicossocial é um documento único da equipe, no
ServicoSocial, com uma seção por profissão (médico, assistente social, psicólogo, fisio, TO), cada uma travada
para os demais e assinada com ICP-Brasil (Res. CFESS 557/2009). A conclusão só sai com todas as assinaturas.
Substitui o laudo SES-SC atual do Fisio, e os questionários comuns (FIQR) saem do Fisio para o LinhaCuidado.

**D8 — Escore, nunca diagnóstico.** Calculadoras (ACR 2016 e demais) mostram "escore calculado", nunca
"diagnóstico" (RDC 657/2022). Apoio ao diagnóstico por IA fica no componente separado da ADR 0458.

**D9 — Roadmap em lotes.** Lote 1 LinhaCuidado; lotes 2 a 6 (Medicina, Psicologia, Nutricao, ServicoSocial,
Fisio para fibromialgia) na fase 1; lotes 7 e 8 (EducacaoFisica, TerapiaOcupacional) na fase 2; Premium na
fase 3. Cada US entra como planejada (`todo` no MVP, `backlog` no Premium).

## Consequências

- 7 pastas novas em `memory/requisitos/` com SPEC planejado (prefixos US-LC, US-MED, US-PSI, US-NUT, US-SS,
  US-EF, US-TO) e US-FISIO-080 a 084 no Fisio.
- O Fisio perde o laudo biopsicossocial e os questionários comuns quando a US-FISIO-084 for feita.
- Nenhum código é criado por esta ADR; cada módulo entra em `Modules/` no seu próprio PR.

## A conferir antes do código

- Licença comercial do FIQR, da TSK, do HADS, do PSQI e da TBCA.
- Se a Memed cobre a receita de controle especial pelo SNCR.
- Se a FCEE e o INSS aceitam laudo emitido por entidade.
- Enquadramento na Anvisa da calculadora ACR 2016.
- Validação do laudo conjunto com o CRESS-SC e o CRP-12.
- A fonte põe o bloco psicológico do laudo no Premium da Psicologia, mas a seção do psicólogo no MVP do laudo
  conjunto: decidir com [W] se a seção do MVP é preenchida à mão.

## Alternativas descartadas

- **Um módulo único "Clínica multiprofissional":** misturaria sigilos de conselhos diferentes e um plano de
  venda só.
- **Tudo dentro do Fisio:** o Fisio é vertical de fisioterapia (ADR 0437); médico e psicólogo não usam o
  prontuário do COFFITO.
- **Prescritor próprio:** inviável pelo SNCR.
