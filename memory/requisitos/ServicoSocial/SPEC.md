---
id: requisitos-servicosocial-spec
module: ServicoSocial
version: "0.1.0"
last_updated: "2026-12-01"
owners: [W]
status: rascunho
status_nota: "Planejado pela ADR 0461; todas as US planejadas (MVP todo, Premium backlog); nenhuma construída"
type: spec
scope: "Serviço social e laudo biopsicossocial conjunto"
pii: false
us_count: 9
us_list:
  - US-SS-001
  - US-SS-002
  - US-SS-003
  - US-SS-004
  - US-SS-005
  - US-SS-006
  - US-SS-007
  - US-SS-008
  - US-SS-009
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
---

# Especificação funcional — Serviço social e laudo biopsicossocial conjunto

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-SS-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba ServicoSocial.

**Critério de pronto do MVP:** uma associação monta o laudo de um paciente com 4 seções assinadas por 4 profissionais e gera o dossiê para a carteira da FCEE.

## 1. User stories — MVP (lote 5, fase 1)

### US-SS-001 · Compartimento sigiloso do assistente social — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 5 · ADR 0461

**Objetivo:** guardar o material sigiloso só para assistentes sociais, com auditoria e transferência formal no desligamento.

**DoD:**
- teste de acesso: nenhum outro papel lê;
- transferência formal registrada (Res. CFESS 556/2009).

### US-SS-002 · Estudo social e parecer social no padrão CFESS — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 5 · ADR 0461

**Objetivo:** oferecer os modelos de estudo social e de parecer social.

**DoD:**
- assinados com ICP-Brasil.

### US-SS-003 · Laudo biopsicossocial conjunto em seções — **P0**

**Implementado em:** _pendente_

> owner: — · priority: p0 · status: todo · type: story · fase: MVP · lote: 5 · ADR 0461

**Objetivo:** montar o laudo com seções de médico, assistente social, psicólogo, fisio e TO, cada uma travada para os demais e assinada com ICP-Brasil.

**DoD:**
- a conclusão só sai com todas as assinaturas;
- cada seção é lida do módulo dono pelo Model dele;
- substitui o laudo SES-SC atual do Fisio (ver US-FISIO-084);
- formato da Lei 15.176/2025.

### US-SS-004 · Checklist de direitos com encaminhamentos — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 5 · ADR 0461

**Objetivo:** aplicar regras simples (BPC, aposentadoria PcD da LC 142, isenções, cotas, passe livre, carteira FCEE) que geram encaminhamentos à rede com status e retorno.

**DoD:**
- regra explícita e versionada;
- encaminhamento com status e retorno.

### US-SS-005 · Ficha socioeconômica compatível com o CadÚnico — **P1**

**Implementado em:** _pendente_

> owner: — · priority: p1 · status: todo · type: story · fase: MVP · lote: 5 · ADR 0461

**Objetivo:** registrar a ficha socioeconômica por importação manual da folha resumo do CadÚnico.

**DoD:**
- sem integração automática (não há API).

## 2. User stories — Premium

### US-SS-006 · IFBr-M digital com dois avaliadores — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** aplicar o IFBr-M com dois avaliadores que não se veem, prazo de 10 dias, tela de consenso e pontuação automática.

**DoD:**
- pontuação configurável e versionada;
- sai como "subsídio técnico" enquanto não houver decreto.

### US-SS-007 · Simulador do grau da LC 142 — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** simular o grau de deficiência para a aposentadoria PcD.

**DoD:**
- resultado marcado como simulação.

### US-SS-008 · Dossiê para FCEE, INSS e Defensoria — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** gerar o dossiê pronto para FCEE, INSS e Defensoria.

**DoD:**
- confirmar se a FCEE e o INSS aceitam laudo de entidade [a conferir].

### US-SS-009 · Painel anônimo de funcionalidade para a associação — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar à associação a funcionalidade dos associados de forma anônima.

**DoD:**
- sem dado identificável.

