---
id: modules-associacoes-pages-associacoes-lembretes-charter
page: /associacoes/mensalidades/lembretes
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Lembretes.tsx
owner: wagner
related_us: [US-ASSOC-024]
status: draft
last_validated: "2026-12-02"
parent_module: Associacoes
related_prototype: "n/a (canvas aprovado por [W] em 2026-12-02 no artifact Associação: quadro AssocLembretes — fora do prototipo-ui)"
related_adrs: [93, 358, 451, 469, 470]
alcance:
  rota: /associacoes/mensalidades/lembretes
  rota_nome: associacoes.mensalidades.lembretes
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/mensalidades/lembretes (DRAFT · lembretes automáticos)

> Nasce na ADR 0470 (canvas aprovado). Cada associação é uma empresa (D0). Casos: [`Lembretes.casos.md`](Lembretes.casos.md).

## Mission

Deixar configurado quando e como a associada é lembrada da mensalidade e da assembleia.

## Goals — Features (faz)

- Quatro lembretes (3 dias antes, no dia, 7 dias depois, convocação), cada um com ligado/desligado, canal e texto — UC-ASSOCL-00, UC-ASSOCL-01.
- Aviso explícito de que o envio não está ligado — UC-ASSOCL-00.
- Gravar exige `associacoes.editar` — UC-ASSOCL-02.

## Non-Goals — Features (NÃO faz)

- ❌ Enviar mensagens (o canal é lote próprio).

## UX Targets

- Cabe em 1280px sem scroll horizontal; abas do módulo pelo `AssociacaoHeader` (ghosts do DataController); breadcrumb Associação › tela. Só tokens do Design System.

## Refs

- ADR 0470 · ADR 0469 · ADR 0451