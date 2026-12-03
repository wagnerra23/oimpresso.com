---
page: /terapia-ocupacional
component: resources/js/Pages/TerapiaOcupacional/Index.tsx
owner: wagner
status: draft
parent_module: TerapiaOcupacional
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /terapia-ocupacional
  rota_nome: terapiaocupacional.index        # name() da rota — é o que o guard procura
  permission: terapiaocupacional.access      # declarada em DataController::user_permissions
  menu_hook: Modules/TerapiaOcupacional/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: terapiaocupacional_module              # superadmin_package
tier: B
related_us: [US-TO-001]
charter_version: 1
---

# Page Charter — TerapiaOcupacional/Index (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013 — herança de padrão, NÃO bespoke), no mesmo
> molde do `Nutricao/Index`. Golden do arquétipo: [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser a porta da terapeuta ocupacional: os pacientes da linha de cuidado em que ela é a TO da equipe, com
quantos registros e aplicações o prontuário tem e o último WHODAS (ADR 0461 D4 · US-TO-001).

## Goals — Features (faz)

- Lista só os planos em que o usuário é terapeuta ocupacional ativo da equipe (sigilo do conselho)
- Número de registros e data do último; número de aplicações e o percentual do último WHODAS
- Busca pelo nome do paciente
- Menu "Terapia ocupacional" no grupo SAÚDE (ADR 0462), com pacote e permissão
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Criar plano de cuidado ou incluir profissional — é do LinhaCuidado
- ❌ Mostrar prontuário a quem não é TO do plano (nem ao fisioterapeuta, também CREFITO, nem à carteira)
- ❌ Diário de pacing e termo de telessaúde — US-TO-004/005, próximos PRs

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Prontuário: [ProntuarioTo.charter.md](ProntuarioTo.charter.md)
- ADR 0461 (D4, D5) · ADR 0462 (grupo SAÚDE) · SPEC US-TO-001