---
id: resources-js-pages-oficina-auto-service-orders-index-charter
page: /oficina-auto/ordens-servico
component: resources/js/Pages/OficinaAuto/ServiceOrders/Index.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-index.md
visual_source: oficina-page.jsx
related_us: [US-OFICINA-004]
owner: wagner
status: draft
last_validated: "2026-12-22"
parent_module: OficinaAuto
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0143-fsm-pipeline-live-prod-marco-2026-05-12
  - 0265-oficina-reparo-erradica-locacao
tier: A
charter_version: 1
---

# Charter — Oficina Auto · Ordens de serviço

> **v1 · 2026-12-22.** Forma aprovada pelo [W] no protótipo (`oficina-page.jsx` §Ordens). Até aqui
> esta rota abria o Pátio; a visão Lista do Pátio saiu no mesmo PR.

## Mission
Achar qualquer OS da oficina, inclusive as já entregues, e ver em que pé ela está e quanto soma.

## Goals
- **Situação com contagem**: Abertas (padrão), Atrasadas, A receber, Entregues, Todas.
- **Busca no servidor** por placa, veículo, cliente, serviço ou número, a mesma do Pátio.
- **Mecânico** como filtro, só com quem já teve OS.
- **Tabela** com OS, veículo, serviço, cliente, etapa, prazo, mecânico e total. A linha abre a mesma
  gaveta do Pátio (`ServiceOrderRichSheet`).
- **Total do filtro inteiro** no rodapé, não só da página. É a soma dos itens não excluídos, a mesma
  definição de `ServiceOrder::total_items`.
- **Mesma regra do Pátio** para atrasada e a receber.

## Non-Goals
- NÃO move OS de etapa pela tabela: isso é do Pátio e da gaveta.
- NÃO mostra "A receber" a quem não tem permissão de contas a receber.

## UX targets
- A 1280 px a tabela cabe sem rolagem horizontal da página. No celular cada OS vira um bloco.
- Filtro e página na URL: recarregar ou mandar o link mostra a mesma lista.

## Automation hooks
- `router.get(..., { only: ['ordens', 'filters'] })`: a contagem só é refeita quando a OS muda.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca somar o total no navegador: a página traz 25 linhas.
- Nunca tirar o escopo da empresa das consultas de OS, item ou etapa.
- Nunca vocabulário de locação ou caçamba.
