---
id: requisitos-linhacuidado-spec
module: LinhaCuidado
version: "0.1.0"
last_updated: "2026-12-01"
owners: [W]
status: rascunho
status_nota: "Planejado pela ADR 0461; todas as US planejadas (MVP todo, Premium backlog); nenhuma construída"
type: spec
scope: "Linha de cuidado (núcleo multiprofissional)"
pii: false
us_count: 15
us_list:
  - US-LC-001
  - US-LC-002
  - US-LC-003
  - US-LC-004
  - US-LC-005
  - US-LC-006
  - US-LC-007
  - US-LC-008
  - US-LC-009
  - US-LC-010
  - US-LC-011
  - US-LC-012
  - US-LC-013
  - US-LC-014
  - US-LC-015
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Linha de cuidado (núcleo multiprofissional)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-LC-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba LinhaCuidado.

**Critério de pronto do MVP:** um paciente com fibromialgia tem plano com metas de 3 profissionais, responde o FIQR nos marcos pelo app e a equipe vê a evolução num gráfico único.

## 1. User stories — MVP (lote 1, fase 1)

### US-LC-001 · Modelo da linha de cuidado sobre o NucleoPaciente (CarePlan, CareTeam, Goal) — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** existir LinhaCuidado, PlanoCuidado, EquipeCuidado e Meta no modelo FHIR CarePlan/CareTeam/Goal, apontando para o paciente do NucleoPaciente.

**DoD:**
- fibromialgia cadastrada como a 1ª linha de cuidado;
- paciente e cuidador entram na equipe como participantes;
- nenhuma tabela de prontuário de profissão neste módulo;
- isolamento por empresa provado no tenant de teste (ADR 0093).

### US-LC-002 · Papéis por conselho e coordenador do caso — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** dar a cada membro da equipe um papel ligado ao conselho (CRM, CREFITO, CRP, CRN, CREF, CRESS) e um coordenador do caso.

**DoD:**
- papel guarda conselho e número de registro;
- acesso por conselho e por papel: cada módulo de profissão decide quem escreve;
- todo acesso ao caso fica em log.

### US-LC-003 · Instrumentos comuns nos marcos basal, 4, 8 e 12 semanas — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** aplicar pelo app os instrumentos comuns da linha: triagem ACR 2016 (WPI e SSS), FIQR, FSQ, PGIC e EVA.

**DoD:**
- marcos basal, 4, 8 e 12 semanas com lembrete;
- a tela da triagem diz "escore calculado", nunca "diagnóstico" (RDC 657/2022);
- os questionários comuns saem do Fisio e passam a morar aqui (ver US-FISIO-084);
- licença do FIQR e do FSQ confirmada antes do PR [a conferir].

### US-LC-004 · Plano compartilhado com metas e responsáveis — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** montar o plano de cuidado com metas que têm dono e prazo, vistas por toda a equipe.

**DoD:**
- cada meta tem responsável, prazo e situação;
- metas de pelo menos 3 profissionais no mesmo plano.

### US-LC-005 · Painel de evolução e linha do tempo da equipe — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** mostrar num gráfico único a evolução dos instrumentos comuns e, na linha do tempo, as evoluções publicadas pelos módulos.

**DoD:**
- gráfico único com FIQR, PGIC e EVA por marco;
- linha do tempo só com o que cada profissional publicou.

### US-LC-006 · Evolução publicada e consentimento LGPD — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** receber dos módulos de profissão só o resumo que o profissional liberou, com consentimento do paciente e log de acesso.

**DoD:**
- o LinhaCuidado nunca lê o prontuário de outro módulo: recebe o resumo pelo Model do módulo dono;
- consentimento LGPD registrado antes de compartilhar com a equipe;
- log de todo acesso.

### US-LC-007 · Mural de discussão de caso — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** dar à equipe um mural para discutir o caso, sem conteúdo sigiloso de profissão.

**DoD:**
- mensagens ligadas ao paciente e ao plano;
- aviso na tela para não copiar registro sigiloso no mural.

### US-LC-008 · Painel da carteira com alerta de abandono — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** mostrar o FIQR de todos os pacientes da linha e alertar quem parou de responder.

**DoD:**
- lista da carteira com último FIQR e marco;
- alerta de abandono por regra explícita.

### US-LC-009 · Trilha educativa de neurociência da dor — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 1 · ADR 0461

**Objetivo:** oferecer no app uma trilha curta de educação em dor para o paciente.

**DoD:**
- conteúdo educativo, sem promessa de tratamento;
- progresso da trilha visível para a equipe.

## 2. User stories — Premium

### US-LC-010 · Grupos com presença — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** registrar grupos terapêuticos com presença por paciente.

**DoD:**
- presença por sessão e por paciente.

### US-LC-011 · Teleconsulta da linha de cuidado — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** atender a distância dentro da linha, respeitando a norma de cada conselho.

**DoD:**
- cada módulo aplica a sua norma de teleatendimento.

### US-LC-012 · Painel do gestor para as equipes de reabilitação do SUS — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** dar ao gestor indicadores das equipes: melhora no FIQR, adesão e altas.

**DoD:**
- indicadores por equipe e por período;
- sem dado identificável no painel do gestor.

### US-LC-013 · Envio do Registro de Atendimento Clínico à RNDS — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** enviar o atendimento à RNDS em FHIR (fase 3).

**DoD:**
- depende do credenciamento como integrador (ADR 0457, onda 5).

### US-LC-014 · Programa ACT próprio de 12 semanas — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** oferecer um programa próprio de ACT de 12 semanas.

**DoD:**
- promessa de tratamento exige registro e ensaio clínico: fica para a fase 3 (RDC 657/2022).

### US-LC-015 · Estudo de vida real e pesquisa anônima para associações — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** gerar dados anônimos de desfecho para pesquisa e para as associações.

**DoD:**
- só dado anonimizado;
- consentimento específico para pesquisa.

