---
id: resources-js-pages-oficina-auto-vehicles-index-charter
page: /oficina-auto/veiculos
component: resources/js/Pages/OficinaAuto/Vehicles/Index.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-index.md
visual_source: oficina-page.jsx
related_us: [US-OFICINA-001]
owner: wagner
status: live
last_validated: "2026-12-23"
parent_module: OficinaAuto
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0194-correcao-dominio-oficinaauto-martinho-mecanica-pesada
  - 0265-oficina-reparo-erradica-locacao
tier: A
charter_version: 3
---

# Charter — Oficina Auto · Veículos

> **v3 · 2026-12-23.** Forma aprovada pelo [W] no protótipo (`oficina-page.jsx` §Veiculos). Saíram os
> quatro cartões, os filtros por situação do cadastro (sobra da época de locação, ADR 0265), a
> capacidade, a seleção em lote sem ação e o botão desligado "Importar do Office Impresso".

## Mission
Achar o veículo de um cliente pela placa e ver se ele está na oficina e se a revisão venceu.

## Goals
- **Mostrar com contagem**: Todos (padrão), Na oficina agora, Com revisão vencida, Sem próxima revisão.
- **Busca no servidor** por placa (com ou sem hífen), segunda placa, marca e modelo, ou cliente.
- **Tabela** com placa, veículo, cliente, km, última visita, próxima revisão e onde está agora. A linha
  abre a ficha; a placa é o link para quem usa teclado.
- **Novo veículo** para quem pode cadastrar.

## Non-Goals
- NÃO edita nem exclui na lista: isso é da ficha e do cadastro.
- NÃO importa do sistema antigo (é comando de servidor).
- NÃO avisa o cliente da revisão.

## UX targets
- A 1280 px a tabela cabe sem rolagem horizontal da página. No celular cada veículo vira um bloco.
- Filtro e página na URL: recarregar ou mandar o link mostra a mesma lista.

## Automation hooks
- `router.get(..., { only: ['veiculos', 'filters'] })`: a contagem não é refeita a cada filtro.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca dizer que o veículo está na oficina pelo `current_status` do cadastro: vale ter OS aberta.
- Nunca tirar o escopo da empresa das consultas de veículo, OS ou cliente.
- Nunca vocabulário de locação ou caçamba.

## Refs
- [SPEC.md](../../../../../memory/requisitos/OficinaAuto/SPEC.md)
- [ADR 0093 multi-tenant](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
