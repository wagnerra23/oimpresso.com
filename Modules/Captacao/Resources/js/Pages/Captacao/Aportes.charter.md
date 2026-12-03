---
id: modules-captacao-pages-captacao-aportes-charter
page: /captacao/aportes
component: Modules/Captacao/Resources/js/Pages/Captacao/Aportes.tsx
owner: wagner
status: draft
last_validated: "2026-12-01"
parent_module: Captacao
related_prototype: "n/a (herda PT-01 Lista; não há canvas Cowork da captação — gerada ancorada no Design System)"
related_adrs: [93, 358, 452]
alcance:
  rota: /captacao/aportes
  rota_nome: captacao.aportes
  permission: captacao.access
  menu_hook: Modules/Captacao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: captacao_module
tier: B
charter_version: 1
---

# Page Charter — /captacao/aportes (DRAFT · aportes dos projetos)

> Nasce na US-CAPT-003 (ADR 0452, onda 3), carimbada do PT-01 Lista por `criar-tela.mjs`.
> Casos: [`Aportes.casos.md`](Aportes.casos.md). Non-Goals e Anti-hooks além dos abaixo são de [W].

## Mission

Saber, projeto a projeto, o que já entrou — dinheiro, bens, serviços e horas de voluntário — e quanto falta para o valor aprovado.

## Goals — Features (faz)

- Resumo por projeto: captado contra aprovado, parte em dinheiro e horas de voluntário — UC-CAPTA-06.
- Lista com data, projeto, natureza, fonte, doador e valor; filtro por projeto e natureza — UC-CAPTA-01.
- Lançar aporte em painel lateral; horas de voluntário com horas e descrição — UC-CAPTA-01, UC-CAPTA-02.
- Retirar com motivo em vez de apagar — UC-CAPTA-05.
- Projeto, fonte e doador só da empresa da sessão — UC-CAPTA-03.
- Ver exige `captacao.access`; lançar e retirar exigem `captacao.editar` — UC-CAPTA-04.
- Com `captacao.titulo_no_financeiro` ligado (ligado por [W] em 2026-12-02), aporte em dinheiro vira título a receber pela porta do Financeiro — UC-CAPTA-07, UC-CAPTA-08 (US-CAPT-005).

## Non-Goals — Features (NÃO faz)

- ❌ Escrever ou ler tabela do Financeiro: o título nasce só pela porta `CriaTituloAReceber` (D7).
- ❌ Recibo de doação dedutível (ADR 0452, fora da decisão).
- ❌ Cadastro do voluntário como pessoa (D8): o aporte guarda só horas e descrição.
- ❌ Apagar aporte.

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Só tokens do Design System; valores e datas formatados em runtime.

## Refs

- ADR 0452 (D1, D2, D4, D8) · PT-01 Lista · UI-0013 · molde: `Modules/Captacao/Resources/js/Pages/Captacao/Projetos.tsx`