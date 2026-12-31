---
id: resources-js-pages-relatorios-atendentes-index-charter
page: /reports/service-staff-report
component: resources/js/Pages/Relatorios/Atendentes/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/relatorios-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-31"
parent_module: Relatorios
related_adrs: [93, 104, 358]
related_us: [US-REL-002]
tier: A
charter_version: 1
mwart_pattern_reuse:
  blueprint_cowork: "prototipo-ui/cowork/Wagner/relatorios-page.jsx"
  blueprint_screenshot_approval: "pendente [W]"
  derived_screens: [Relatorios/Atendentes]
  divergence_from_blueprint: "tela própria em vez de aba (hub D2 pendente)"
related_runbook: memory/requisitos/Relatorios/RUNBOOK-atendentes.md
---

# Page Charter — /reports/service-staff-report (DRAFT)

> Draft · responde no endereço de sempre ([W] 2026-12-25 "Começar agora"); a Blade só com `?classico=1` · casos: [`Index.casos.md`](./Index.casos.md).

## Mission

Mostrar quanto cada atendente vendeu no período, pedido a pedido.

## Goals

- Uma linha por venda com atendente, 25 por página, da mais nova para a mais antiga.
- Total e número de vendas por atendente, em todas as páginas.
- As duas leituras da clássica, Pedidos e Itens dos pedidos, uma a um clique da outra, com os mesmos filtros.
- Arquivo e impressão.

## Non-Goals

- ❌ Calcular, somar ou arredondar valor na tela.

## Regras

| # | Regra | Onde |
|---|---|---|
| R1 | Ver exige `sales_representative.view`, a mesma da Blade | `ReportController::getServiceStaffReport` |
| R2 | Só vendas finalizadas do negócio da sessão e das lojas permitidas | `telaAtendentes` |
| R3 | Quem na lista de Vendas só vê as próprias vê só as próprias aqui | `Transaction::queAListaMostraPara` |
| R4 | Sem nenhuma permissão que abre a lista de Vendas, a tela abre com o aviso e o arquivo é 403 | `Transaction::ABRE_A_LISTA` |

## Refs

RUNBOOK: [`RUNBOOK-atendentes.md`](../../../../../memory/requisitos/Relatorios/RUNBOOK-atendentes.md) · ADR 0093 · ADR 0104 · ADR 0358.
