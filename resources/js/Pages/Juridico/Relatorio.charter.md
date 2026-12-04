---
page: /juridico/relatorio
component: resources/js/Pages/Juridico/Relatorio.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /juridico/relatorio
  rota_nome: juridico.relatorio.index        # name() da rota — é o que o guard procura
  permission: juridico.autorizar      # declarada em DataController::user_permissions
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: juridico_module              # superadmin_package
tier: B
related_us: [US-JURIDICO-008]
charter_version: 1
---

# Page Charter — Juridico/Relatorio (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013). Golden do arquétipo:
> [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Dar à associação o retrato do Jurídico — casos abertos, deferidos e negados por tipo — sem identificar ninguém
(ADR 0461 · US-JURIDICO-008 · LGPD art. 6º III).

## Goals — Features (faz)

- Uma linha por tipo de caso com abertos, deferidos, negados e encerrados sem decisão
- Total de cada coluna
- Número abaixo do mínimo aparece como "menos de N"; o total da coluna fica protegido quando isso acontece
- Busca pelo tipo de caso

## Non-Goals — Features (NÃO faz)

- ❌ Nome, contato ou qualquer dado de saúde do associado
- ❌ Nome ou OAB do advogado, ou qualquer comparação entre advogados (OAB)
- ❌ Nada do que o advogado escreve no caso (prazos, documentos, CNIS)
- ❌ Abrir o caso

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Relatorio.casos.md](Relatorio.casos.md) · Autorizações: [Autorizacoes.charter.md](Autorizacoes.charter.md)
- ADR 0461 · SPEC US-JURIDICO-008
