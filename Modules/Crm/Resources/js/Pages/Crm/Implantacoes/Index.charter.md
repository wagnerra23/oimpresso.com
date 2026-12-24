---
id: modules-crm-pages-crm-implantacoes-index-charter
page: /crm/implantacoes
component: Modules/Crm/Resources/js/Pages/Crm/Implantacoes/Index.tsx
related_prototype: n/a (herda PT-01 Lista (cartões))
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Crm
related_adrs: [93, 441]
related_us: [US-CRM-109]
alcance:
  rota: /crm/implantacoes
  rota_nome: crm.implantacoes.index
  permission: crm.implantacao.ver
  menu_hook: Modules/Crm/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: crm_module
tier: B
charter_version: 1
---

# Page Charter — /crm/implantacoes (DRAFT · implantações)

> **Status:** draft. Nasce da lista de casos de venda e implantação da empresa de software (2026-12-24).
> Casos: [`Index.casos.md`](Index.casos.md) · SPEC: US-CRM-109. Vai a `live` com a imagem da tela aprovada por [W].

## Mission

Mostrar todas as implantações, de quem é a vez e o que atrasou por nossa conta.

## Goals — Features (faz)

- Indicadores que filtram: abertas, esperando a equipe, esperando o cliente e atrasadas.
- Contatos, treinos, reuniões e riscos da semana.
- Cartão com andamento, próxima tarefa, prazo e atraso; atraso do cliente aparece separado do nosso.
- Criar implantação com a lista de tarefas do ramo; mês cheio avisa antes.

## Non-Goals — Features (NÃO faz)

- ❌ Cobrar o cliente sozinha.
- ❌ Editar tarefa por aqui: é na ficha.

## UX Targets

- Cabe em 1280px sem rolar a página para o lado; no celular, uma coluna só.
- Todo campo tem rótulo; botão desativado diz o que falta; erro do servidor aparece no campo ou em aviso.
- Função desligada na empresa: a rota responde 404 e o item some do menu.

## Refs

- Padrão de Tela: PT-01 Lista (cartões). Peças: `Crm/_components/CrmBlocos.tsx` e `Crm/_components/vendas.tsx`.
- Constituição UI v2: UI-0013.
