---
id: modules-crm-pages-crm-vendas-index-charter
page: /crm/vendas
component: Modules/Crm/Resources/js/Pages/Crm/Vendas/Index.tsx
related_prototype: n/a (herda PT-04 Dashboard)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-102, US-CRM-108, US-CRM-113]
alcance:
  rota: /crm/vendas
  rota_nome: crm.vendas.index
  permission: crm.funil.ver
  menu_hook: Modules/Crm/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: crm_module
tier: B
charter_version: 1
---

# Page Charter — /crm/vendas (DRAFT · meu dia e números de venda)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Index.casos.md`](Index.casos.md) · SPEC: US-CRM-102, US-CRM-108, US-CRM-113. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Dizer a quem vende o que fazer hoje e, a quem gerencia, se o mês vai fechar.

## Goals — Features (faz)

- Tarefas de hoje e atrasadas, propostas para dar retorno e negócios parados ou sem tarefa, cada um com link.
- Com "Metas e relatórios": vendido, conversão, perdido, meta por pessoa e equipe, previsão e comissão.
- De onde vieram, por que perdemos, tempo em cada etapa, primeiro retorno, indicações e renovações em 60 dias.
- Período escolhido por data. Vendedor vê só o que é dele quando a empresa ligou essa função.

## Non-Goals — Features (NÃO faz)

- ❌ Pagar comissão: só mostra a conta.
- ❌ Mandar aviso ao cliente sobre renovação.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Padrão de Tela: PT-04 Dashboard. Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
