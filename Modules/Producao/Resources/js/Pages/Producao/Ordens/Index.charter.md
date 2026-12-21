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

> Decisão [W] 2026-12-21: uma lista só de Ordens de Serviço para qualquer ramo (gráfica, oficina,
> assistência), lendo TODAS as fontes de OS; a diferença entre ramos mora no fluxo que a empresa escolheu
> (ADR 0435), não em tela por vertical. Padrão de Tela PT-01 Lista. Forma = `os-page.jsx` (ADR UI-0029).
> Casos: [`Index.casos.md`](Index.casos.md). Leitura: `Modules/Producao/Services/OrdensDeServico.php`.

## Mission

Ver numa tabela só todas as Ordens de Serviço da empresa, em que etapa cada uma está, de quem é e
quando vence, para saber o que está atrasado sem abrir módulo por módulo.

## Goals — Features (faz)

- Lê as 4 fontes de OS, sem mover dado: Oficina (`service_orders`), Assistência técnica (`repair_job_sheets`),
  Comunicação Visual (`comvis_os`) e OS por item da Produção (`pcp_ordens`, ADR 0436).
- Cada fonte só entra para quem passa no gate do módulo dono (pacote + permissão); no Repair, quem só vê as
  fichas atribuídas vê só as suas.
- A etapa vem do processo de cada documento: FSM da OS quando ela anda no fluxo; roteiro do PCP na OS por item
  (situação FSM como subtítulo); senão o estado próprio da fonte. Nunca passos fixos na tela.
- Filtro de tipo de OS só quando a pessoa vê mais de uma fonte.
- Cada linha: número, cliente e contato, descrição (veículo, aparelho ou produto), etapa, responsável, prazo e valor.
- Abas Abertas · Atrasadas · Todas; filtro por responsável; busca por cliente, descrição ou número.
- Clicar na linha abre a ficha que já existe no módulo dono.
- PT-BR em todo label/placeholder/mensagem.

## Non-Goals — Features (NÃO faz)

- ❌ Não substitui o Quadro da Oficina nem as abas da CV e do Repair: elas seguem até a tela geral ser ligada.
- ❌ Não lê `cv_ordens_producao`: não tem tela nem ação, e não tem linha em produção (medido 2026-12-21).
- ❌ Não muda etapa nem cria OS nesta onda: as ações vivem nas fichas e no motor FSM.
- ❌ Não mostra valor para quem não vê venda (`sell.view`).

## Automation Anti-hooks

- ⛔ Nunca ler OS, contato, produto, veículo ou usuário de outra empresa: todo join leva `business_id`.
- ⛔ Não criar tabela de OS paralela nem migrar OS de uma fonte para outra: a lista é derivada.
- ⛔ Não fixar etapas por ramo na tela.

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE).
- Lista deferida (`Inertia::defer`), com esqueleto enquanto carrega e estado de erro com "Tentar de novo".
- Forma do `OsListPage` (`os-page.jsx`), classes `os-*` do `resources/css/cowork-os-bundle.css` (cópia inteira).

## Refs

- Padrão de Tela: PT-01 Lista · Constituição UI v2: UI-0013 · ADR 0435 (fluxos) · ADR 0436 (OS por item) · ADR 0093.
