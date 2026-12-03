---
id: modules-captacao-pages-captacao-projetos-charter
page: /captacao/projetos
component: Modules/Captacao/Resources/js/Pages/Captacao/Projetos.tsx
owner: wagner
status: draft
last_validated: "2026-12-02"
parent_module: Captacao
related_us: [US-CAPT-009]
related_prototype: "n/a (herda PT-01 Lista; não há canvas Cowork da captação — gerada ancorada no Design System)"
related_adrs: [93, 358, 452]
alcance:
  rota: /captacao/projetos
  rota_nome: captacao.projetos
  permission: captacao.access
  menu_hook: Modules/Captacao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: captacao_module
tier: B
charter_version: 1
---

# Page Charter — /captacao/projetos (DRAFT · projetos de captação)

> Nasce na US-CAPT-002 (ADR 0452, onda 2), carimbada do PT-01 Lista por `criar-tela.mjs`.
> Casos: [`Projetos.casos.md`](Projetos.casos.md). Non-Goals e Anti-hooks além dos abaixo são de [W].

## Mission

Saber, para cada projeto de captação, quem propõe, quanto pede, quanto foi aprovado e em que fase está — da ideia à prestação de contas.

## Goals — Features (faz)

- Lista com título, proponente (CNPJ ou "sem CNPJ"), líder, tipo, área, situação com data, valores, período de execução e prazo da prestação de contas; busca e filtro por situação — UC-CAPTP-01.
- Cadastro de grupo ainda sem CNPJ; CNPJ validado quando informado — UC-CAPTP-01, UC-CAPTP-02.
- Líder escolhido entre os contatos da empresa — UC-CAPTP-03.
- Mudança de situação pela lista do ADR 0452 D5, com a data registrada — UC-CAPTP-04.
- Valores formatados em runtime a partir de número — UC-CAPTP-07.
- Lista só da empresa da sessão — UC-CAPTP-05. Gravar exige `captacao.editar` — UC-CAPTP-06.
- Projeto ligado à fonte (edital, lei, emenda), com filtro por fonte — UC-CAPTP-08.
- Cada projeto leva às telas dele: aportes, emendas e prestação de contas, já filtradas — UC-CAPTP-09.
- Chamamento público (MROSC) com instrumento e nº do termo no formulário — UC-CAPTP-10.
- Visões Quadro (por situação), Lista e Prazos; coluna "Próximo prazo" e alerta dos prazos em até 7 dias; progresso por projeto; o título leva à página do projeto — UC-CAPTP-11 (canvas CaptProjetos, ADR 0470).

## Non-Goals — Features (NÃO faz)

- ❌ Aportes e total captado (tela `/captacao/aportes`, US-CAPT-003) e comprovantes com alerta de prazo (onda 4).
- ❌ Ligar o proponente por FK à associação (ADR 0452 D3).
- ❌ FSM canônico de Vendas/OS (ADR 0452 D5).

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Só tokens do Design System; situação em Badge de tom semântico.

## Refs

- ADR 0452 (D3, D5, D8) · PT-01 Lista · UI-0013 · molde: `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx`