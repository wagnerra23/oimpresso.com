---
page: /juridico
component: resources/js/Pages/Juridico/Index.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /juridico
  rota_nome: juridico.index        # name() da rota — é o que o guard procura
  permission: juridico.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: juridico_module              # superadmin_package
tier: B
related_us: [US-JURIDICO-001, US-JURIDICO-005]
charter_version: 1
---

# Page Charter — Juridico/Index (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013 — herança de padrão, NÃO bespoke), no mesmo molde do
> `TerapiaOcupacional/Index`. Golden do arquétipo: [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser a caixa de casos do advogado da associação: só os casos que o próprio associado autorizou para ele, com o que foi liberado
e o próximo prazo (ADR 0461 · US-JURIDICO-001).

## Goals — Features (faz)

- Lista só os casos com autorização ATIVA para este advogado; revogou, sai da lista
- Mostra o que o associado liberou, a data da autorização e o próximo prazo aberto (destacado perto do vencimento)
- Pede o perfil OAB (número e UF) a quem ainda não tem
- Aviso fixo de que a orientação é do advogado e o sistema não indica, não avalia e não promete resultado
- Menu "Jurídico" no grupo REDE (ADR 0180 · ADR 0462), com pacote e permissão
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Vitrine, ranking, avaliação ou busca de advogados; "fale com um advogado" (OAB)
- ❌ Preço, desconto ou honorários na tela
- ❌ Mostrar caso de outro advogado ou com a autorização revogada

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Caso: [CasoDoAssociado.charter.md](CasoDoAssociado.charter.md) · Autorizações: [Autorizacoes.charter.md](Autorizacoes.charter.md)
- ADR 0461 · ADR 0462 (grupo REDE) · SPEC US-JURIDICO-001
