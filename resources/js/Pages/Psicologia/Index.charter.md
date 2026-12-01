---
page: /psicologia
component: resources/js/Pages/Psicologia/Index.tsx
owner: wagner
status: draft
parent_module: Psicologia
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /psicologia
  rota_nome: psicologia.index        # name() da rota — é o que o guard procura
  permission: psicologia.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Psicologia/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: psicologia_module              # superadmin_package
tier: B
related_us: [US-PSI-001]
charter_version: 1
---

# Page Charter — Psicologia/Index (DRAFT · carimbado do PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013 — herança de padrão, NÃO bespoke). Golden do
> arquétipo: [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser a porta do psicólogo na linha de cuidado: o perfil CRP dele e a lista dos pacientes em que ele
é psicólogo da equipe (ou que outro autor liberou para ele), sem nenhum conteúdo do registro privado
(ADR 0461 D4 · US-PSI-001).

## Goals — Features (faz)

- Perfil CRP (região/número e UF) antes de qualquer registro; formato validado no servidor
- Lista dos casos: paciente, plano, vínculo (na equipe ou leitura autorizada), quantos registros são dele e o último atendimento
- Busca por paciente ou plano
- Cartões no padrão premium do Fisio (rótulo caixa-alta 12px/600, borda e raio do DS, números mono tabulares)
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Conteúdo do registro privado na lista — só no prontuário, para o autor
- ❌ Incluir o psicólogo na equipe — é o coordenador, no LinhaCuidado
- ❌ Escalas (US-PSI-004) e documentos da Res. CFP 06/2019 (US-PSI-005) — próximos PRs

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Prontuário: [Paciente.charter.md](Paciente.charter.md)
- ADR 0461 (D4, D5) · SPEC US-PSI-001
- Padrão de Tela: PT-01 Lista (DataTable + PageHeader + filtros)
- Constituição UI v2: UI-0013