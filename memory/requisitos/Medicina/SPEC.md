---
id: requisitos-medicina-spec
module: Medicina
version: "0.1.0"
last_updated: "2026-12-01"
owners: [W]
status: rascunho
status_nota: "Planejado pela ADR 0461; todas as US planejadas (MVP todo, Premium backlog); nenhuma construída"
type: spec
scope: "Medicina (prontuário médico da linha de cuidado)"
pii: false
us_count: 13
us_list:
  - US-MED-001
  - US-MED-002
  - US-MED-003
  - US-MED-004
  - US-MED-005
  - US-MED-006
  - US-MED-007
  - US-MED-008
  - US-MED-009
  - US-MED-010
  - US-MED-011
  - US-MED-012
  - US-MED-013
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Medicina (prontuário médico da linha de cuidado)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-MED-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba Medicina.

**Critério de pronto do MVP:** o médico atende, receita pela Memed, calcula o ACR 2016 e emite o laudo assinado que entra no laudo biopsicossocial.

## 1. User stories — MVP (lote 2, fase 1)

### US-MED-001 · Prontuário SOAP com CID-10, alergias e medicamentos em uso — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** o médico registra a consulta em SOAP, com CID-10 (M79.7 favorito), alergias e medicamentos em uso.

**DoD:**
- registro sem exclusão, com adendo;
- guarda de 20 anos (CFM 1.821/2007).

### US-MED-002 · Receita pela Memed embutida — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** receitar pela Memed dentro do prontuário, sem prescritor próprio.

**DoD:**
- antes de integrar, confirmar se a Memed cobre a receita de controle especial pelo SNCR (RDC 1.000/2025) [a conferir];
- nenhum cálculo de dose no oimpresso.

### US-MED-003 · Escores calculados com gráfico — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** calcular WPI e SSS (ACR 2016), FIQR, PHQ-9, GAD-7 e ISI e mostrar a evolução.

**DoD:**
- a tela diz "escore calculado", nunca "diagnóstico" (RDC 657/2022);
- os instrumentos comuns vêm do LinhaCuidado.

### US-MED-004 · Laudo médico da Lei 15.176 com ICP-Brasil — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** emitir o laudo médico (CID, critérios, escores, limitações funcionais) assinado, que entra como seção do laudo biopsicossocial.

**DoD:**
- assinatura ICP-Brasil verificável no validador do ITI, com QR (CFM 2.299/2021);
- o ServicoSocial lê o laudo pelo Model deste módulo.

### US-MED-005 · Permissões: só CRM escreve e nota de psiquiatria restrita — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** garantir que só médico escreve no prontuário e que nota de psiquiatria fica restrita a médicos.

**DoD:**
- fisio e demais papéis não leem nota de psiquiatria (teste de acesso);
- publica no LinhaCuidado só o resumo que o médico liberar.

### US-MED-006 · Kit de exames de diagnóstico diferencial e encaminhamento interno — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** pedir o kit de exames (hemograma, VHS/PCR, TSH, CPK, FAN, vitamina D, B12, ferritina) e encaminhar para a equipe.

**DoD:**
- pedido de exames e encaminhamento assinados com ICP-Brasil.

### US-MED-007 · Atestado e documentos com QR do ITI — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 2 · ADR 0461

**Objetivo:** emitir atestado e pedido de exames com ICP-Brasil e QR do ITI.

**DoD:**
- QR do ITI em todo documento médico.

## 2. User stories — Premium

### US-MED-008 · Painel longitudinal da equipe — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar ao médico FIQR, sono, humor, adesão e dor ao longo do tempo.

**DoD:**
- dados vêm do LinhaCuidado e dos módulos donos pelo Model.

### US-MED-009 · Telemedicina — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** atender a distância conforme a CFM 2.314/2022.

**DoD:**
- termo e registro conforme a resolução.

### US-MED-010 · Nota escrita por IA como rascunho — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** a IA propõe a nota da consulta e o médico revisa.

**DoD:**
- sempre rascunho; nada vai ao prontuário sem o médico aceitar.

### US-MED-011 · Alerta de baixa adesão ao exercício — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** avisar o médico quando o paciente para de fazer o exercício prescrito.

**DoD:**
- regra explícita sobre o check-in do app do Fisio.

### US-MED-012 · Relatório de desfechos para operadoras — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** gerar relatório de desfecho por paciente para operadoras.

**DoD:**
- só com consentimento do paciente.

### US-MED-013 · Integração RNDS/FHIR — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** enviar o atendimento médico à RNDS (fase 3).

**DoD:**
- depende da US do LinhaCuidado de envio à RNDS.

