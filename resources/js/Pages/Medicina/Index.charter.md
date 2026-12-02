---
page: /medicina
component: resources/js/Pages/Medicina/Index.tsx
owner: wagner
status: draft
parent_module: Medicina
related_prototype: n/a (herda PT-01 Lista; segue o Padrão de Tela)
alcance:
  rota: /medicina
  rota_nome: medicina.index        # name() da rota — é o que o guard procura
  permission: medicina.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Medicina/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: medicina_module              # superadmin_package (exige também linhacuidado_module)
related_us: [US-MED-001, US-MED-005]
tier: B
charter_version: 1
---

# Page Charter — Medicina/Index (DRAFT · herda o PT-01)

> Tela no Padrão de Tela **PT-01 Lista** (UI-0013 — herança de padrão, NÃO bespoke). Golden do
> arquétipo: [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Dar ao médico a lista dos pacientes da linha de cuidado da fibromialgia que estão ao alcance dele,
e à gestão o cadastro do médico com CRM (ADR 0461 D1/D4 · US-MED-001/005).

## Goals — Features (faz)

- Item "Medicina" no grupo SAÚDE da sidebar, só com os pacotes `medicina_module` e `linhacuidado_module` e a permissão `medicina.access`
- Lista dos pacientes no alcance do LinhaCuidado: com `linhacuidado.carteira`, todos os planos abertos da empresa; sem ela, só os planos em que o usuário está na equipe
- Por paciente: título do plano, se o usuário é o médico da equipe e a data do último registro médico (só para quem lê o prontuário; nota de psiquiatria só conta para médico)
- Cadastro do médico (exige `medicina.gerir`): usuário da empresa, CRM, UF, especialidade e RQE opcional; desativar não apaga
- A prop `planos` é `Inertia::defer`
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ O médico se declarar sozinho — o perfil é cadastrado pela gestão
- ❌ Criar plano de cuidado ou montar a equipe — é do LinhaCuidado (ADR 0461 D2)
- ❌ Ler a tabela de paciente ou de plano de outro módulo — só pelo Model/porta do dono (D5)
- ❌ Receita, laudo, atestado e pedido de exames — US-MED-002/004/006/007, planejadas

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Casos: [Index.casos.md](Index.casos.md) · Prontuário: [Prontuario.charter.md](Prontuario.charter.md)
- ADR 0461 (D1, D4, D5) · SPEC US-MED-001, US-MED-005
- Padrão de Tela: PT-01 Lista (DataTable + PageHeader + filtros)
- Constituição UI v2: UI-0013
