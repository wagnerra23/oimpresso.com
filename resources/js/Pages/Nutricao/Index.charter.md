---
page: /nutricao
component: resources/js/Pages/Nutricao/Index.tsx
owner: wagner
status: draft
parent_module: Nutricao
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /nutricao
  rota_nome: nutricao.index        # name() da rota — é o que o guard procura
  permission: nutricao.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Nutricao/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: nutricao_module              # superadmin_package
tier: B
related_us: [US-NUT-001, US-NUT-005]
charter_version: 1
---

# Page Charter — Nutricao/Index (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013 — herança de padrão, NÃO bespoke), no mesmo
> molde do `LinhaCuidado/Index`. Golden do arquétipo: [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser a porta do nutricionista: os pacientes da linha de cuidado em que ele é o nutricionista da
equipe, com o último peso, o IMC e quantos registros o prontuário tem (ADR 0461 D4 · US-NUT-001).

## Goals — Features (faz)

- Lista só os planos em que o usuário é nutricionista ativo da equipe (sigilo do conselho)
- Peso e IMC da última medida; número de registros e data do último
- Busca pelo nome do paciente
- Menu "Nutrição" no grupo SAÚDE (ADR 0462), com pacote e permissão
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Criar plano de cuidado ou incluir profissional — é do LinhaCuidado
- ❌ Mostrar prontuário a quem não é nutricionista do plano (nem à carteira do LinhaCuidado)
- ❌ Plano alimentar, recordatório 24h e diário do app — US-NUT-003/004, próximos PRs

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Prontuário: [Prontuario.charter.md](Prontuario.charter.md)
- ADR 0461 (D4, D5) · ADR 0462 (grupo SAÚDE) · SPEC US-NUT-001, US-NUT-005