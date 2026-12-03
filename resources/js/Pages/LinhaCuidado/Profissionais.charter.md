---
page: /linha-cuidado/profissionais
component: resources/js/Pages/LinhaCuidado/Profissionais.tsx
owner: wagner
status: draft
parent_module: LinhaCuidado
related_prototype: n/a (tela administrativa de cadastro (convite de profissional e registro de conselho), fora dos 7 dossies do prototipo Dossie.dc.html; herda PT-01 Lista)
alcance:
  rota: /linha-cuidado/profissionais
  rota_nome: linha-cuidado.profissionais        # name() da rota — é o que o guard procura
  permission: linhacuidado.profissionais      # declarada em DataController::user_permissions
  menu_hook: Modules/LinhaCuidado/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: linhacuidado_module              # superadmin_package
tier: B
charter_version: 1
related_us: [US-LC-016, US-LC-017]
---

# Page Charter — LinhaCuidado/Profissionais (DRAFT · carimbado do PT-01)

> Nascida do Padrão de Tela **PT-01 Lista** via `criar-tela.mjs` (UI-0013 — herança
> de padrão, NÃO bespoke). Golden do arquétipo: [PT-01](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-01-Lista.md).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Dar à associação o controle de quem escreve no prontuário dela: o registro de cada profissional no
conselho, conferido na consulta pública, e os profissionais de outras associações que atendem aqui
com o login de sempre (ADR 0472 · US-LC-016/017).

## Goals — Features (faz)

- Lista do registro de cada profissional (CRM, CRP, CRN, CREFITO, CREF, CRESS), com UF, situação, data da conferência e se ele escreve no prontuário
- Cadastrar o registro de um usuário da associação; número ou UF novo zera a conferência anterior
- Registrar a conferência feita na consulta pública: situação encontrada e endereço da consulta (obrigatório); o link da consulta pública do conselho vem pronto; ninguém confere o próprio registro
- Convidar profissional de outra associação pelo usuário (login) dele, ativo: nasce aqui um usuário novo para ele (nunca a conta de alguém)
- Remover o acesso do profissional convidado: o acesso cai no próximo clique dele
- Busca por nome do profissional nas duas listas
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Consultar o site do conselho automaticamente — nenhum conselho tem API pública estável; o driver automático entra atrás do contrato `ConsultaDoConselho` quando houver
- ❌ Dar papel, permissão ou lugar na equipe ao profissional convidado — isso é a gestão de usuários e a equipe do plano (US-LC-002)
- ❌ Mostrar qualquer dado clínico ou de paciente
- ❌ Ver ou trocar a senha do profissional — o login dele é da associação de origem

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Casos: [Profissionais.casos.md](Profissionais.casos.md)
- ADR 0472 (D1–D6) · ADR 0464 D1 · SPEC US-LC-016, US-LC-017
- Padrão de Tela: PT-01 Lista (DataTable + PageHeader + filtros)
- Constituição UI v2: UI-0013