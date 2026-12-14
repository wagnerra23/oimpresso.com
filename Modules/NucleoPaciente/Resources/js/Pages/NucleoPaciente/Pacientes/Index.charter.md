---
id: modules-nucleopaciente-pages-nucleopaciente-pacientes-index-charter
page: /pacientes
component: Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Pacientes/Index.tsx
related_prototype: "n/a (herda PT-01 Lista; segue o Padrão de Tela)"
owner: wagner
status: draft
last_validated: "2026-12-04"
parent_module: NucleoPaciente
related_adrs: [93, 358, 466, 485]
alcance:
  rota: /pacientes
  rota_nome: nucleopaciente.pacientes
  permission: linhacuidado.access
  menu_hook: Modules/Fisio/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: linhacuidado_module
tier: B
charter_version: 1
---

# Page Charter — /pacientes (DRAFT · lista única de pacientes da SAÚDE)

> Nasce na US-NP-017 (ADR 0466 item 5 · ADR 0485 D1). Casos: [`Index.casos.md`](Index.casos.md).
> Carimbada do PT-01 Lista por `criar-tela.mjs` (UI-0013). Non-Goals e Anti-hooks além dos abaixo
> são de [W] — não se inferem aqui.

## Mission

Achar qualquer paciente da clínica, de qualquer profissão, e abrir o dossiê dele em um clique.

## Goals — Features (faz)

- Lista o cadastro único (`np_pacientes`) da empresa, mais recente primeiro, 25 por página.
- Quem vê quem segue a regra do Dossiê (contrato `AlcanceDosPacientes`, implementado pelo LinhaCuidado):
  com `linhacuidado.carteira` todos; sem ela, só os pacientes dos planos em que a pessoa está na equipe.
- Filtra por situação (ativos · bloqueados · todos) e busca pelo nome.
- Cada linha abre o Dossiê (`/linha-cuidado/pacientes/{id}`).
- O item "Pacientes" da SAÚDE abre esta lista quando a Linha de cuidado está ligada; sem ela, segue a lista do Fisio.
- PT-BR em todo label/placeholder/mensagem.

## Non-Goals — Features (NÃO faz)

- ❌ Cadastrar paciente: o cadastro nasce na lista de cada profissão (a ficha clínica é dela).
- ❌ Mostrar dado clínico: a lista só tem nome, celular, situação e data; o resto mora no Dossiê.

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Lista em prop deferida (`Inertia::defer`), esqueleto enquanto carrega.

## Refs

- Padrão de Tela: PT-01 Lista (DataTable + PageHeader + filtros) · Constituição UI v2: UI-0013
- Isolamento: ADR 0093 · testes no tenant 98 × 99: ADR 0358
