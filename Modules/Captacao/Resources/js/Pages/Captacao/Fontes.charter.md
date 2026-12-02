---
id: modules-captacao-pages-captacao-fontes-charter
page: /captacao/fontes
component: Modules/Captacao/Resources/js/Pages/Captacao/Fontes.tsx
owner: wagner
status: draft
last_validated: "2026-12-01"
parent_module: Captacao
related_prototype: "n/a (herda PT-01 Lista; não há canvas Cowork da captação — gerada ancorada no Design System)"
related_adrs: [93, 358, 452]
alcance:
  rota: /captacao/fontes
  rota_nome: captacao.fontes
  permission: captacao.access
  menu_hook: Modules/Captacao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: captacao_module
tier: B
charter_version: 1
---

# Page Charter — /captacao/fontes (DRAFT · fontes de recurso)

> Nasce na US-CAPT-002 (ADR 0452, onda 2), carimbada do PT-01 Lista por `criar-tela.mjs`.
> Casos: [`Fontes.casos.md`](Fontes.casos.md). Non-Goals e Anti-hooks além dos abaixo são de [W].

## Mission

Ter num lugar só de onde o recurso pode vir — edital, lei de incentivo, emenda parlamentar, convênio SUS, fundo, doação, parceria ou voluntariado — e até quando dá para se inscrever.

## Goals — Features (faz)

- Lista com nome, órgão, tipo, nº do edital, prazo de inscrição e situação; busca e filtro por tipo — UC-CAPTF-01.
- Prazo perto do fim (até 15 dias) em destaque; prazo passado como encerrado.
- Cadastro e edição em painel lateral; emenda parlamentar é um tipo de fonte — UC-CAPTF-01, UC-CAPTF-04.
- Desativar em vez de apagar — UC-CAPTF-04.
- Lista só da empresa da sessão — UC-CAPTF-02.
- Ver exige `captacao.access`; cadastrar e editar exigem `captacao.editar` — UC-CAPTF-03.
- Cada fonte mostra os projetos, aportes e emendas ligados, com link para eles — UC-CAPTF-05.

## Non-Goals — Features (NÃO faz)

- ❌ Acompanhar a emenda até o pagamento (deputado, indicação, SIGEF/SC Transferências) — é a tela `/captacao/emendas` (US-CAPT-006).
- ❌ Apagar fonte: os aportes da onda 3 apontam para ela.
- ❌ Inscrever o projeto no sistema do órgão (ADR 0452, fora da decisão).

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Só tokens do Design System; valores e datas formatados em runtime.

## Refs

- ADR 0452 (D1, D2, D4) · PT-01 Lista · UI-0013 · molde: `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx`