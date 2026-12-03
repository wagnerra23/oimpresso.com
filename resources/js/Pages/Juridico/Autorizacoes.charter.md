---
page: /juridico/autorizacoes
component: resources/js/Pages/Juridico/Autorizacoes.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /juridico/autorizacoes
  rota_nome: juridico.autorizacoes.index        # name() da rota — é o que o guard procura
  permission: juridico.autorizar      # declarada em DataController::user_permissions
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: juridico_module              # superadmin_package
tier: B
related_us: [US-JURIDICO-002]
charter_version: 1
---

# Page Charter — Juridico/Autorizacoes (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013). Golden do arquétipo:
> [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Registrar a escolha que o próprio associado fez — o advogado, o que ele libera e como autorizou — e revogar quando ele pedir
(ADR 0461 · US-JURIDICO-002 · LGPD art. 7º I e 8º §5º).

## Goals — Features (faz)

- Lista os planos de cuidado no alcance de quem registra (o mesmo do LinhaCuidado), com as autorizações e se estão ativas
- Registra: advogado escolhido (lista alfabética, só nome e OAB), partes liberadas, como o associado autorizou, tipo do caso e a
  confirmação de que a escolha é do associado
- Revoga com motivo opcional; o advogado perde o acesso na próxima requisição
- Lembra que o associado pode baixar o dossiê e levar a qualquer advogado ou à Defensoria

## Non-Goals — Features (NÃO faz)

- ❌ Sugerir, ordenar por mérito, avaliar ou destacar advogado (OAB)
- ❌ Abrir o caso do advogado
- ❌ Apagar autorização

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Autorizacoes.casos.md](Autorizacoes.casos.md) · Caixa: [Index.charter.md](Index.charter.md)
- ADR 0461 · SPEC US-JURIDICO-002
