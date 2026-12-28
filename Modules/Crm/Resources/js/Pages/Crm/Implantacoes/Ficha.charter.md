---
id: modules-crm-pages-crm-implantacoes-ficha-charter
page: /crm/implantacoes/{id}
component: Modules/Crm/Resources/js/Pages/Crm/Implantacoes/Ficha.tsx
related_prototype: n/a (herda PT-03 Detalhe)
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-109, US-CRM-110, US-CRM-111]
alcance:
  rota: /crm/implantacoes/{id}
  rota_nome: crm.implantacoes.show
  permission: crm.implantacao.ver
  menu_hook: Modules/Crm/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: crm_module
tier: B
charter_version: 1
---

# Page Charter — /crm/implantacoes/{id} (DRAFT · ficha da implantação)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Ficha.casos.md`](Ficha.casos.md) · SPEC: US-CRM-109, US-CRM-110, US-CRM-111. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Levar o cliente do contrato ao uso de verdade, com cada tarefa, treino e risco com dono e data.

## Goals — Features (faz)

- Tarefas por fase, travadas até a anterior terminar, com prazo em dias úteis que se refaz sozinho.
- Pausar por conta do cliente empurra o prazo; por nossa conta, não.
- Treinos com quem participou, horas gastas contra as vendidas, riscos, satisfação, pedido de saída e aceite por fase.
- Link para o cliente acompanhar e, nos primeiros 90 dias, os contatos já marcados.
- Na empresa que opera o sistema: se o cliente está usando, com os motivos.

## Non-Goals — Features (NÃO faz)

- ❌ Mandar mensagem ao cliente.
- ❌ Mexer em dado da empresa do cliente: só lê contagens de uso.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Padrão de Tela: PT-03 Detalhe. Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
