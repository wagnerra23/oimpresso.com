---
id: requisitos-educacaofisica-spec
module: EducacaoFisica
version: "0.1.0"
last_updated: "2026-12-01"
owners: [W]
status: rascunho
status_nota: "Planejado pela ADR 0461; todas as US planejadas (MVP todo, Premium backlog); nenhuma construída"
type: spec
scope: "Educação física (exercício para a vida toda e turmas)"
pii: false
us_count: 10
us_list:
  - US-EF-001
  - US-EF-002
  - US-EF-003
  - US-EF-004
  - US-EF-005
  - US-EF-006
  - US-EF-007
  - US-EF-008
  - US-EF-009
  - US-EF-010
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Educação física (exercício para a vida toda e turmas)

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-EF-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba EducacaoFisica.

**Critério de pronto do MVP:** um paciente com alta da fisio entra numa turma, faz check-in por QR Code e tem a dose ajustada pela dor de 24 h.

## 1. User stories — MVP (lote 7, fase 2)

### US-EF-001 · Perfil CREF, plano assinado e termo da Res. CONFEF 542/2024 — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 7 · ADR 0461

**Objetivo:** o educador físico tem perfil com CREF, plano individual assinado e termo de consentimento eletrônico.

**DoD:**
- prescrição a distância vale até 30 dias;
- o sistema aceita CREF e CREFITO para pilates.

### US-EF-002 · Passagem da fisio para o educador físico — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 7 · ADR 0461

**Objetivo:** receber da fisio o resumo de alta, as restrições e o encaminhamento anexado.

**DoD:**
- sem encaminhamento guardado, não há prescrição;
- resumo lido do Fisio pelo Model do dono.

### US-EF-003 · Motor de dose por regra explícita — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 7 · ADR 0461

**Objetivo:** ajustar o volume pela dor de 24 h e pelo Borg, sem IA.

**DoD:**
- dor de 24 h até 2 pontos acima da base e Borg no alvo: volume sobe 10%; piorou: volta um nível;
- é sugestão que o educador físico aprova, com registro.

### US-EF-004 · Bateria de testes com reavaliação — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 7 · ADR 0461

**Objetivo:** aplicar TC6, sentar-levantar 30 s, TUG, Borg e dor antes, depois e em 24 h, com gráfico.

**DoD:**
- aviso de reavaliação a cada 6 a 12 semanas;
- FIQR vem do LinhaCuidado.

### US-EF-005 · Turmas com check-in por QR Code e lista de espera — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 7 · ADR 0461

**Objetivo:** gerir grade, vagas, check-in por QR Code e lista de espera, com retomada pelo WhatsApp depois de faltas.

**DoD:**
- treino e check-in de sintomas no app do Fisio.

## 2. User stories — Premium

### US-EF-006 · Wearables — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** importar frequência cardíaca, passos e sono.

**DoD:**
- consentimento específico.

### US-EF-007 · Painel de adesão por turma e alerta de abandono — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar a adesão por turma e alertar abandono.

**DoD:**
- regra explícita.

### US-EF-008 · Aula ao vivo — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** dar aula ao vivo para a turma.

**DoD:**
- conforme a Res. CONFEF 542/2024.

### US-EF-009 · Câmera com IA só para contar repetições — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** contar repetições e medir amplitude pela câmera.

**DoD:**
- processado no aparelho, sem guardar vídeo;
- sem prometer correção (evita virar dispositivo médico).

### US-EF-010 · Modo rede de estúdios com Wellhub e TotalPass — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** operar em rede de estúdios com Wellhub e TotalPass.

**DoD:**
- sem virar gestão de academia.

