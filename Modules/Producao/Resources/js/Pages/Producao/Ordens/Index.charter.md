---
id: modules-producao-pages-producao-ordens-index-charter
page: /producao/ordens
component: Modules/Producao/Resources/js/Pages/Producao/Ordens/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/os-page.jsx
owner: wagner
status: draft
last_validated: "2026-12-21"
parent_module: Producao
related_adrs: [93, 358, 436]
alcance:
  rota: /producao/ordens
  rota_nome: producao.ordens.index
  permission: producao.access
  menu_hook: Modules/Producao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: producao_module
tier: B
charter_version: 1
---

# Page Charter — /producao/ordens (DRAFT · Ordens de Serviço de todas as verticais)

> Decisão [W] 2026-12-21: "Produção: siga o protótipo, Ordens de Serviço e Entregas" — tela geral,
> não aba da Comunicação Visual. Padrão de Tela PT-01 Lista. Forma = `os-page.jsx` (ADR UI-0029).
> Casos: [`Index.casos.md`](Index.casos.md). Mapa de colunas: `Modules/Producao/Services/OrdensDeServico.php`.

## Mission

Ver numa tabela só todas as Ordens de Serviço da empresa, em que etapa cada uma está, de quem é e
quando vence, para saber o que está atrasado sem abrir módulo por módulo.

## Goals — Features (faz)

- Lista as OS por item da Produção (`pcp_ordens`, ADR 0436) e as OS da Comunicação Visual (`comvis_os`) — o mesmo recorte do Quadro.
- Cada linha: número, cliente e contato, produto, etapa (stepper do protótipo + rótulo da fonte), responsável, prazo e valor.
- Abas Abertas · Atrasadas · Todas · por passo; filtro por responsável; busca por cliente, produto ou número.
- Clicar na linha abre a ficha que já existe (`/producao/ordens/{id}` ou `/comunicacao-visual/ordens/{id}`).
- PT-BR em todo label/placeholder/mensagem.

## Non-Goals — Features (NÃO faz)

- ❌ Não lista OS da Oficina nem folhas do Repair: cada uma segue na tela do próprio item do menu (ADR 0436 item 1).
- ❌ Não muda etapa nem cria OS nesta onda: as ações vivem nas fichas e no motor FSM.
- ❌ Não mostra valor para quem não vê venda (`sell.view`).

## Automation Anti-hooks

- ⛔ Nunca ler OS, contato, produto ou usuário de outra empresa: todo join leva `business_id`.
- ⛔ Não criar tabela de OS paralela: a lista é derivada das duas fontes.

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE).
- Lista deferida (`Inertia::defer`), com esqueleto enquanto carrega.

## Refs

- Padrão de Tela: PT-01 Lista · Constituição UI v2: UI-0013 · ADR 0436 (OS por item) · ADR 0093.
