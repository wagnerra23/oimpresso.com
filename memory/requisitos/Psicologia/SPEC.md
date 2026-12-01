---
id: requisitos-psicologia-spec
module: Psicologia
version: "0.1.0"
last_updated: "2026-12-01"
owners: [W]
status: rascunho
status_nota: "Planejado pela ADR 0461; todas as US planejadas (MVP todo, Premium backlog); nenhuma construída"
type: spec
scope: "Psicologia (prontuário psicológico com sigilo em dois níveis)"
pii: false
us_count: 10
us_list:
  - US-PSI-001
  - US-PSI-002
  - US-PSI-003
  - US-PSI-004
  - US-PSI-005
  - US-PSI-006
  - US-PSI-007
  - US-PSI-008
  - US-PSI-009
  - US-PSI-010
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Psicologia (prontuário psicológico com sigilo em dois níveis)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-PSI-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba Psicologia.

**Critério de pronto do MVP:** a equipe vê só a evolução publicada, e um teste de acesso prova que nenhum outro papel lê o registro privado.

## 1. User stories — MVP (lote 3, fase 1)

### US-PSI-001 · Registro privado só do psicólogo — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 3 · ADR 0461

**Objetivo:** guardar o registro privado que só o autor e os psicólogos que ele autorizar leem, nem o dono da clínica.

**DoD:**
- teste de acesso prova que nenhum outro papel (inclusive administrador) lê o registro;
- log de todo acesso;
- criptografia por tenant.

### US-PSI-002 · Evolução para a equipe publicada pelo psicólogo — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 3 · ADR 0461

**Objetivo:** o psicólogo escreve e publica uma evolução curta para a equipe.

**DoD:**
- o resumo nunca é gerado automaticamente a partir do registro privado;
- o LinhaCuidado recebe só o que foi publicado.

### US-PSI-003 · Prontuário no formato da Res. CFP 001/2009 — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 3 · ADR 0461

**Objetivo:** registrar no formato da Res. 001/2009, sem exclusão e com exportação para o paciente.

**DoD:**
- guarda mínima de 5 anos;
- exportação para o paciente.

### US-PSI-004 · Escalas com gráfico e alerta restrito — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 3 · ADR 0461

**Objetivo:** aplicar PHQ-9, GAD-7, catastrofização da dor e HADS no app, com gráfico.

**DoD:**
- item 9 do PHQ-9 positivo avisa só o psicólogo;
- licença do HADS e da escala de sono confirmada antes do PR [a conferir];
- nenhum teste restrito do SATEPSI.

### US-PSI-005 · Documentos da Res. CFP 06/2019 com ICP-Brasil — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 3 · ADR 0461

**Objetivo:** emitir declaração, atestado psicológico, relatório, relatório multiprofissional, laudo e parecer.

**DoD:**
- declaração com trava contra citar sintomas;
- o modelo de atestado médico não é reaproveitado.

## 2. User stories — Premium

### US-PSI-006 · Grupos de TCC e ACT com registro individual — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** conduzir grupos de 8 a 10 sessões com presença, registro individual e psicoeducação no app.

**DoD:**
- registro individual por participante.

### US-PSI-007 · Diário de humor e sono ao lado da dor — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** o paciente registra humor e sono no app, ao lado do check-in de dor.

**DoD:**
- usa o app do Fisio.

### US-PSI-008 · Bloco psicológico do laudo biopsicossocial — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** preencher a seção do psicólogo no laudo conjunto do ServicoSocial.

**DoD:**
- a seção é travada para os demais e assinada só pelo psicólogo.

### US-PSI-009 · Teleconsulta conforme a Res. CFP 09/2024 — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** atender a distância conforme a Res. 09/2024.

**DoD:**
- registro conforme a resolução.

### US-PSI-010 · Resumo de sessão por IA com consentimento — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** a IA resume a sessão só com consentimento, sem guardar gravação.

**DoD:**
- sem gravação guardada;
- o psicólogo revisa antes de salvar.

