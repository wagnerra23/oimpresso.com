---
id: requisitos-terapiaocupacional-spec
module: TerapiaOcupacional
version: "0.1.0"
last_updated: "2026-12-01"
owners: [W]
status: rascunho
status_nota: "Planejado pela ADR 0461; todas as US planejadas (MVP todo, Premium backlog); nenhuma construída"
type: spec
scope: "Terapia ocupacional (funcionalidade para o laudo)"
pii: false
us_count: 10
us_list:
  - US-TO-001
  - US-TO-002
  - US-TO-003
  - US-TO-004
  - US-TO-005
  - US-TO-006
  - US-TO-007
  - US-TO-008
  - US-TO-009
  - US-TO-010
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Terapia ocupacional (funcionalidade para o laudo)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-TO-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba TerapiaOcupacional.

**Critério de pronto do MVP:** o WHODAS aplicado em 3 momentos aparece em gráfico e pré-preenche a seção funcional do laudo conjunto com os códigos CIF.

## 1. User stories — MVP (lote 8, fase 2)

### US-TO-001 · Prontuário de TO da Res. COFFITO 415/2012 — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 8 · ADR 0461

**Objetivo:** registrar perfil ocupacional, diagnóstico e prognóstico terapêutico-ocupacional e evolução assinada.

**DoD:**
- guarda de 5 anos;
- evolução assinada.

### US-TO-002 · WHODAS, Barthel e Lawton com gráfico — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 8 · ADR 0461

**Objetivo:** aplicar WHODAS 2.0 (12 e 36 itens), Barthel e Lawton no motor de questionários, com gráfico.

**DoD:**
- registro do WHODAS na OMS feito antes do PR [a conferir];
- domínio público do Barthel e do Lawton confirmado [a conferir].

### US-TO-003 · Mapa CIF que pré-preenche a seção funcional do laudo — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 8 · ADR 0461

**Objetivo:** ligar cada item ao código CIF e pré-preencher a seção funcional do laudo conjunto com a série histórica.

**DoD:**
- autocuidado: Barthel e WHODAS D3; trabalho: WHODAS D5, Lawton e ergonomia; locomoção: WHODAS D2;
- a TO fornece evidência; não calcula a deficiência.

### US-TO-004 · Diário de pacing no app — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 8 · ADR 0461

**Objetivo:** o paciente registra energia e dor de 0 a 10 por período do dia, com cotas.

**DoD:**
- alerta pelo WhatsApp quando um pico de atividade vira queda;
- usa o app do Fisio.

### US-TO-005 · Termo de telessaúde da Res. COFFITO 619/2025 — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 8 · ADR 0461

**Objetivo:** assinar digitalmente o termo de telessaúde.

**DoD:**
- referência à Res. 619/2025, nunca à 516/2020.

## 2. User stories — Premium

### US-TO-006 · COPM por parceria — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** aplicar a COPM oficial por parceria com a COPM Inc.

**DoD:**
- sem cópia do instrumento.

### US-TO-007 · Ergonomia do posto com fotos e carta ao empregador — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** avaliar o posto de trabalho com fotos e gerar carta ao empregador.

**DoD:**
- fotos com consentimento.

### US-TO-008 · Catálogo de tecnologia assistiva — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** registrar indicação e entrega de tecnologia assistiva.

**DoD:**
- registro de entrega.

### US-TO-009 · Rotina semanal com cotas sugeridas pela IA — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** a IA sugere cotas semanais e a TO aprova.

**DoD:**
- sempre sugestão aprovada pela TO.

### US-TO-010 · Painel TO, fisio e psicologia sobre os domínios CIF — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar os mesmos domínios CIF vistos por TO, fisio e psicologia.

**DoD:**
- dados lidos pelo Model de cada módulo dono.

