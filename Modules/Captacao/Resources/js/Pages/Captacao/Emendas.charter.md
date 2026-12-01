---
id: modules-captacao-pages-captacao-emendas-charter
page: /captacao/emendas
component: Modules/Captacao/Resources/js/Pages/Captacao/Emendas.tsx
owner: wagner
status: draft
last_validated: "2026-12-01"
parent_module: Captacao
related_prototype: "n/a (herda PT-01 Lista; não há canvas Cowork da captação — gerada ancorada no Design System)"
related_adrs: [93, 358, 452]
alcance:
  rota: /captacao/emendas
  rota_nome: captacao.emendas
  permission: captacao.access
  menu_hook: Modules/Captacao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: captacao_module
tier: B
charter_version: 1
---

# Page Charter — /captacao/emendas (DRAFT · emendas parlamentares)

> Nasce na US-CAPT-006 (ADR 0452 + decisão [W] de 2026-12-01 no SPEC), carimbada do PT-01 Lista por `criar-tela.mjs`.
> Casos: [`Emendas.casos.md`](Emendas.casos.md). Non-Goals e Anti-hooks além dos abaixo são de [W].

## Mission

Acompanhar cada emenda parlamentar da indicação do deputado até o pagamento e a prestação de contas, sem perder prazo de pendência no SIGEF/SC Transferências.

## Goals — Features (faz)

- Lista com número e ano, deputado, beneficiária, valor indicado e pago, situação com data, cadastro no SIGEF e prazos; busca e filtro por situação — UC-CAPTE-01.
- Cadastro e edição em painel lateral; beneficiária município ou entidade, com CNPJ validado — UC-CAPTE-01, UC-CAPTE-02.
- Situação da indicação à prestação de contas, pedindo o nº do SIGEF e o valor pago na hora certa — UC-CAPTE-03.
- Pendências do órgão com prazo, vencido ou perto em destaque, resolvidas sem apagar — UC-CAPTE-04.
- Lista só da empresa da sessão — UC-CAPTE-05.
- Ver exige `captacao.access`; gravar exige `captacao.editar` — UC-CAPTE-06.

## Non-Goals — Features (NÃO faz)

- ❌ Enviar nada ao SIGEF/SC Transferências: o cadastro continua no sistema do Estado (ADR 0452, fora da decisão).
- ❌ Histórico de cada mudança, gabinete como contato e emenda paga virando aporte — US-CAPT-007, planejada.
- ❌ Apagar emenda ou pendência.

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Só tokens do Design System; valores e datas formatados em runtime.

## Refs

- ADR 0452 (D1, D2, D3) e SPEC US-CAPT-006 · PT-01 Lista · UI-0013 · molde: `Modules/Captacao/Resources/js/Pages/Captacao/Projetos.tsx`