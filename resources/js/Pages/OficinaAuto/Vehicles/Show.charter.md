---
id: resources-js-pages-oficina-auto-vehicles-show-charter
page: /oficina-auto/veiculos/{id}
component: resources/js/Pages/OficinaAuto/Vehicles/Show.tsx
related_runbook: memory/requisitos/OficinaAuto/RUNBOOK-show.md
visual_source: oficina-page.jsx
related_us: [US-OFICINA-001, US-OFICINA-017]
owner: wagner
status: draft
last_validated: "2026-12-23"
parent_module: OficinaAuto
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0194-correcao-dominio-oficinaauto-martinho-mecanica-pesada
  - 0265-oficina-reparo-erradica-locacao
tier: A
charter_version: 2
---

# Charter — Oficina Auto · Ficha do veículo

> **v2 · 2026-12-23.** Forma aprovada pelo [W] no protótipo (`oficina-page.jsx` §VeiculoFicha). A ficha
> passou a mostrar o valor de cada OS, o que a v1 deixava de fora, só para quem vê ordens de serviço.

## Mission
Responder no balcão "esse caminhão já veio por causa disso?" e "quando é a próxima revisão?".

## Goals
- **Serviços feitos aqui**: todas as OS, da mais nova para a mais antiga, com serviço, data, km, etapa e
  valor. As 8 mais recentes primeiro; o resto a um clique. A linha abre a gaveta `ServiceOrderRichSheet`.
- **Uma ação principal**: com OS aberta, "Ver OS"; sem, "Abrir OS" já com este veículo.
- **Próxima revisão** em km e data, quanto falta ou quanto passou.
- **Dono** e dados do cadastro.

## Non-Goals
- NÃO edita o cadastro aqui: "Editar" leva à tela própria.
- NÃO soma quanto o veículo já gastou.
- NÃO move OS de etapa: isso é da gaveta.

## UX targets
- Histórico à esquerda, dados à direita. No celular, um embaixo do outro.
- Dado que falta aparece como "Não informado", sem sumir.

## Automation hooks
- Mudou algo na gaveta, recarrega só `veiculo`.

## Anti-hooks (o que NUNCA fazer aqui)
- Nunca mandar valor de OS a quem não tem permissão de ver ordens de serviço (nem escondido na resposta). Com a função
  `equipe` ligada, também a quem não tem `oficinaauto.valores.view`.
- Nunca somar o valor no navegador: vem pronto do servidor.
- Nunca vocabulário de locação ou caçamba.

## Refs
- [SPEC.md](../../../../../memory/requisitos/OficinaAuto/SPEC.md)
- [ADR 0093 multi-tenant](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
