---
page: /linha-cuidado
component: resources/js/Pages/LinhaCuidado/Index.tsx
owner: wagner
status: draft
parent_module: LinhaCuidado
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /linha-cuidado
  rota_nome: linha-cuidado.index        # name() da rota — é o que o guard procura
  permission: linhacuidado.access      # declarada em DataController::user_permissions
  menu_hook: Modules/LinhaCuidado/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: linhacuidado_module              # superadmin_package
tier: B
charter_version: 1
---

# Page Charter — LinhaCuidado/Index (DRAFT · carimbado do PT-01)

> Nascida do Padrão de Tela **PT-01 Lista** via `criar-tela.mjs` (UI-0013 — herança
> de padrão, NÃO bespoke). Golden do arquétipo: [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Dar à clínica a lista dos planos de cuidado da linha de fibromialgia e o ponto de partida de um
plano novo, com o paciente já na equipe (ADR 0461 D2/D3 · US-LC-001/004).

## Goals — Features (faz)

- Lista dos planos no alcance: com `linhacuidado.carteira`, todos os planos da empresa; sem ela, só os planos em que o usuário está na equipe
- Por plano: paciente, título, linha, situação (FHIR CarePlan), marco basal, coordenador, profissionais e metas abertas
- Plano novo (exige `linhacuidado.editar`): paciente pela busca no Model do dono, título, marco basal e cuidador opcional — paciente e cuidador entram na equipe
- Um plano aberto por paciente em cada linha
- A prop `planos` é `Inertia::defer`; a busca de paciente é `Inertia::optional`
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar conteúdo de prontuário de qualquer profissão (ADR 0461 D4)
- ❌ Ler a tabela de paciente de outro módulo — só o Model do dono (D5)
- ❌ Instrumentos (ACR 2016, FIQR, FSQ, PGIC, EVA) e painel de evolução — US-LC-003/005, próximo PR
- ❌ Alerta de abandono da carteira — US-LC-008 (Premium)

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Plano: [Plano.charter.md](Plano.charter.md)
- ADR 0461 (D2, D3, D4, D5) · SPEC US-LC-001, US-LC-004
- Padrão de Tela: PT-01 Lista (DataTable + PageHeader + filtros)
- Constituição UI v2: UI-0013
